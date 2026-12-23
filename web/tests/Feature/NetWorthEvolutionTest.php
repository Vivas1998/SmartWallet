<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

final class NetWorthEvolutionTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function url(array $query = []): string
    {
        return route('net-worth.history', [$this->project, ...$query]);
    }

    public function test_default_months_partial_end_and_selected_detail_use_the_actual_prior_closings(): void
    {
        $this->movement(12000, '2026-01-03');
        $this->movement(9000, '2026-02-01', 'income');
        $this->get(route('net-worth.show', $this->project))->assertOk()->assertSee($this->url());
        $page = $this->get($this->url())->assertOk()->assertSee('Evolución del patrimonio')
            ->assertSee('Desglose del 20/02/2026')->assertSee('Banco')->assertSee('+90,00 €')->assertSee('-30,00 €')
            ->assertSee('Desde el 31/01/2026')->assertSee('Desde el 31/12/2025')->assertSee('data-worth-plot', false);
        self::assertSame('monthly', $page->viewData('frequency'));
        self::assertCount(12, $page->viewData('timeline'));
        self::assertSame('2025-03-31', $page->viewData('timeline')->keys()->first());
        self::assertSame(197000, $page->viewData('detail')['net_cents']);
        self::assertSame('2026-01-31', $page->viewData('extremes')['Mínimo']['date']);
        $january = $this->get($this->url(['date' => '2026-01-31']))->assertOk()->assertSee('Desglose del 31/01/2026');
        self::assertSame(188000, $january->viewData('detail')['net_cents']);
        self::assertSame([-12000, -12000], array_column($january->viewData('changes'), 'amount'));
    }

    public function test_daily_comparisons_outside_the_range_do_not_change_extremes_and_zero_is_a_real_balance(): void
    {
        $this->movement(201000, '2026-02-02');
        $this->movement(1000, '2026-02-04', 'income');
        $this->movement(30000, '2026-02-05', 'income');
        $page = $this->get($this->url(['from' => '2026-02-02', 'through' => '2026-02-04']))
            ->assertOk()->assertSee('0,00 €')->assertSee('-10,00 €');
        self::assertSame('daily', $page->viewData('frequency'));
        self::assertCount(3, $page->viewData('timeline'));
        self::assertSame(0, $page->viewData('extremes')['Máximo']['net_cents']);
        self::assertSame(-1000, $page->viewData('extremes')['Mínimo']['net_cents']);
        self::assertSame([-200000, -200000], array_column($page->viewData('changes'), 'amount'));
        $single = $this->get($this->url(['from' => '2026-02-04', 'through' => '2026-02-04']))->assertOk();
        self::assertSame(50, $single->viewData('chart')['points']['2026-02-04']['x']);
        self::assertCount(1, $single->viewData('chart')['segments'][0]);
    }

    public function test_annual_detail_uses_november_for_december_and_keeps_only_year_end_points(): void
    {
        $this->bank->update(['initial_balance_date' => '2024-12-01']);
        $this->movement(1200, '2025-09-10');
        $this->movement(700, '2025-12-03', 'income');
        $page = $this->get($this->url(['from' => '2018-01-01', 'through' => '2026-02-20', 'date' => '2025-12-31']))
            ->assertOk()->assertSee('Desde el 30/11/2025')->assertSee('Desde el 31/12/2024');
        self::assertSame('yearly', $page->viewData('frequency'));
        self::assertCount(9, $page->viewData('timeline'));
        self::assertSame([700, -500], array_column($page->viewData('changes'), 'amount'));
        self::assertNull($page->viewData('chart')['points']['2018-12-31']['y']);
    }

    public function test_axis_is_rounded_but_the_plot_keeps_cents_and_the_zero_crossing(): void
    {
        $this->movement(200001, '2026-02-02');
        $this->movement(200002, '2026-02-03', 'income');
        $page = $this->get($this->url(['from' => '2026-02-02', 'through' => '2026-02-03']))
            ->assertOk()->assertSee('-0,01 €')->assertSee('2.000,01 €');
        $chart = $page->viewData('chart');
        self::assertGreaterThan(0, $chart['zero']);
        self::assertLessThan(100, $chart['zero']);
        self::assertContains(0, array_column($chart['ticks'], 'value'));
        self::assertGreaterThan($chart['zero'], $chart['points']['2026-02-02']['y']);
        self::assertLessThan($chart['zero'], $chart['points']['2026-02-03']['y']);
    }

    public function test_history_before_the_first_account_has_no_chart_or_invented_variation(): void
    {
        $page = $this->get($this->url(['from' => '2024-02-01', 'through' => '2024-02-29']))
            ->assertOk()->assertSee('Todavía no hay datos')->assertDontSee('data-worth-plot', false);
        self::assertNull($page->viewData('chart'));
        $this->get($this->url(['from' => '2024-12-31', 'through' => '2025-01-01', 'date' => '2024-12-31']))
            ->assertOk()->assertSee('En este cierre todavía no había datos');
        $this->get($this->url(['from' => '2025-01-01', 'through' => '2025-01-01']))
            ->assertOk()->assertSee('Sin referencia')->assertDontSee('Desde el 31/12/2024');
    }

    public function test_unknown_capital_splits_the_line_and_excludes_incomplete_balances(): void
    {
        $this->post(route('loans.store', $this->project), [
            'name' => 'Crédito antiguo', 'kind' => 'car', 'icon' => 'car', 'color' => '#147d68',
            'origin' => 'existing', 'started_on' => '2025-06-01', 'original' => '1000', 'opening' => '800',
            'rate' => '3', 'months' => 12, 'next_on' => '2026-03-01', 'rate_type' => 'fixed',
            'budget_mode' => 'none', 'fee_type' => 'fixed',
            'financial_account_id' => $this->bank->id, 'category_id' => $this->category->id,
        ])->assertSessionHasNoErrors();

        $page = $this->get($this->url(['date' => '2025-12-31']))->assertOk()
            ->assertSee('Crédito antiguo')->assertSee('Cierre incompleto')
            ->assertSee('Faltan recibos históricos por vincular')->assertDontSee('Variación mensual');
        self::assertSame([3, 1], array_map('count', $page->viewData('chart')['segments']));
        self::assertSame('2026-02-20', $page->viewData('extremes')['Mínimo']['date']);
        $this->get($this->url())->assertOk()->assertSee('Sin referencia')->assertSee('Incompleto · 31/12/2025');
        $this->get($this->url(['from' => '2026-01-01', 'through' => '2026-01-03']))
            ->assertOk()->assertSee('No hay cierres completos')->assertSee('Crédito antiguo');
    }

    public function test_archived_filter_restores_past_balances_even_when_the_current_balance_is_zero(): void
    {
        $cash = $this->account('Caja archivada');
        $this->movement(10000, '2026-01-10', account: $cash);
        $cash->update(['archived_at' => now()]);
        $this->get($this->url(['date' => '2025-12-31']))->assertOk()->assertDontSee('Caja archivada');
        $page = $this->get($this->url(['date' => '2025-12-31', 'archived' => 1]))
            ->assertOk()->assertSee('Caja archivada')->assertSee('Archivada')
            ->assertSee(route('net-worth.show', [$this->project, 'archived' => 1]));
        self::assertSame(210000, $page->viewData('detail')['net_cents']);
        self::assertSame(200000, $page->viewData('timeline')->last()['net_cents']);
    }

    public function test_only_current_members_can_read_and_each_keeps_their_own_preference(): void
    {
        $this->advance(4500);
        $reader = $this->member('reader');
        $this->patch(route('net-worth.advances', $this->project), ['include_advances' => 1])->assertSessionHasNoErrors();
        $this->project->update(['archived_at' => now()]);
        $owner = $this->get($this->url())->assertOk()->assertSee('Adelantos incluidos');
        self::assertSame(200000, $owner->viewData('detail')['net_cents']);
        $page = $this->actingAs($reader)->get($this->url())->assertOk()->assertSee('Adelantos excluidos');
        self::assertSame(195500, $page->viewData('detail')['net_cents']);
        $this->project->memberships()->where('user_id', $reader->id)->update(['removed_at' => now()]);
        $this->get($this->url())->assertForbidden();
        $this->actingAs(User::factory()->create())->get($this->url(['date' => 'invalid']))->assertForbidden();
        auth()->logout();
        $this->get($this->url())->assertRedirect(route('login'));
    }

    public function test_rejects_bad_dates_invalid_points_and_oversized_explicit_frequencies(): void
    {
        foreach ([
            ['from' => '2026-01-01'],
            ['through' => '2026-01-01'],
            ['from' => '2026-01-05', 'through' => '2026-01-01'],
            ['from' => '2026-02-01', 'through' => '2026-02-21'],
            ['from' => '2025-02-29', 'through' => '2025-03-01'],
            ['date' => '2025-01-31'],
            ['date' => '2026-01-30'],
            ['frequency' => 'weekly'],
            ['archived' => 2],
            ['from' => '2024-01-01', 'through' => '2025-01-01', 'frequency' => 'daily'],
            ['from' => '2015-12-31', 'through' => '2025-12-31', 'frequency' => 'monthly'],
        ] as $query) {
            $this->getJson($this->url($query))->assertUnprocessable();
        }
    }
}
