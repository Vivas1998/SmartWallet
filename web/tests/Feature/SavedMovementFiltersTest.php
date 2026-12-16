<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Movements\PersonalMovementItem;
use App\Actions\Movements\PersonalMovementItems;
use App\Actions\Projects\CreateProject;
use App\Enums\CustomFieldType;
use App\Enums\PersonalMovementKind as Kind;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAdvanceScenario;
use Tests\TestCase;

class SavedMovementFiltersTest extends TestCase
{
    use CreatesAdvanceScenario;
    use RefreshDatabase;

    private function save(array $criteria, string $name = 'Mi filtro'): PersonalMovementItem
    {
        return app(PersonalMovementItems::class)->create($this->project, $this->owner, Kind::Filter, $criteria, $name);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $this->project->memberships()->create([
            'user_id' => $user->id, 'role' => $role, 'joined_at' => now(), 'added_by_user_id' => $this->owner->id,
        ]);

        return $user;
    }

    private function link(string $action, ?int $id = null): string
    {
        return route('movements.filters.'.$action, array_filter([$this->project, $id]));
    }

    public function test_create_from_current_search_keeps_only_criteria_and_changes_are_explicit(): void
    {
        $movement = $this->movement(800, '2026-02-11');
        $params = ['month' => '2026-02', 'type' => 'expense', 'search' => 'Compra', 'account' => $this->bank->id];
        $ignored = ['page' => 3, 'movement' => $movement->id, 'selected' => [22], 'scope' => 'all', 'amount' => 120, 'imputaciones' => 4];
        $this->get(route('movements.filters.create', [$this->project] + $params + $ignored))
            ->assertOk()->assertViewHas('values', fn ($v) => $v == $params + ['period' => 'fixed_month']);
        $this->post($this->link('store'), $params + $ignored + [
            'name' => 'Supermercado', 'period' => 'this_month', 'from' => '2025-01-01', 'tag' => '', 'custom_filters' => [],
        ])->assertRedirect();
        $items = app(PersonalMovementItems::class);
        $find = fn () => $items->list($this->project, $this->owner, Kind::Filter)->sole();
        $item = $find();
        self::assertEquals(['period' => 'this_month', 'type' => 'expense', 'search' => 'Compra', 'account' => $this->bank->id], $item->payload);

        $this->get(route('movements.index', [$this->project, 'type' => 'income']))->assertOk()->assertSee('Supermercado');
        self::assertEquals($item, $find());
        $this->get($this->link('edit', $item->id))->assertOk()->assertSee('Guardar con otro nombre');
        $data = ['revision' => 1, 'intent' => 'update', 'name' => 'Comida', 'period' => 'last_month', 'tag' => null];
        $this->put($this->link('update', $item->id), $data)->assertRedirect(route('movements.index', [$this->project, 'month' => '2026-01']));
        self::assertSame('Comida', $find()->name);
        self::assertSame(['period' => 'last_month'], $find()->payload);
        $this->put($this->link('update', $item->id), $data)->assertSessionHasErrors('revision');
        $this->delete($this->link('destroy', $item->id), ['revision' => 1])->assertSessionHasErrors('revision');
        $copy = ['revision' => 2, 'intent' => 'copy', 'period' => 'this_year'];
        $this->put($this->link('update', $item->id), $copy + ['name' => 'Comida'])->assertSessionHasErrors('name');
        $this->put($this->link('update', $item->id), $copy + ['name' => 'Anual'])->assertRedirect();
        self::assertSame(2, $items->count($this->project, $this->owner, Kind::Filter));
        $this->delete($this->link('destroy', $item->id), ['revision' => 2])->assertRedirect();
        self::assertSame('Anual', $find()->name);
        self::assertSame(199200, $this->bank->currentBalanceCents());
    }

    public function test_calendar_rollover_in_madrid_recalculates_relative_periods_and_preserves_fixed_dates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 23:05', 'UTC'));
        $cases = [
            [['period' => 'this_month'], ['month' => '2027-01']],
            [['period' => 'last_month'], ['month' => '2026-12']],
            [['period' => 'last_30_days'], ['from' => '2026-12-03', 'to' => '2027-01-01']],
            [['period' => 'this_year'], ['from' => '2027-01-01', 'to' => '2027-12-31']],
            [['period' => 'fixed_month', 'month' => '2024-02'], ['month' => '2024-02']],
            [['period' => 'range', 'from' => '2024-02-29', 'to' => '2024-02-29'], ['from' => '2024-02-29', 'to' => '2024-02-29']],
        ];
        foreach ($cases as [$criteria, $expected]) {
            $filter = $this->save($criteria);
            $this->followingRedirects()->get($this->link('apply', $filter->id))
                ->assertOk()->assertViewHas('values', fn ($values) => $values == $expected);
        }
        $this->travelTo(CarbonImmutable::parse('2028-03-31 12:00', 'Europe/Madrid'));
        $filter = $this->save(['period' => 'last_month']);
        $this->followingRedirects()->get($this->link('apply', $filter->id))->assertOk()->assertSee('01/02/2028 — 29/02/2028');
    }

    public function test_thirty_day_window_is_inclusive_and_stays_fixed_in_pagination_and_csv_until_reopened(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 23:50', 'Europe/Madrid'));
        $this->movement(200, '2026-11-15')->update(['concept' => 'Anterior']);
        $opening = $this->movement(800, '2026-11-16');
        $opening->update(['concept' => 'Inicio']);
        for ($i = 1; $i <= 30; $i++) {
            $this->movement(100, '2026-12-15')->update(['concept' => 'Final '.$i]);
        }
        $this->movement(200, '2026-12-16')->update(['concept' => 'Posterior']);
        $filter = $this->save(['period' => 'last_30_days']);
        $url = $this->link('apply', $filter->id);
        $view = $this->followingRedirects()->get($url)->assertOk()->assertSee('16/11/2026 — 15/12/2026');
        $page = $view->viewData('movements');
        self::assertSame(31, $page->total());
        $export = route('movements.export', [$this->project, 'scope' => 'filtered', 'from' => '2026-11-16', 'to' => '2026-12-15']);
        $view->assertSee($export);
        $this->travelTo(CarbonImmutable::parse('2026-12-16 00:01', 'Europe/Madrid'));
        $this->get($page->nextPageUrl())->assertOk()->assertSee('16/11/2026 — 15/12/2026')
            ->assertViewHas('movements', fn ($list) => $list->sole()->id === $opening->id)
            ->assertViewHas('movementBalances', fn ($b) => $b[$opening->id][$this->bank->id] === 199000);
        $csv = $this->get($export)->assertOk()->streamedContent();
        self::assertStringContainsString('Inicio', $csv);
        self::assertSame(30, substr_count($csv, 'Final '));
        self::assertStringNotContainsString('Anterior', $csv);
        self::assertStringNotContainsString('Posterior', $csv);
        $this->followingRedirects()->get($url)->assertOk()->assertSee('17/11/2026 — 16/12/2026')->assertSee('Posterior');
    }

    public function test_return_month_is_kept_separate_from_fixed_dates_and_removed_fields_require_review(): void
    {
        $dates = ['from' => '2025-12-10', 'to' => '2026-01-03'];
        $this->get(route('movements.index', [$this->project, 'month' => '2026-02'] + $dates))
            ->assertOk()->assertViewHas('values', fn ($values) => $values == $dates)
            ->assertViewHas('month', fn ($month) => $month->format('Y-m') === '2026-02');
        $field = $this->project->customFieldDefinitions()->where('type', CustomFieldType::Boolean)->firstOrFail();
        $item = $this->save(['period' => 'range', 'custom_filters' => [$field->id => ['value' => '0']]] + $dates);
        $field->delete();
        $this->followingRedirects()->get($this->link('apply', $item->id))->assertOk()
            ->assertViewIs('movements.filters.form')->assertSee('Revisa la información adicional')
            ->assertSee('2025-12-10')->assertSee('2026-01-03');
        $this->followingRedirects()->put($this->link('update', $item->id), [
            'intent' => 'update', 'revision' => 1, 'period' => 'range', 'name' => 'Revisado',
        ] + $dates)->assertOk()->assertViewHas('values', fn ($values) => $values == $dates);
    }

    public function test_combined_historical_criteria_and_zero_values_match_in_html_and_csv(): void
    {
        $field = $this->project->customFieldDefinitions()->where('type', CustomFieldType::Boolean)->firstOrFail();
        $tag = $this->project->tags()->create(['name' => 'Casa', 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id]);
        $this->movement(500, '2026-02-01')->update(['concept' => 'Sin coincidencia']);
        $movement = $this->advance(700, '2026-02-02')->movement;
        $movement->update(['concept' => 'Compra 0']);
        $movement->tags()->attach($tag);
        $movement->customFieldValues()->create(['custom_field_definition_id' => $field->id, 'value_boolean' => false]);
        $criteria = [
            'type' => 'expense', 'search' => '0', 'member' => $this->owner->id, 'category' => $this->category->id,
            'account' => $this->bank->id, 'tag' => $tag->id, 'custom_filters' => [$field->id => ['value' => '0']],
            'advance_party' => $this->party->id, 'advance_state' => 'pending',
        ];
        $filter = $this->save($criteria + ['period' => 'this_month']);
        foreach ([$this->party, $tag, $this->category, $this->bank, $field] as $archived) {
            $archived->update(['archived_at' => now()]);
        }
        $this->followingRedirects()->get($this->link('apply', $filter->id))->assertOk()
            ->assertViewHas('movements', fn ($list) => $list->sole()->id === $movement->id)
            ->assertViewHas('movementBalances', fn ($b) => $b[$movement->id][$this->bank->id] === 198800);
        foreach ([$criteria, ['search' => '0'], ['movement' => $movement->id], ['custom_filters' => $criteria['custom_filters']]] as $query) {
            $csv = $this->get(route('movements.export', [$this->project, 'scope' => 'filtered'] + $query))->assertOk()->streamedContent();
            self::assertStringContainsString('Compra 0', $csv);
            self::assertStringNotContainsString('Sin coincidencia', $csv);
        }
    }

    public function test_invalid_criteria_and_missing_references_never_run_a_broader_search(): void
    {
        $member = $this->member('member');
        $field = $this->project->customFieldDefinitions()->where('type', CustomFieldType::Boolean)->firstOrFail();
        $bad = [
            ['period' => 'range', 'from' => '2026-02-01', 'to' => '2026-01-01'],
            ['period' => 'fixed_month', 'month' => '2026-13'],
            ['period' => 'this_month', 'custom_filters' => [$field->id => ['min' => '1']]],
            ['period' => 'this_year', 'custom_filters' => [$field->id => ['value' => '2']]],
        ];
        foreach ($bad as $payload) {
            $this->post($this->link('store'), $payload + ['name' => 'Incorrecto'])->assertSessionHasErrors();
        }
        self::assertDatabaseCount('saved_movement_filters', 0);
        $this->movement(700, '2026-02-04')->update(['concept' => 'No ampliar']);
        $item = $this->save(['period' => 'this_month', 'member' => $member->id, 'search' => 'ampliar']);
        $this->project->memberships()->where('user_id', $member->id)->update(['removed_at' => now()]);
        $this->followingRedirects()->get($this->link('apply', $item->id))->assertOk()->assertSee('Revisa el miembro')
            ->assertDontSee('No ampliar')->assertViewIs('movements.filters.form');
        $this->project->update(['archived_at' => now()]);
        $this->get($this->link('apply', $item->id))->assertOk()->assertSee('cuando se restaure el proyecto')->assertDontSee('No ampliar');
    }

    public function test_reader_owns_filters_but_cannot_export_or_expose_them_to_other_people_or_projects(): void
    {
        $reader = $this->member('reader');
        $this->actingAs($reader)->post($this->link('store'), ['name' => 'Mi consulta privada', 'period' => 'this_year'])->assertRedirect();
        $item = app(PersonalMovementItems::class)->list($this->project, $reader, Kind::Filter)->sole();
        $index = route('movements.index', $this->project);
        $this->get($index)->assertOk()->assertSee('Mi consulta privada')->assertSee('Guardar filtro')->assertDontSee('Exportar esta vista');
        $this->get(route('movements.export', [$this->project, 'scope' => 'filtered']))->assertForbidden();
        foreach ([$this->owner, $this->member('administrator')] as $user) {
            $this->actingAs($user)->get($index)->assertOk()->assertDontSee('Mi consulta privada');
            $this->get($this->link('apply', $item->id))->assertNotFound();
            $this->get($this->link('edit', $item->id))->assertNotFound();
            $this->put($this->link('update', $item->id), ['revision' => 1])->assertNotFound();
            $this->delete($this->link('destroy', $item->id), ['revision' => 1])->assertNotFound();
        }
        $other = app(CreateProject::class)->handle($reader, [
            'name' => 'Otro', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Efectivo', 'account_type' => 'cash', 'initial_balance' => '100',
            'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $this->actingAs($reader)->get(route('movements.filters.apply', [$other, $item->id]))->assertNotFound();
        $this->project->update(['archived_at' => now()]);
        $this->get($index)->assertOk()->assertSee('Mi consulta privada')->assertDontSee('Guardar filtro')->assertDontSee('Eliminar');
        $this->get($this->link('apply', $item->id))->assertRedirect();
        $this->get($this->link('edit', $item->id))->assertForbidden();
        $this->post($this->link('store'))->assertForbidden();
        $this->put($this->link('update', $item->id))->assertForbidden();
        $this->delete($this->link('destroy', $item->id), ['revision' => 1])->assertForbidden();
    }
}
