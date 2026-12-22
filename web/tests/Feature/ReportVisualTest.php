<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Projects\CreateProject;
use App\Support\ReportScale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAdvanceScenario;
use Tests\TestCase;

class ReportVisualTest extends TestCase
{
    use CreatesAdvanceScenario;
    use RefreshDatabase;

    public function test_linear_scale_keeps_signs_and_handles_single_values_and_flat_months(): void
    {
        $scale = new ReportScale([null, -2500, 0, 7500]);
        self::assertSame(0.0, $scale->position(-2500));
        self::assertSame(25.0, $scale->position(0));
        self::assertSame(100.0, $scale->position(7500));
        self::assertContains(0, $scale->ticks());
        self::assertSame([0], (new ReportScale([null, 0]))->ticks());
        self::assertSame(100.0, (new ReportScale([-2500]))->position(0));
    }

    public function test_annual_series_distinguish_zero_unknown_months_and_planning_and_link_to_the_filtered_month(): void
    {
        $this->movement(5000, '2026-02-01');
        $account = $this->bank->id;
        $page = $this->get(route('reports.annual', [$this->project, 'year' => 2026, 'account' => $account]))
            ->assertOk()->assertSee('id="annual-chart-table"', false)->assertSee('href="#annual-chart-table"', false)
            ->assertSee('Mes en curso')->assertSee('Planificación')
            ->assertSee(route('reports.monthly', [$this->project, 'month' => '2026-02', 'account' => $account]));
        self::assertSame(2, substr_count($page->getContent(), '<line class="report-trend__line '));
        self::assertSame(4, substr_count($page->getContent(), '<i class="report-trend__marker '));
        self::assertSame(12, substr_count($page->getContent(), 'data-trend-point'));

        $this->get(route('reports.annual', [$this->project, 'year' => 2024]))
            ->assertOk()->assertSee('Sin histórico')->assertSee('No hay valores calculables')
            ->assertDontSee('data-trend-picks')->assertSee('id="annual-chart-table"', false);
    }

    public function test_indicator_graph_does_not_interpolate_over_a_gap_and_honours_a_zero_target(): void
    {
        $this->movement(1000, '2025-12-01');
        $this->movement(2000, '2026-02-01');
        $this->put(route('reports.indicators.update', $this->project), [
            'liquidity' => 'automatic', 'targets' => ['monthly_savings' => ['direction' => 'min', 'value' => '0']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $page = $this->get(route('reports.indicators', [$this->project, 'indicator' => 'average_purchase', 'range' => '3']))
            ->assertOk()->assertSee('No hubo compras con parte propia.')->assertDontSee('report-trend__line--0')
            ->assertSee('id="indicator-chart-table"', false)->assertDontSee('report-trend__rule--goal');
        self::assertSame(2, substr_count($page->getContent(), 'report-trend__marker--0'));
        $this->get(route('reports.indicators', [$this->project, 'indicator' => 'monthly_savings', 'range' => '3']))
            ->assertOk()->assertSee('report-trend__rule--goal')->assertSee('Mín. 0,00 €')->assertSee('report-trend__line--0');
    }

    public function test_net_refund_has_a_left_bar_and_exact_amount_in_reports(): void
    {
        $this->movement(12000, '2026-01-03');
        $this->movement(7500, '2026-02-03', 'refund');
        foreach (['monthly', 'compare', 'spending', 'money-flow'] as $name) {
            $page = $this->get(route('reports.'.$name, $this->project))->assertOk()->assertSee('report-bar__zero');
            self::assertMatchesRegularExpression('/--origin: [1-9][\d.]*%; --offset: 0%; --length: [1-9][\d.]*%/', $page->getContent());
            $page->assertSee($name === 'spending' ? '-195,00 €' : '-75,00 €');
        }
    }

    public function test_removing_filters_retains_the_other_filter_period_and_spending_selection(): void
    {
        $filters = ['account' => $this->bank->id, 'category' => $this->category->id];
        $this->get(route('reports.monthly', [$this->project, 'month' => '2025-12', ...$filters]))
            ->assertOk()->assertSee('Quitar Cuenta · Banco')->assertSee('Quitar todos los filtros')
            ->assertSee(route('reports.annual', [$this->project, 'year' => '2025', ...$filters]))
            ->assertSee(route('reports.money-flow', [$this->project, 'month' => '2025-12', 'accounts' => [$this->bank->id]]))
            ->assertSee(route('reports.monthly', [$this->project, 'month' => '2025-12', 'category' => $this->category->id]))
            ->assertSee('href="'.route('reports.monthly', [$this->project, 'month' => '2025-12']).'"', false);

        $period = ['mode' => 'months', 'periods' => ['2025-12', '2026-01', '2026-02'], 'focus' => 2];
        $this->get(route('reports.spending', [$this->project, ...$period, ...$filters]))
            ->assertOk()->assertSee(route('reports.spending', [$this->project, ...$period]))
            ->assertSee(route('reports.spending', [$this->project, ...$period, 'account' => $this->bank->id]))
            ->assertSee(route('reports.monthly', [$this->project, 'month' => '2026-02', ...$filters]));
    }

    public function test_month_and_year_reject_other_projects_accounts_and_categories(): void
    {
        $other = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Otro', 'color' => '#147d68', 'icon' => 'home', 'account_name' => 'Otra cuenta',
            'account_type' => 'checking', 'initial_balance' => '0', 'initial_balance_date' => '2025-01-01',
            'monthly_budget' => '100',
        ]);
        foreach (['monthly', 'annual'] as $name) {
            $this->get(route('reports.'.$name, [
                $this->project, 'account' => $other->financialAccounts()->sole()->id,
                'category' => $other->categories()->whereNull('parent_id')->firstOrFail()->id,
            ]))->assertSessionHasErrors(['account', 'category']);
        }
    }
}
