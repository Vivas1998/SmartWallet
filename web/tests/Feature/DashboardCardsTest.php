<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Planning\DashboardLayout;
use App\Actions\Planning\PersonalPlanning;
use App\Actions\Reports\Statistics\StatisticsPreferences;
use App\Enums\FinancialIndicator;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesBudgetPayments;
use Tests\TestCase;

class DashboardCardsTest extends TestCase
{
    use CreatesBudgetPayments;
    use RefreshDatabase;

    private function display(array $keys, ?User $viewer = null, ?array $indicators = null): TestResponse
    {
        $viewer ??= $this->owner;
        $layout = DashboardLayout::defaults();
        foreach ($layout['blocks'] as $i => $block) {
            $layout['blocks'][$i]['visible'] = in_array($block['key'], $keys, true);
            $layout['blocks'][$i]['width'] = $block['key'] === 'month' ? 'full' : 'half';
        }
        $layout['indicators'] = $indicators ?? $layout['indicators'];
        app(PersonalPlanning::class)->saveLayout($this->project, $viewer, $layout);

        return $this->actingAs($viewer)->get(route('projects.show', $this->project))->assertOk();
    }

    public function test_all_cards_are_available_to_readers_with_empty_states_without_creating_financial_data(): void
    {
        $reader = $this->member('reader');
        $count = $this->project->monthlyBudgets()->count();
        $page = $this->display(array_keys(DashboardLayout::BLOCKS), $reader, array_column(FinancialIndicator::cases(), 'value'));
        foreach (array_keys(DashboardLayout::BLOCKS) as $key) {
            $page->assertSee('data-dashboard-block="'.$key.'"', false);
        }
        $page->assertSeeText('No hay pagos pendientes')->assertSeeText('No hay créditos pendientes')
            ->assertSeeText('No hay objetivos de ahorro activos')->assertSeeText('Sin datos')
            ->assertSeeText('No hay fondos activos')->assertDontSeeText('Añadir movimiento');
        self::assertCount(10, $page->viewData('cards')['indicators']);
        self::assertSame($count, $this->project->monthlyBudgets()->count());
        $this->assertDatabaseCount('movements', 0);
        $this->assertDatabaseCount('statistics_preferences', 0);
        $this->project->update(['archived_at' => now()]);
        $this->get(route('projects.show', $this->project))->assertOk()
            ->assertSee('data-dashboard-block="upcoming"', false)->assertDontSee('data-dashboard-open', false);
    }

    public function test_a_hidden_month_keeps_the_budget_categories_advances_and_personal_statistics_consistent(): void
    {
        $this->movement(200000, '2026-02-01', 'income');
        $purchase = $this->movement(85000, '2026-02-02');
        $this->movement(5000, '2026-02-03', 'refund')->update(['original_movement_id' => $purchase->id]);
        $this->advance(5500, '2026-02-05');
        $this->movement(10000, '2026-02-08')->update(['trashed_at' => now()]);
        $settings = StatisticsPreferences::DEFAULTS;
        $settings['targets'] = ['savings_rate' => ['value' => 5000, 'direction' => 'min']];
        app(StatisticsPreferences::class)->save($this->project, $this->owner, $settings);

        $keys = ['budget', 'categories', 'advances', 'indicators'];
        $page = $this->display($keys)->assertDontSeeText('Así va el mes')
            ->assertSeeText('80,0 % consumido')->assertSee('summary-card__budget--warning', false)
            ->assertSeeText('1.200,00 €')->assertSeeText('60,00 %')->assertSeeText('Objetivo cumplido');
        $cards = $page->viewData('cards');
        self::assertSame(80000, $page->viewData('consumedCents'));
        self::assertSame(80000, $cards['categories']->sum('expense_cents'));
        self::assertSame(5500, $cards['advances']['pending']);
        self::assertSame(0, $cards['advances']['due']);
        self::assertSame([120000, 6000], $cards['indicators']->pluck('value')->all());
        self::assertArrayNotHasKey('upcoming', $cards);

        $this->movement(23000, '2026-02-18');
        $this->display($keys, $this->member('member'))->assertDontSeeText('Objetivo cumplido')
            ->assertSee('summary-card__budget--danger', false)->assertSeeText('-30,00 €', false);
        $this->assertDatabaseCount('statistics_preferences', 1);
    }

    public function test_savings_and_fund_summaries_only_count_active_items_and_valid_movements(): void
    {
        $this->cycle(90000);
        $archived = $this->cycle(25000, 'Fondo archivado');
        $this->project->budgetFunds()->whereKey($archived->fund_id)->update(['archived_at' => now()]);
        $target = $this->project->savingsGoals()->create([
            'name' => 'Colchón', 'financial_account_id' => $this->bank->id, 'target_amount_cents' => 50000,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        $target->replicate()->fill(['name' => 'Objetivo archivado', 'archived_at' => now()])->save();
        foreach ([['contribution', 17000], ['withdrawal', 2000], ['contribution', 3500]] as [$direction, $amount]) {
            $movement = $this->movement($amount, '2026-02-14', $direction === 'contribution' ? 'income' : 'expense');
            if ($amount === 3500) {
                $movement->update(['trashed_at' => now()]);
            }
            $target->allocations()->create(['movement_id' => $movement->id, 'direction' => $direction]);
        }
        $page = $this->display(['savings', 'funds'])->assertSeeText('30 %')->assertSeeText('150,00 € de 500,00 €')
            ->assertSeeText('900,00 €')->assertSeeText('600,00 €')->assertSeeText('Vacaciones')
            ->assertDontSeeText('Fondo archivado')->assertDontSeeText('Objetivo archivado');
        self::assertSame($target->currentAmountCents(), (int) $page->viewData('cards')['savings']->sole()->saved_cents);
    }

    public function test_the_next_thirty_days_cross_years_and_only_show_outstanding_expenses_and_instalments(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00', 'Europe/Madrid'));
        $base = [
            'financial_account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ];
        foreach ([
            ['Hoy mismo', '2026-12-20', 'expense', 'pending'],
            ['Extra del mes', '2027-01-03', 'expense', 'pending'],
            ['Último día', '2027-01-18', 'expense', 'pending'],
            ['Fuera de plazo', '2027-01-19', 'expense', 'pending'],
            ['Pago de ayer', '2026-12-19', 'expense', 'pending'],
            ['Plan cancelado', '2026-12-21', 'expense', 'cancelled'],
            ['Ya hecho', '2026-12-22', 'expense', 'completed'],
            ['Ingreso previsto', '2026-12-23', 'income', 'pending'],
        ] as [$concept, $date, $type, $status]) {
            $this->project->plannedMovements()->create($base + [
                'type' => $type, 'status' => $status, 'concept' => $concept, 'due_on' => $date, 'amount_cents' => 850,
            ]);
        }
        $this->project->recurrenceTemplates()->create($base + [
            'type' => 'expense', 'amount_cents' => 1500, 'concept' => 'Fibra',
            'frequency' => 'monthly', 'start_on' => '2026-12-28', 'anchor_day' => 28, 'next_occurrence_on' => '2026-12-28',
        ]);
        $loan = $this->project->loans()->create([
            'name' => 'Coche', 'kind' => 'personal', 'financial_account_id' => $this->bank->id,
            'category_id' => $this->category->id, 'created_by_user_id' => $this->owner->id,
            'icon' => 'bank', 'color' => '#147d68', 'started_on' => '2026-01-01', 'original_cents' => 100000,
            'opening_cents' => 100000, 'remaining_cents' => 95000, 'months' => 19, 'instalment_cents' => 5000,
            'anchor_day' => 1, 'next_on' => '2027-01-01', 'rate_type' => 'fixed', 'rate_milli' => 0, 'budget_mode' => 'none',
        ]);
        $loan->replicate()->fill(['name' => 'Liquidado', 'remaining_cents' => 0, 'next_on' => null])->save();
        $page = $this->display(['upcoming', 'loans'])->assertSeeText('950,00 €')->assertDontSeeText('Liquidado')
            ->assertSeeText('1 pago más · 8,50 €')->assertSeeText('90,50 €')
            ->assertSee(route('calendar.index', [$this->project, 'month' => '2027-01', 'day' => '2027-01-01']));
        self::assertSame(['Hoy mismo', 'Fibra', 'Cuota · Coche', 'Extra del mes', 'Último día'], array_column($page->viewData('cards')['upcoming'], 'concept'));
        $this->assertDatabaseCount('movements', 0);
    }
}
