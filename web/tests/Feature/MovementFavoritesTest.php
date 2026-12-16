<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Movements\PersonalMovementItems;
use App\Actions\Projects\CreateProject;
use App\Enums\PersonalMovementKind as Kind;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MovementFavoritesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Project $project;

    private array $form;

    private PersonalMovementItems $items;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 23:30:00', 'UTC'));
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
        $this->items = app(PersonalMovementItems::class);
        $this->project = $this->newProject();
        $category = $this->project->categories()->whereNull('parent_id')->where('name', 'Alimentación')->sole();
        $child = $category->children()->firstOrFail();
        $child->update(['name' => 'Frutería']);
        $this->form = [
            'name' => 'Fruta', 'type' => 'expense', 'concept' => 'Frutería', 'amount' => '8,00',
            'category_id' => $category->id, 'subcategory_id' => $child->id,
            'financial_account_id' => $this->project->financialAccounts()->sole()->id, 'paid_by_user_id' => $this->owner->id,
        ];
    }

    private function newProject(): Project
    {
        return app(CreateProject::class)->handle($this->owner, [
            'name' => 'Casa', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Efectivo', 'account_type' => 'cash', 'initial_balance' => '100',
            'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
    }

    private function member(string $role = 'member'): User
    {
        $user = User::factory()->create();
        $this->project->memberships()->create([
            'role' => $role, 'user_id' => $user->id, 'joined_at' => now(), 'added_by_user_id' => $this->owner->id,
        ]);

        return $user;
    }

    private function url(string $action, ?int $id = null): string
    {
        return route('movements.favorites.'.$action, $id ? [$this->project, $id] : $this->project);
    }

    public function test_prepare_from_form_then_use_with_todays_date_and_confirm_without_changing_the_template(): void
    {
        $this->get($this->url('index'))->assertOk()->assertSeeText('Nuevo favorito');
        $source = $this->form + [
            'occurred_on' => '2025-07-14', 'show_in_calendar' => '1', 'allow_duplicate' => '1', 'notes' => 'De una sola vez',
            'has_advance' => '1', 'advance_party_id' => 'new', 'advance_party_name' => 'Entidad', 'movement_id' => 999,
        ];
        $this->post($this->url('create'), $source)->assertOk()->assertSee('Frutería')->assertSee('Recordar importe')
            ->assertDontSee('name="occurred_on"', false)->assertDontSee('name="show_in_calendar"', false)
            ->assertDontSee('name="allow_duplicate"', false)->assertDontSee('name="has_advance"', false);
        self::assertDatabaseCount('movement_favorites', 0);
        $this->post($this->url('store'), $source)->assertSessionHasNoErrors()->assertRedirect($this->url('index'));
        $favorite = $this->items->list($this->project, $this->owner, Kind::Favorite)->sole();
        foreach (['amount', 'notes', 'occurred_on', 'show_in_calendar', 'allow_duplicate', 'movement_id', 'has_advance', 'advance_party_id'] as $field) {
            self::assertArrayNotHasKey($field, $favorite->payload);
        }
        $this->get(route('movements.index', $this->project))->assertOk()->assertViewHas('favoriteCount', 1);
        $use = route('movements.create', [$this->project, 'favorite' => $favorite->id]);
        $this->get($this->url('index'))->assertOk()->assertSee('Importe variable')->assertSee($use);
        $this->get($use)->assertOk()->assertSee('value="2026-12-16"', false)
            ->assertSee('value="Frutería"', false)->assertSee('data-balance="10000"', false)
            ->assertSee('name="amount" inputmode="decimal" value=""', false)->assertDontSee('De una sola vez');
        self::assertDatabaseCount('movements', 0);
        self::assertDatabaseCount('account_entries', 0);
        $movement = ['concept' => 'Manzanas', 'occurred_on' => '2026-12-16', 'amount' => '8'] + $favorite->payload;
        $this->post(route('movements.store', $this->project), $movement)->assertSessionHasNoErrors();
        self::assertSame(9200, $this->project->financialAccounts()->sole()->currentBalanceCents());
        self::assertEquals($favorite, $this->items->find($this->project, $this->owner, Kind::Favorite, $favorite->id));
        $this->from($use)->post(route('movements.store', $this->project), $movement)->assertSessionHas('possible_duplicate');
        $this->get($use)->assertOk()->assertSee('Guardar igualmente');
        self::assertDatabaseCount('movements', 1);
    }

    public function test_existing_manual_purchase_can_be_saved_with_selected_fields_edited_and_deleted_independently(): void
    {
        $fields = $this->project->customFieldDefinitions();
        $text = (clone $fields)->where('type', 'text')->firstOrFail()->id;
        $flag = (clone $fields)->where('type', 'boolean')->firstOrFail()->id;
        $tag = $this->project->tags()->create(['name' => 'Casa', 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id]);
        $source = $this->form + [
            'occurred_on' => '2026-12-01', 'custom_fields' => [$text => 'Factura única', $flag => '0'],
            'tag_ids' => [$tag->id], 'show_in_calendar' => 1, 'notes' => 'Mercado municipal',
        ];
        $this->post(route('movements.store', $this->project), $source)->assertSessionHasNoErrors();
        $movement = $this->project->movements()->sole();
        $original = $movement->auditSnapshot();
        $create = route('movements.favorites.create', [$this->project, 'movement' => $movement->id]);
        $this->get(route('movements.index', $this->project))->assertOk()->assertSee($create);
        $this->get($create)->assertOk()->assertSee('Factura única')->assertSee('Mercado municipal')
            ->assertViewHas('defaults', fn ($data) => $data['custom_fields'][$flag] === '0');
        $this->post($this->url('store'), $source + [
            'remember_fields' => [$flag], 'remember_notes' => '1', 'remember_amount' => '1',
        ])->assertSessionHasNoErrors();
        $favorite = $this->items->list($this->project, $this->owner, Kind::Favorite)->sole();
        self::assertSame([$flag => '0'], $favorite->payload['custom_fields']);
        self::assertSame([$tag->id], $favorite->payload['tag_ids']);
        self::assertSame('Mercado municipal', $favorite->payload['notes']);
        self::assertSame('8,00', $favorite->payload['amount']);
        $this->get($this->url('edit', $favorite->id))->assertOk()->assertSee('Editar favorito')->assertDontSee('Factura única');
        $update = $this->url('update', $favorite->id);
        $this->patch($update, ['name' => 'Mercado', 'revision' => 1, 'concept' => 'Verdura'] + $source)->assertSessionHasNoErrors();
        $this->patch($update, ['revision' => 1] + $source)->assertSessionHasErrors('revision');
        $this->delete($this->url('destroy', $favorite->id), ['revision' => 1])->assertSessionHasErrors('revision');
        $this->get($this->url('index'))->assertOk()->assertSee('Mercado')->assertSee('Verdura')->assertSee('Importe variable');
        $this->delete($this->url('destroy', $favorite->id), ['revision' => 2])->assertSessionHasNoErrors();
        self::assertDatabaseCount('movement_favorites', 0);
        self::assertEquals($original, $movement->fresh()->auditSnapshot());
        self::assertSame(9200, $this->project->financialAccounts()->sole()->currentBalanceCents());
    }

    public function test_archive_or_removal_requires_review_instead_of_silently_substituting_a_payer_or_account(): void
    {
        $payer = $this->member();
        $data = ['paid_by_user_id' => $payer->id] + $this->form;
        $this->post($this->url('store'), $data)->assertSessionHasNoErrors();
        $item = $this->items->list($this->project, $this->owner, Kind::Favorite)->sole();
        $this->project->memberships()->where('user_id', $payer->id)->update(['removed_at' => now()]);
        $this->project->financialAccounts()->sole()->update(['archived_at' => now()]);
        $this->project->categories()->findOrFail($data['subcategory_id'])->update(['archived_at' => now()]);
        $this->get($this->url('index'))->assertOk()->assertSeeText('Revisar cuenta, subcategoría, pagador');
        foreach ([$this->url('edit', $item->id), route('movements.create', [$this->project, 'favorite' => $item->id])] as $url) {
            $this->get($url)->assertOk()->assertSeeText('Revisa el favorito antes de continuar')
                ->assertViewHas('defaults', fn ($data) => $data['paid_by_user_id'] === '' && ! isset($data['financial_account_id']) && ! isset($data['subcategory_id']))
                ->assertDontSee($payer->name)->assertDontSee('Efectivo · Efectivo');
        }
        $this->patch($this->url('update', $item->id), ['revision' => 1] + $data)
            ->assertSessionHasErrors(['financial_account_id', 'subcategory_id', 'paid_by_user_id']);
        self::assertEquals($item, $this->items->find($this->project, $this->owner, Kind::Favorite, $item->id));
        self::assertDatabaseCount('movements', 0);
    }

    public function test_income_with_fixed_amount_rejects_invalid_values_and_credit_cards(): void
    {
        $data = [
            'type' => 'income', 'category_id' => $this->project->categories()->where('name', 'Trabajo')->whereNull('parent_id')->sole()->id,
            'subcategory_id' => null, 'concept' => 'Nómina', 'name' => 'Nómina', 'remember_amount' => 1,
        ] + $this->form;
        foreach (['0', '-8', null, '10,123'] as $amount) {
            $this->post($this->url('store'), ['amount' => $amount] + $data)->assertSessionHasErrors('amount');
        }
        $this->post($this->url('store'), ['amount' => '1.254,30'] + $data)->assertSessionHasNoErrors();
        $favorite = $this->items->list($this->project, $this->owner, Kind::Favorite)->sole();
        $this->get(route('movements.create', [$this->project, 'favorite' => $favorite->id]))->assertOk()
            ->assertSee('value="1.254,30"', false)->assertSee('value="income" selected', false);
        $this->project->financialAccounts()->sole()->update(['type' => 'credit_card']);
        $this->post($this->url('store'), $data)->assertSessionHasErrors('financial_account_id');
        self::assertDatabaseCount('movement_favorites', 1);
        self::assertDatabaseCount('movements', 0);
    }

    public function test_favorite_routes_recheck_project_person_role_and_archive_status(): void
    {
        $member = $this->member();
        $this->actingAs($member)->post($this->url('store'), $this->form)->assertSessionHasNoErrors();
        $item = $this->items->list($this->project, $member, Kind::Favorite)->sole();
        $use = route('movements.create', [$this->project, 'favorite' => $item->id]);
        $this->actingAs($this->owner)->get($this->url('index'))->assertOk()->assertDontSeeText('Fruta');
        $this->get($use)->assertNotFound();
        $this->get($this->url('edit', $item->id))->assertNotFound();
        $this->patch($this->url('update', $item->id), ['revision' => 1] + $this->form)->assertNotFound();
        $this->delete($this->url('destroy', $item->id), ['revision' => 1])->assertNotFound();
        $other = $this->newProject();
        $this->post($this->url('store'), ['financial_account_id' => $other->financialAccounts()->sole()->id] + $this->form)
            ->assertSessionHasErrors('financial_account_id');
        $this->project->memberships()->where('user_id', $member->id)->update(['role' => 'reader']);
        $this->actingAs($member)->get(route('movements.index', $this->project))->assertOk()->assertDontSee($this->url('index'));
        $this->get($use)->assertForbidden();
        $this->get($this->url('index'))->assertForbidden();
        $this->post($this->url('create'), $this->form)->assertForbidden();
        $this->patch($this->url('update', $item->id), ['revision' => 1] + $this->form)->assertForbidden();
        $this->project->memberships()->where('user_id', $member->id)->update(['role' => 'member']);
        $this->project->update(['archived_at' => now()]);
        $this->get($this->url('index'))->assertForbidden();
        $this->delete($this->url('destroy', $item->id), ['revision' => 1])->assertForbidden();
        self::assertDatabaseCount('movement_favorites', 1);
    }

    public function test_only_ordinary_manual_movements_of_the_same_project_are_available_as_sources(): void
    {
        $store = route('movements.store', $this->project);
        $this->post($store, ['occurred_on' => '2026-12-01', 'has_advance' => 1, 'advance_party_id' => 'new',
            'advance_party_name' => 'Casa', 'advance_amount' => '4'] + $this->form)->assertSessionHasNoErrors();
        $advance = $this->project->movements()->sole();
        $this->post($store, ['occurred_on' => '2026-12-02'] + $this->form)->assertSessionHasNoErrors();
        $ordinary = $this->project->movements()->latest('id')->firstOrFail();
        $this->get(route('movements.favorites.create', [$this->newProject(), 'movement' => $ordinary->id]))->assertNotFound();
        $this->get(route('movements.index', $this->project))->assertOk()->assertViewHas('favoriteSources', [$ordinary->id]);
        $this->post(route('movements.refund.store', [$this->project, $ordinary]), [
            'amount' => '2', 'occurred_on' => '2026-12-03', 'concept' => 'Devolución parcial',
        ])->assertSessionHasNoErrors();
        $this->get(route('movements.index', $this->project))->assertOk()->assertViewHas('favoriteSources', []);
        foreach ([$advance, $ordinary, $ordinary->refunds()->sole()] as $excluded) {
            $this->get(route('movements.favorites.create', [$this->project, 'movement' => $excluded->id]))->assertNotFound();
        }
    }
}
