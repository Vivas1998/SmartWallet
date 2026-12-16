<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Movements\PersonalMovementItems;
use App\Actions\Projects\CreateProject;
use App\Enums\PersonalMovementKind as Kind;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\CreatesAdvanceScenario;
use Tests\TestCase;

class PersonalMovementItemsTest extends TestCase
{
    use CreatesAdvanceScenario;
    use RefreshDatabase;

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $this->project->memberships()->create([
            'user_id' => $user->id, 'role' => $role, 'joined_at' => now(), 'added_by_user_id' => $this->owner->id,
        ]);

        return $user;
    }

    private function otherProject(User $creator): Project
    {
        return app(CreateProject::class)->handle($creator, [
            'name' => 'Otro', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Efectivo', 'account_type' => 'cash', 'initial_balance' => '100',
            'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
    }

    public function test_private_items_do_not_post_or_disclose_any_financial_data(): void
    {
        $this->movement(800, '2026-02-01');
        $items = app(PersonalMovementItems::class);
        $month = CarbonImmutable::parse('2026-02-01');
        $before = $this->reports->month($this->project, $month);
        $auditCount = $this->project->auditLogs()->count();
        $export = fn () => $this->get(route('movements.export', [$this->project, 'scope' => 'all']))->assertOk()->streamedContent();
        $csv = $export();
        $field = $this->project->customFieldDefinitions()->where('type', 'text')->firstOrFail();
        $form = [
            'type' => 'expense', 'concept' => 'Compra privada', 'financial_account_id' => $this->bank->id,
            'category_id' => $this->category->id, 'paid_by_user_id' => $this->owner->id,
            'custom_fields' => [$field->id => 'Referencia privada'],
        ];
        $favorite = $items->create($this->project, $this->owner, Kind::Favorite, $form, 'Frutería');
        self::assertArrayNotHasKey('amount', $favorite->payload);
        $draft = $items->create($this->project, $this->owner, Kind::Draft, $form + [
            'occurred_on' => '2026-02-02', 'show_in_calendar' => true, 'has_advance' => true,
            'advance_party_id' => 'new', 'advance_party_name' => 'Entidad privada',
        ]);
        self::assertSame('Referencia privada', $draft->payload['custom_fields'][$field->id]);
        $items->create($this->project, $this->owner, Kind::Filter, [
            'period' => 'last_30_days', 'search' => 'Compra privada', 'advance_party' => $this->party->id,
        ], 'Últimos 30 días');

        self::assertSame(199200, $this->bank->currentBalanceCents());
        self::assertSame(1, $this->project->movements()->count());
        self::assertSame(1, $this->project->advanceParties()->count());
        self::assertSame(0, $this->project->advances()->count());
        self::assertSame(0, $this->project->tags()->count());
        self::assertSame(0, $this->project->plannedMovements()->count());
        self::assertSame($auditCount, $this->project->auditLogs()->count());
        self::assertEquals($before, $this->reports->month($this->project, $month));
        self::assertSame($csv, $export());
    }

    public function test_even_administrators_and_owners_cannot_read_or_change_another_persons_items(): void
    {
        $items = app(PersonalMovementItems::class);
        $member = $this->member('member');
        $admin = $this->member('administrator');
        $other = $this->otherProject($member);
        foreach (Kind::cases() as $kind) {
            $data = $kind === Kind::Filter ? ['period' => 'this_year'] : ['type' => 'income', 'concept' => 'Privado'];
            $name = $kind === Kind::Draft ? null : 'Personal';
            $item = $items->create($this->project, $member, $kind, $data, $name);
            foreach ([[$this->project, $this->owner], [$this->project, $admin], [$other, $member]] as [$project, $actor]) {
                self::assertCount(0, $items->list($project, $actor, $kind));
                $this->assertThrows(fn () => $items->find($project, $actor, $kind, $item->id), ModelNotFoundException::class);
                $this->assertThrows(fn () => $items->update($project, $actor, $kind, $item->id, 1, $data, $name), ModelNotFoundException::class);
                $this->assertThrows(fn () => $items->delete($project, $actor, $kind, $item->id, 1), ModelNotFoundException::class);
            }
            self::assertEquals($item, $items->list($this->project, $member, $kind)->sole());
            self::assertEquals($item, $items->find($this->project, $member, $kind, $item->id));
        }
    }

    public function test_reader_can_manage_only_personal_filters_and_removal_blocks_open_forms(): void
    {
        $items = app(PersonalMovementItems::class);
        $member = $this->member('member');
        $form = ['type' => 'income'];
        $draft = $items->create($this->project, $member, Kind::Draft, $form);
        foreach ([$this->owner, $this->member('administrator'), $member] as $actor) {
            self::assertTrue($actor->can('bulkEditMovements', $this->project));
        }
        $membership = $this->project->memberships()->where('user_id', $member->id)->sole();
        $membership->update(['role' => 'reader']);
        self::assertFalse($member->can('bulkEditMovements', $this->project));
        $this->assertThrows(fn () => $items->list($this->project, $member, Kind::Favorite), AuthorizationException::class);
        $this->assertThrows(fn () => $items->find($this->project, $member, Kind::Draft, $draft->id), AuthorizationException::class);
        $this->assertThrows(fn () => $items->update($this->project, $member, Kind::Draft, $draft->id, 1, $form), AuthorizationException::class);
        $filter = $items->create($this->project, $member, Kind::Filter, ['period' => 'this_month'], 'Mío');
        $this->actingAs($member)->get(route('movements.export', [$this->project, 'scope' => 'all']))->assertForbidden();
        $membership->update(['removed_at' => now()]);
        $this->assertThrows(fn () => $items->find($this->project, $member, Kind::Filter, $filter->id), AuthorizationException::class);
        $this->assertThrows(fn () => $items->delete($this->project, $member, Kind::Filter, $filter->id, 1), AuthorizationException::class);
        $membership->update(['removed_at' => null]);
        self::assertEquals($filter, $items->find($this->project, $member, Kind::Filter, $filter->id));
    }

    public function test_archive_allows_applying_existing_filters_but_blocks_all_writes_even_from_stale_projects(): void
    {
        $items = app(PersonalMovementItems::class);
        $data = ['period' => 'fixed_month', 'month' => '2026-12'];
        $filter = $items->create($this->project, $this->owner, Kind::Filter, $data, 'Cierre');
        $archived = $this->project->fresh();
        $archived->update(['archived_at' => now()]);
        self::assertFalse($this->owner->can('bulkEditMovements', $archived));
        self::assertEquals($filter, $items->list($this->project, $this->owner, Kind::Filter)->sole());
        $this->assertThrows(fn () => $items->create($this->project, $this->owner, Kind::Filter, $data, 'Otro'), AuthorizationException::class);
        $this->assertThrows(fn () => $items->update($this->project, $this->owner, Kind::Filter, $filter->id, 1, $data, 'Cambio'), AuthorizationException::class);
        $this->assertThrows(fn () => $items->delete($this->project, $this->owner, Kind::Filter, $filter->id, 1), AuthorizationException::class);
        $this->assertThrows(fn () => $items->create($this->project, $this->owner, Kind::Draft, ['type' => 'income']), AuthorizationException::class);
    }

    public function test_stale_tabs_cannot_overwrite_or_discard_a_draft_edited_in_the_same_second(): void
    {
        $items = app(PersonalMovementItems::class);
        $data = ['type' => 'expense'];
        $draft = $items->create($this->project, $this->owner, Kind::Draft, $data);
        $id = $draft->id;
        $updated = $items->update($this->project, $this->owner, Kind::Draft, $id, $draft->revision, $data + ['amount' => '8,00']);
        self::assertEquals($draft->updatedAt, $updated->updatedAt);
        self::assertSame(2, $updated->revision);
        $this->assertThrows(fn () => $items->update($this->project, $this->owner, Kind::Draft, $id, 1, $data), ValidationException::class);
        $this->assertThrows(fn () => $items->delete($this->project, $this->owner, Kind::Draft, $id, 1), ValidationException::class);
        self::assertSame('8,00', $items->find($this->project, $this->owner, Kind::Draft, $id)->payload['amount']);
        $items->delete($this->project, $this->owner, Kind::Draft, $id, 2);
        $this->assertThrows(fn () => $items->update($this->project, $this->owner, Kind::Draft, $id, 2, $data), ModelNotFoundException::class);
        self::assertDatabaseCount('movement_drafts', 0);
    }

    public function test_foreign_references_and_transient_form_fields_cannot_be_saved(): void
    {
        $items = app(PersonalMovementItems::class);
        $stranger = User::factory()->create();
        $other = $this->otherProject($stranger);
        $account = $other->financialAccounts()->sole();
        $field = $other->customFieldDefinitions()->firstOrFail();
        $party = $other->advanceParties()->create(['name' => 'Externa', 'created_by_user_id' => $stranger->id]);
        $tag = $other->tags()->create(['name' => 'Otro', 'created_by_user_id' => $stranger->id, 'updated_by_user_id' => $stranger->id]);
        $draft = fn ($fields) => $items->create($this->project, $this->owner, Kind::Draft, $fields + ['type' => 'expense']);
        foreach ([
            ['financial_account_id' => $account->id], ['paid_by_user_id' => $stranger->id],
            ['category_id' => $other->categories()->whereNull('parent_id')->firstOrFail()->id],
            ['category_id' => $this->category->id, 'subcategory_id' => $other->categories()->whereNotNull('parent_id')->firstOrFail()->id],
            ['custom_fields' => [$field->id => 'Privado']], ['tag_ids' => [$tag->id]], ['advance_party_id' => $party->id],
            ['type' => 'income', 'custom_fields' => [$this->project->customFieldDefinitions()->firstOrFail()->id => 'Solo gastos']],
            ['type' => 'transfer'], ['allow_duplicate' => true], ['user_id' => $stranger->id], ['project_id' => $other->id],
        ] as $fields) {
            $this->assertThrows(fn () => $draft($fields), ValidationException::class);
        }
        foreach (['occurred_on', 'show_in_calendar', 'has_advance', 'movement_id', 'recurrence_template_id'] as $key) {
            $this->assertThrows(fn () => $items->create($this->project, $this->owner, Kind::Favorite, [
                'type' => 'expense', 'concept' => 'Frutería', $key => 1,
            ], 'Fruta'), ValidationException::class);
        }
        foreach ([
            ['account' => $account->id], ['custom_filters' => [$field->id => ['value' => 'Otro']]],
            ['advance_party' => $party->id], ['tag' => $tag->id], ['member' => $stranger->id],
            ['page' => 2], ['movement' => 1], ['scope' => 'all'], ['month' => '2025-01'], ['amount' => '12'],
        ] as $criteria) {
            $this->assertThrows(fn () => $items->create($this->project, $this->owner, Kind::Filter,
                $criteria + ['period' => 'this_month'], 'Filtro'), ValidationException::class);
        }
        foreach (Kind::cases() as $kind) {
            self::assertDatabaseCount($kind->value, 0);
        }
    }

    public function test_archived_references_are_only_accepted_for_historical_searches(): void
    {
        $items = app(PersonalMovementItems::class);
        $this->bank->update(['archived_at' => now()]);
        $this->assertThrows(fn () => $items->create($this->project, $this->owner, Kind::Favorite, [
            'type' => 'expense', 'concept' => 'Frutería', 'financial_account_id' => $this->bank->id,
        ], 'Fruta'), ValidationException::class);
        $criteria = ['period' => 'range', 'from' => '2025-12-01', 'to' => '2026-01-30', 'account' => $this->bank->id];
        $filter = $items->create($this->project, $this->owner, Kind::Filter, $criteria, 'Histórico');
        self::assertEquals($criteria, $filter->payload);
    }

    public function test_mysql_requires_a_membership_pair_and_rollback_preserves_all_three_tables(): void
    {
        $outsider = User::factory()->create();
        foreach (Kind::cases() as $kind) {
            $this->assertThrows(fn () => DB::table($kind->value)->insert([
                'project_id' => $this->project->id, 'user_id' => $outsider->id, 'payload' => '{}',
                ...($kind === Kind::Draft ? [] : ['name' => 'Ajeno']),
            ]), fn (QueryException $error) => $error->errorInfo[1] === 1452);
        }

        app(PersonalMovementItems::class)->create($this->project, $this->owner, Kind::Filter, ['period' => 'last_month'], 'Anterior');
        $migration = require database_path('migrations/2026_12_16_000100_create_personal_movement_tables.php');
        $this->assertThrows(fn () => $migration->down(), RuntimeException::class);
        foreach (Kind::cases() as $kind) {
            self::assertTrue(Schema::hasTable($kind->value));
        }
        self::assertDatabaseHas('saved_movement_filters', ['name' => 'Anterior']);
    }
}
