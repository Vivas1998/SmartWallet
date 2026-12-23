<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\FinancialScenario;
use App\Models\Movement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class SimulatorTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function input(array $overrides = []): array
    {
        return $overrides + [
            'intent' => 'save', 'name' => 'Mi escenario', 'start_month' => '2026-03', 'duration_months' => '12',
            'source' => 'manual', 'income' => '2.000,00', 'expense' => '1200', 'investment' => '100', 'other_cash_flow' => '-200',
            'changes' => [
                ['name' => 'Subida', 'kind' => 'income', 'direction' => 'increase', 'amount' => '150,50',
                    'start_on' => '2026-03-01', 'frequency' => 'monthly', 'end_on' => '2026-04-01'],
                ['name' => 'Viaje', 'kind' => 'expense', 'direction' => 'increase', 'amount' => '201',
                    'start_on' => '2026-03-31', 'frequency' => 'once'],
            ],
        ];
    }

    private function store(array $overrides = []): FinancialScenario
    {
        $this->post(route('simulator.store', $this->project), $this->input($overrides))->assertSessionHasNoErrors();
        $saved = FinancialScenario::latest('id')->firstOrFail();
        $this->assertSame(auth()->id(), $saved->user_id);

        return $saved;
    }

    public function test_private_preview_then_save_edit_duplicate_and_delete_without_posting_movements(): void
    {
        $this->get(route('simulator.index', $this->project))->assertOk()->assertSee('Nuevo escenario');
        $this->get(route('simulator.create', $this->project))->assertOk()->assertSee('Añadir cambio');
        $this->post(route('simulator.store', $this->project), $this->input(['intent' => 'preview']))
            ->assertOk()->assertSee('Vista previa sin guardar')->assertSee('9.700,00 €')->assertSee('8.100,00 €')
            ->assertSee('data-key="2027-02"', false)->assertSee('Cada mes hasta 01/04/2026');
        self::assertSame(0, FinancialScenario::count());
        $saved = $this->store(['user_id' => 999, 'project_id' => 999]);
        $args = [$this->project, $saved];
        self::assertSame($this->project->id, $saved->project_id);
        self::assertSame(15050, $saved->changes[0]['amount_cents']);
        self::assertSame(-20000, $saved->reference['other_cash_flow_cents']);
        $this->get(route('simulator.edit', $args))->assertOk()->assertSee('150,50')->assertSee('-200,00');
        $this->put(route('simulator.update', $args), $this->input(['intent' => 'preview', 'changes' => []]))
            ->assertOk()->assertSee('9.600,00 €')->assertDontSee('value="Subida"', false);
        self::assertCount(2, $saved->refresh()->changes);
        $this->put(route('simulator.update', $args), $this->input(['name' => 'Revisado', 'changes' => []]))
            ->assertRedirect(route('simulator.show', $args));
        $this->get(route('simulator.show', $args))->assertOk()->assertSee('Revisado')->assertSee('9.600,00 €');
        $this->post(route('simulator.duplicate', $args))->assertRedirect();
        $copy = FinancialScenario::where('name', 'Copia de Revisado')->sole();
        self::assertSame([], $copy->changes);
        $this->get(route('simulator.index', $this->project))->assertOk()->assertSee('Eliminar escenario');
        $this->delete(route('simulator.destroy', $args))->assertRedirect(route('simulator.index', $this->project));
        self::assertSame($copy->id, FinancialScenario::sole()->id);
        self::assertSame(0, Movement::count());
    }

    public function test_comparison_respects_order_calendar_months_and_unavailable_references(): void
    {
        $first = $this->store(['name' => 'Primero']);
        $second = $this->store(['name' => 'Segundo', 'start_month' => '2027-05', 'duration_months' => '1', 'changes' => []]);
        $third = $this->store(['name' => 'Anterior', 'source' => 'recent', 'start_month' => '2024-01', 'changes' => []]);
        $ids = [$second->id, $first->id, $third->id];
        $this->get(route('simulator.compare', [$this->project, 'ids' => $ids]))->assertOk()
            ->assertSeeInOrder(['Segundo', 'Primero', 'Anterior'])->assertSee('No hay meses completos')
            ->assertSee('las referencias difieren')->assertSee('data-key="2027-05"', false)
            ->assertDontSee('data-key="2027-03"', false)->assertDontSee('data-key="2024-01"', false);
        foreach ([[], [$first->id, $first->id], [...$ids, 99], ['x']] as $invalid) {
            $this->getJson(route('simulator.compare', [$this->project, 'ids' => $invalid]))->assertUnprocessable();
        }
        $this->get(route('simulator.show', [$this->project, $third]))->assertOk()->assertDontSee('data-plot');
    }

    public function test_three_ten_year_plans_include_all_closings_and_flag_negative_projections(): void
    {
        $ids = [];
        foreach (['Alquiler', 'Compra', 'Reforma'] as $name) {
            $ids[] = $this->store(['duration_months' => '120', 'expense' => '3300', 'name' => $name])->id;
        }
        $response = $this->get(route('simulator.compare', [$this->project, 'ids' => $ids]))
            ->assertOk()->assertSee('Saldo negativo')->assertSee('data-key="2036-02"', false)
            ->assertDontSee('data-key="2036-03"', false)->assertDontSee('las referencias difieren');
        self::assertSame(360, substr_count($response->getContent(), 'data-key="'));
    }

    public function test_unknown_balance_is_not_rendered_as_zero_and_history_gaps_are_explained(): void
    {
        $plan = $this->store(['start_month' => '2024-01', 'changes' => []]);
        $this->get(route('simulator.show', [$this->project, $plan]))->assertOk()
            ->assertSee('Falta el saldo de partida')->assertSee('9.600,00 €')->assertDontSee('Saldo al cierre');
        $this->post(route('simulator.store', $this->project), $this->input([
            'intent' => 'preview', 'source' => 'history', 'from_month' => '2024-11', 'to_month' => '2025-02',
        ]))->assertOk()->assertSee('La media excluye los meses sin historial')->assertSee('11/2024 a 12/2024');
    }

    public function test_history_period_remains_pinned_and_invalid_edits_keep_the_draft(): void
    {
        $plan = $this->store(['source' => 'recent', 'name' => '<b>Personal</b>']);
        self::assertEquals(['mode' => 'history', 'from_month' => '2025-08', 'to_month' => '2026-01'], $plan->reference);
        $edit = route('simulator.edit', [$this->project, $plan]);
        $this->get($edit)->assertOk()->assertSee('2025-08')->assertSee('2026-01')->assertSee('<b>Personal</b>')
            ->assertDontSee('<b>Personal</b>', false);
        $this->from($edit)->put(route('simulator.update', [$this->project, $plan]),
            $this->input(['name' => 'Mi borrador', 'income' => 'error', 'changes' => []]))
            ->assertRedirect($edit)->assertSessionHasErrors('income');
        $this->get($edit)->assertOk()->assertSee('Mi borrador')->assertDontSee('value="Subida"', false);
        self::assertCount(2, $plan->refresh()->changes);
    }

    public function test_invalid_inputs_cannot_write_a_scenario(): void
    {
        $row = $this->input()['changes'][0];
        foreach ([
            ['duration_months' => 121], ['other_cash_flow' => '23.2.1'],
            ['source' => 'history', 'from_month' => '2026-01', 'to_month' => '2026-02'],
            ['changes' => [['start_on' => '2026-02-28'] + $row]],
            ['changes' => [['amount' => '-1'] + $row]], ['changes' => [['amount' => '0,00'] + $row]],
            ['changes' => [['kind' => 'repayment', 'loan_id' => '999'] + $row]],
            ['changes' => [['kind' => 'loan', 'rate' => '101', 'term_months' => '12'] + $row]],
            ['changes' => [['kind' => 'expense', 'frequency' => null] + $row]],
        ] as $invalid) {
            $this->postJson(route('simulator.store', $this->project), $this->input($invalid))->assertUnprocessable();
        }
        self::assertSame(0, FinancialScenario::count());
    }

    public function test_financing_and_repayment_are_hypothetical_and_the_user_sees_warnings(): void
    {
        $loan = $this->project->loans()->create([
            'icon' => 'wallet', 'color' => '#147d68', 'anchor_day' => 15, 'next_on' => '2026-03-15',
            'name' => 'Préstamo', 'kind' => 'personal', 'financial_account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'created_by_user_id' => $this->owner->id, 'started_on' => '2026-01-01', 'original_cents' => 100000,
            'opening_cents' => 100000, 'remaining_cents' => 100000, 'months' => 10, 'instalment_cents' => 10000,
            'rate_type' => 'fixed', 'rate_milli' => 0, 'budget_mode' => 'full',
        ]);
        $scenario = $this->store(['changes' => [
            ['name' => 'Coche', 'kind' => 'loan', 'rate' => '3,50', 'term_months' => '24', 'amount' => '1200', 'start_on' => '2026-03-01'],
            ['name' => 'Anticipo', 'kind' => 'repayment', 'loan_id' => (string) $loan->id, 'amount' => '2500', 'start_on' => '2026-03-01'],
        ]]);
        self::assertSame(3500, $scenario->changes[0]['rate_milli']);
        $args = [$this->project, $scenario];
        $this->get(route('simulator.edit', $args))->assertOk()->assertSee('3,500')->assertSee('Préstamo');
        $this->get(route('simulator.show', $args))->assertOk()->assertSee('Cuota de')->assertSee('solo quedaban 1.000,00 €')
            ->assertSee('Ahorro neto');
        self::assertSame(100000, $loan->refresh()->remaining_cents);
        self::assertSame(1, $this->project->loans()->count());
        $loan->update(['remaining_cents' => 0]);
        $this->get(route('simulator.show', $args))->assertOk()->assertSee('Revisa la amortización')->assertDontSee('data-plot');
    }

    public function test_reader_owns_their_plans_and_archive_is_read_only(): void
    {
        $own = $this->store();
        $reader = $this->member('reader');
        $this->actingAs($reader);
        $this->get(route('simulator.index', $this->project))->assertOk()->assertDontSee('Mi escenario');
        $args = [$this->project, $own];
        $this->get(route('simulator.edit', $args))->assertNotFound();
        $this->get(route('simulator.show', $args))->assertNotFound();
        $this->put(route('simulator.update', $args), $this->input(['intent' => 'preview']))->assertNotFound();
        $this->post(route('simulator.duplicate', $args))->assertNotFound();
        $this->delete(route('simulator.destroy', $args))->assertNotFound();
        $mine = $this->store(['name' => 'Del lector']);
        $this->get(route('simulator.compare', [$this->project, 'ids' => [$mine->id, $own->id]]))->assertNotFound();
        $args = [$this->project, $mine];
        $this->project->update(['archived_at' => now()]);
        $this->get(route('simulator.index', $this->project))->assertOk()->assertSee('Del lector')->assertDontSee('Nuevo escenario');
        $this->get(route('simulator.compare', [$this->project, 'ids' => [$mine->id]]))->assertOk()->assertDontSee('Duplicar escenario');
        $this->get(route('simulator.edit', $args))->assertForbidden();
        $this->put(route('simulator.update', $args), $this->input())->assertForbidden();
        $this->post(route('simulator.duplicate', $args))->assertForbidden();
        $this->delete(route('simulator.destroy', $args))->assertForbidden();
        $this->project->memberships()->where('user_id', $reader->id)->update(['removed_at' => now()]);
        $this->get(route('simulator.show', $args))->assertForbidden();
    }
}
