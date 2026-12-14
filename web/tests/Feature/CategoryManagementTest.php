<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CategoryType;
use App\Enums\FinancialAccountType;
use App\Enums\MovementType;
use App\Enums\ProjectRole;
use App\Models\Category;
use App\Models\MonthlyBudget;
use App\Models\Movement;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_creation_copies_the_complete_independent_initial_catalog(): void
    {
        $owner = User::factory()->create();

        $this->actingAs($owner)->post('/proyectos', [
            'name' => 'Economía familiar',
            'description' => null,
            'color' => '#147d68',
            'icon' => 'home',
            'account_name' => 'Cuenta principal',
            'account_type' => FinancialAccountType::Checking->value,
            'initial_balance' => '0',
            'initial_balance_date' => '2026-09-15',
            'monthly_budget' => '0',
        ])->assertRedirect();

        $project = Project::query()->sole();

        $this->assertSame(103, $project->categories()->count());
        $this->assertSame(16, $project->categories()->whereNull('parent_id')->where('type', 'expense')->count());
        $this->assertSame(5, $project->categories()->whereNull('parent_id')->where('type', 'income')->count());
        $this->assertSame(67, $project->categories()->whereNotNull('parent_id')->where('type', 'expense')->count());
        $this->assertSame(15, $project->categories()->whereNotNull('parent_id')->where('type', 'income')->count());

        $housing = $project->categories()->whereNull('parent_id')->where('name', 'Vivienda')->sole();
        $food = $project->categories()->whereNull('parent_id')->where('name', 'Alimentación')->sole();
        $this->assertSame(5, $housing->children()->count());
        $this->assertTrue($housing->is_initial);
        $this->assertSame('#B25900', $food->color);
    }

    public function test_an_owner_can_create_a_main_category_and_a_subcategory(): void
    {
        [$project, $owner] = $this->projectWithOwner();

        $this->actingAs($owner)->post(route('categories.store', $project), [
            'name' => 'Vehículo familiar',
            'type' => 'expense',
            'parent_id' => null,
            'color' => '#245678',
            'icon' => 'car',
        ])->assertRedirect(route('categories.index', $project));

        $parent = Category::query()->where('name', 'Vehículo familiar')->sole();

        $this->actingAs($owner)->post(route('categories.store', $project), [
            'name' => 'ITV',
            'type' => 'expense',
            'parent_id' => $parent->id,
            'color' => '#245678',
            'icon' => 'document',
        ])->assertRedirect(route('categories.index', $project));

        $this->assertDatabaseHas('categories', [
            'project_id' => $project->id,
            'parent_id' => $parent->id,
            'type' => 'expense',
            'name' => 'ITV',
            'is_initial' => false,
        ]);
    }

    public function test_a_subcategory_must_use_an_active_main_category_of_the_same_project_and_type(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        [$otherProject] = $this->projectWithOwner();
        $foreignParent = $this->category($otherProject, $owner, 'Ajena');
        $incomeParent = $this->category($project, $owner, 'Ingresos propios', CategoryType::Income);
        $expenseParent = $this->category($project, $owner, 'Gastos propios');
        $child = $this->category($project, $owner, 'Hija', CategoryType::Expense, $expenseParent->id);

        foreach ([$foreignParent->id, $incomeParent->id, $child->id] as $invalidParentId) {
            $this->actingAs($owner)->post(route('categories.store', $project), [
                'name' => 'Nueva '.$invalidParentId,
                'type' => 'expense',
                'parent_id' => $invalidParentId,
                'color' => '#147d68',
                'icon' => 'dot',
            ])->assertSessionHasErrors('parent_id');
        }
    }

    public function test_members_can_view_but_only_owners_can_manage_categories(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $member = User::factory()->create();
        $this->addMembership($project, $member, $owner, ProjectRole::Member);
        $category = $this->category($project, $owner, 'Visible');

        $this->actingAs($member)
            ->get(route('categories.index', $project))
            ->assertOk()
            ->assertSee('Visible')
            ->assertDontSee('Nueva categoría');

        $this->actingAs($member)
            ->post(route('categories.store', $project), [
                'name' => 'Prohibida',
                'type' => 'expense',
                'color' => '#147d68',
                'icon' => 'dot',
            ])->assertForbidden();

        $this->actingAs($member)
            ->post(route('categories.archive', [$project, $category]))
            ->assertForbidden();
    }

    public function test_archive_confirmation_names_the_category_and_counts_only_active_children(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $main = $this->category($project, $owner, 'Casa "A" & <viajes>');
        $first = $this->category($project, $owner, 'Gas', parentId: $main->id);
        $second = $this->category($project, $owner, 'Agua', parentId: $main->id);
        $url = route('categories.index', $project);

        $this->actingAs($owner)->get($url)->assertOk()
            ->assertSee('data-confirm="¿Archivar «Casa &quot;A&quot; &amp; &lt;viajes&gt;»?"', false)
            ->assertSee('ni sus 2 subcategorías activas')
            ->assertSee('data-confirm-label="Archivar subcategoría"', false);

        $this->post(route('categories.archive', [$project, $first]))->assertRedirect();
        $this->get($url)->assertOk()->assertSee('ni su subcategoría activa')
            ->assertSee('data-success-notice', false)->assertSee('Categoría archivada.')
            ->assertDontSee('¿Archivar «Gas»?');
        $this->post(route('categories.archive', [$project, $second]))->assertRedirect();
        $this->get($url)->assertOk()->assertSee('No podrás elegir esta categoría en movimientos nuevos.');
        $this->get($url)->assertDontSee('data-success-notice', false);
    }

    public function test_an_owner_can_edit_archive_restore_and_reorder_categories(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $first = $this->category($project, $owner, 'Primera', position: 10);
        $second = $this->category($project, $owner, 'Segunda', position: 20);

        $this->actingAs($owner)
            ->patch(route('categories.update', [$project, $first]), [
                'name' => 'Primera editada',
                'color' => '#123456',
                'icon' => 'home',
            ])->assertRedirect(route('categories.index', $project));
        $this->assertSame('Primera editada', $first->refresh()->name);

        $this->actingAs($owner)
            ->post(route('categories.archive', [$project, $first]))
            ->assertRedirect(route('categories.index', $project));
        $this->assertNotNull($first->refresh()->archived_at);

        $this->actingAs($owner)
            ->post(route('categories.restore', [$project, $first]))
            ->assertRedirect(route('categories.index', $project));
        $this->assertNull($first->refresh()->archived_at);

        $this->actingAs($owner)
            ->post(route('categories.move', [$project, $second]), ['direction' => 'up'])
            ->assertRedirect(route('categories.index', $project));
        $this->assertLessThan($first->refresh()->position, $second->refresh()->position);
    }

    public function test_administrator_saves_multiple_lists_together_without_changing_parent_or_archived_positions(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $admin = User::factory()->create();
        $this->addMembership($project, $admin, $owner, ProjectRole::Administrator);
        $a = $this->category($project, $owner, 'Casa');
        $b = $this->category($project, $owner, 'Ocio', position: 30);
        $archived = $this->category($project, $owner, 'Antigua', position: 20);
        $archived->update(['archived_at' => now()]);
        $x = $this->category($project, $owner, 'Agua', parentId: $a->id);
        $y = $this->category($project, $owner, 'Luz', parentId: $a->id);
        $income = $this->category($project, $owner, 'Nómina', CategoryType::Income);
        $original = [
            'expense-0' => [(string) $a->id, (string) $b->id],
            'expense-'.$a->id => [(string) $x->id, (string) $y->id],
            'income-0' => [(string) $income->id],
        ];
        $order = array_map('array_reverse', $original);
        $this->actingAs($admin)->putJson(route('categories.reorder', $project), compact('original', 'order'))
            ->assertOk()->assertJson(['saved' => true]);

        $this->assertSame(10, $b->refresh()->position);
        $this->assertSame(30, $a->refresh()->position);
        $this->assertSame($admin->id, $a->updated_by_user_id);
        $this->assertSame(20, $archived->refresh()->position);
        $this->assertSame($owner->id, $income->refresh()->updated_by_user_id);
        $this->assertSame([$y->id, $x->id], $a->children()->pluck('id')->all());
        $this->get(route('categories.index', $project))->assertOk()
            ->assertSeeInOrder(['data-order-id="'.$b->id.'"', 'data-order-id="'.$a->id.'"',
                'data-order-id="'.$y->id.'"', 'data-order-id="'.$x->id.'"'], false);

        $this->putJson(route('categories.reorder', $project), ['original' => $order, 'order' => $original])
            ->assertOk();
        $this->assertSame(10, $a->refresh()->position);
    }

    public function test_reordering_preserves_financial_records_and_other_projects(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        [$other, $otherOwner] = $this->projectWithOwner();
        $foreign = $this->category($other, $otherOwner, 'Casa');
        $home = $this->category($project, $owner, 'Casa');
        $food = $this->category($project, $owner, 'Comida', position: 20);
        $water = $this->category($project, $owner, 'Agua', parentId: $home->id);
        $movement = Movement::create([
            'project_id' => $project->id,
            'type' => MovementType::Expense,
            'category_id' => $home->id,
            'subcategory_id' => $water->id,
            'amount_cents' => 4200,
            'occurred_on' => '2026-12-01',
            'concept' => 'Factura de agua',
            'created_by_user_id' => $owner->id,
            'updated_by_user_id' => $owner->id,
        ]);
        $budget = MonthlyBudget::create(['project_id' => $project->id, 'month' => '2026-12-01', 'total_limit_cents' => 100000]);
        $limit = $budget->limits()->create(['category_id' => $home->id, 'limit_cents' => 25000]);
        $records = [$movement, $budget, $limit, $foreign];
        $before = array_map(fn ($record) => $record->refresh()->getAttributes(), $records);

        $original = [
            'expense-0' => [(string) $home->id, (string) $food->id],
            'expense-'.$home->id => [(string) $water->id],
        ];
        $order = array_map('array_reverse', $original);
        $this->actingAs($owner)->putJson(route('categories.reorder', $project), compact('original', 'order'))->assertOk();
        $this->assertSame(10, $food->refresh()->position);
        $this->assertSame($before, array_map(fn ($record) => $record->refresh()->getAttributes(), $records));
    }

    public function test_reorder_rejects_stale_catalogs_including_concurrent_additions(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $a = $this->category($project, $owner, 'Casa');
        $b = $this->category($project, $owner, 'Ocio', position: 20);
        $original = ['expense-0' => [(string) $a->id, (string) $b->id]];
        $order = ['expense-0' => array_reverse($original['expense-0'])];
        $url = route('categories.reorder', $project);
        $this->actingAs($owner)->putJson($url, compact('original', 'order'))->assertOk();
        $this->putJson($url, ['original' => $original, 'order' => $original])->assertConflict();
        $this->category($project, $owner, 'Nueva', position: 30);
        $this->putJson($url, ['original' => $order, 'order' => $original])->assertConflict();
        $this->assertSame(10, $b->refresh()->position);
    }

    public function test_invalid_permutations_cannot_change_any_list(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        [$other, $otherOwner] = $this->projectWithOwner();
        $foreign = $this->category($other, $otherOwner, 'Ajena');
        $a = $this->category($project, $owner, 'Casa');
        $b = $this->category($project, $owner, 'Ocio', position: 20);
        $x = $this->category($project, $owner, 'Luz', parentId: $a->id);
        $income = $this->category($project, $owner, 'Nómina', CategoryType::Income);
        $archived = $this->category($project, $owner, 'Archivada');
        $archived->update(['archived_at' => now()]);
        $hidden = $this->category($project, $owner, 'Hija', parentId: $archived->id);
        $childKey = 'expense-'.$a->id;
        $original = [
            'expense-0' => [(string) $a->id, (string) $b->id],
            $childKey => [(string) $x->id],
            'income-0' => [(string) $income->id],
        ];
        $this->actingAs($owner);
        foreach ([
            ['income-0' => [(string) $foreign->id]],
            ['income-0' => [(string) $x->id], $childKey => [(string) $income->id]],
            [$childKey => [(string) $hidden->id]],
            [$childKey => [(string) $archived->id]],
            [$childKey => []],
            [$childKey => [[1]]],
            ['expense-0' => [(string) $a->id, (string) $a->id]],
            ['extra' => []],
        ] as $invalid) {
            $order = array_replace(array_map('array_reverse', $original), $invalid);
            $this->putJson(route('categories.reorder', $project), compact('original', 'order'))
                ->assertUnprocessable();
            $this->assertSame(10, $a->refresh()->position);
            $this->assertSame(20, $b->refresh()->position);
        }
        $this->post(route('categories.move', [$project, $hidden]), ['direction' => 'up'])
            ->assertSessionHasErrors('order');
    }

    public function test_only_managers_in_active_projects_can_use_bulk_ordering(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $this->category($project, $owner, 'Casa');
        foreach ([ProjectRole::Member, ProjectRole::Reader, null] as $role) {
            $user = User::factory()->create();
            if ($role !== null) {
                $this->addMembership($project, $user, $owner, $role);
                $this->actingAs($user)->get(route('categories.index', $project))
                    ->assertOk()->assertDontSee('data-order-save', false)->assertDontSee('data-confirm=', false);
            }
            $this->actingAs($user)->putJson(route('categories.reorder', $project))->assertForbidden();
        }
        $project->update(['archived_at' => now()]);
        $this->actingAs($owner)->putJson(route('categories.reorder', $project))->assertForbidden();
    }

    public function test_a_category_from_another_project_cannot_be_changed_through_the_current_project(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        [$otherProject, $otherOwner] = $this->projectWithOwner();
        $foreignCategory = $this->category($otherProject, $otherOwner, 'Ajena');

        $this->actingAs($owner)
            ->patch(route('categories.update', [$project, $foreignCategory]), [
                'name' => 'Alterada',
                'color' => '#123456',
                'icon' => 'dot',
            ])->assertNotFound();

        $this->assertSame('Ajena', $foreignCategory->refresh()->name);
    }

    /**
     * @return array{Project, User}
     */
    private function projectWithOwner(): array
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'creator')->create();
        $this->addMembership($project, $owner, $owner, ProjectRole::Owner);

        return [$project, $owner];
    }

    private function addMembership(Project $project, User $user, User $actor, ProjectRole $role): ProjectMember
    {
        return ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'role' => $role,
            'added_by_user_id' => $actor->id,
            'joined_at' => now(),
        ]);
    }

    private function category(
        Project $project,
        User $creator,
        string $name,
        CategoryType $type = CategoryType::Expense,
        ?int $parentId = null,
        int $position = 10,
    ): Category {
        return Category::create([
            'project_id' => $project->id,
            'parent_id' => $parentId,
            'type' => $type,
            'name' => $name,
            'color' => '#147d68',
            'icon' => 'dot',
            'position' => $position,
            'is_initial' => false,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);
    }
}
