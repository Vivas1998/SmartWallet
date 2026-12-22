<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Reports\Statistics\IndicatorCalculator;
use App\Actions\Reports\Statistics\StatisticsMonth;
use App\Enums\FinancialIndicator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class StatisticsFoundationTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    public function test_months_align_without_overflow_at_leap_days_and_madrid_midnight(): void
    {
        $march = CarbonImmutable::parse('2024-03-31', 'Europe/Madrid');
        [$current, $leap] = StatisticsMonth::aligned(31, $march, $march->startOfMonth()->subMonth());
        self::assertSame('2024-03-29', $current->end->toDateString());
        self::assertSame('2024-02-29', $leap->end->toDateString());
        [$a, $b] = StatisticsMonth::aligned(29, $leap->start, $leap->start->subYear());
        self::assertSame('2024-02-28', $a->end->toDateString());
        self::assertSame('2023-02-28', $b->end->toDateString());
        self::assertSame('2024-03-31', $march->toDateString());

        $this->travelTo(CarbonImmutable::parse('2025-12-31 23:05:00', 'UTC'));
        $january = StatisticsMonth::through(CarbonImmutable::now());
        self::assertSame('2026-01-01', $january->start->toDateString());
        self::assertSame('2026-01-01', $january->end->toDateString());
        self::assertSame('Europe/Madrid', $january->end->timezoneName);
        self::assertSame(['2025-07', '2025-08', '2025-09', '2025-10', '2025-11', '2025-12'], $january->coverageMonths());
        $this->assertThrows(fn () => StatisticsMonth::through($january->start->addMonth()), InvalidArgumentException::class);
        foreach ([0, 32] as $day) {
            $this->assertThrows(fn () => StatisticsMonth::through($march, $day), InvalidArgumentException::class);
        }
    }

    public function test_partial_period_reuses_report_rules_and_full_budget_without_touching_history(): void
    {
        $this->movement(200000, '2026-02-01', 'income');
        $this->movement(45000, '2026-02-13');
        $this->advance(5500, '2026-02-13');
        $this->movement(3000, '2026-02-14', account: $this->account());
        $this->movement(7000, '2026-02-12')->update(['trashed_at' => now()]);
        $this->movement(8000, '2026-02-25');
        $this->movement(9000, '2026-01-31');
        $month = CarbonImmutable::now();
        $period = StatisticsMonth::through($month, 13);
        $report = $this->reports->statistics($this->project, $this->owner, $period, withCategories: true);
        self::assertSame(200000, $report['income_cents']);
        self::assertSame(45000, $report['expense_cents']);
        self::assertSame(45000, $report['categories']->sum('expense_cents'));
        self::assertSame(5500, $report['advances']['closing']);
        self::assertSame(100000, $report['budget_cents']);
        self::assertSame(55000, $report['remaining_cents']);
        $today = StatisticsMonth::through($month);
        self::assertSame(48000, $this->reports->statistics($this->project, $this->owner, $today)['expense_cents']);
        self::assertSame(45000, $this->reports->statistics($this->project, $this->owner, $today, ['account' => $this->bank->id])['expense_cents']);
        self::assertSame(56000, $this->reports->month($this->project, $month)['expense_cents']);
        $january = StatisticsMonth::through($month->startOfMonth()->subMonth());
        $full = $this->reports->month($this->project, $january->start, withCategories: false);
        self::assertEquals($full, $this->reports->statistics($this->project, $this->owner, $january));
        self::assertDatabaseCount('movements', 7);
    }

    public function test_ten_indicator_units_and_formulas_separate_investment_savings_and_budget(): void
    {
        $calculator = new IndicatorCalculator;
        $month = StatisticsMonth::through(CarbonImmutable::now(), 13);
        $empty = $this->reports->statistics($this->project, $this->owner, $month);
        $empty['budget_cents'] = 0;
        $values = $calculator->monthly($empty);
        self::assertSame(0, $values['monthly_savings']);
        self::assertSame(0, $values['daily_expense']);
        foreach (['savings_rate', 'investment_rate', 'fixed_expense_share', 'loan_payment_rate', 'budget_used',
            'months_covered', 'average_purchase', 'days_without_spending'] as $key) {
            self::assertNull($values[$key]);
        }

        $report = [
            'income_cents' => 200000, 'expense_cents' => 45000, 'consumed_cents' => 49000, 'budget_cents' => 100000,
            'investment_contribution_cents' => 10000, 'investment_withdrawal_cents' => 3000,
            'principal_cents' => 7500, 'interest_cents' => 2300, 'fee_cents' => 200, 'funding_cents' => 500000,
            'sent_cents' => 80000, 'transfer_cents' => 90000, 'savings_contribution_cents' => 6000,
        ] + $empty;
        $values = $calculator->monthly($report, fixedCents: 15000, purchaseCents: 35000, purchases: 4, spendingDays: 3, monthsCovered: 225);
        self::assertSame(array_column(FinancialIndicator::cases(), 'value'), array_keys($values));
        self::assertSame([
            'savings_rate' => 7750, 'investment_rate' => 500, 'fixed_expense_share' => 3333, 'loan_payment_rate' => 500,
            'daily_expense' => 3462, 'average_purchase' => 8750, 'months_covered' => 225,
            'days_without_spending' => 10, 'budget_used' => 4900, 'monthly_savings' => 155000,
        ], $values);
        self::assertSame('days', FinancialIndicator::DaysWithoutSpending->unit());
        self::assertSame('basis_points', FinancialIndicator::SavingsRate->unit());
        self::assertSame('cents', FinancialIndicator::AveragePurchase->unit());
        self::assertSame('hundredths_of_month', FinancialIndicator::MonthsCovered->unit());
        $over = $calculator->monthly(['expense_cents' => 225000, 'consumed_cents' => 225000] + $report);
        self::assertSame(-1250, $over['savings_rate']);
        self::assertSame(22500, $over['budget_used']);
    }

    public function test_history_and_liquidity_distinguish_zero_missing_and_reserved_money(): void
    {
        $calculator = new IndicatorCalculator;
        $month = StatisticsMonth::through(CarbonImmutable::now());
        $partial = $calculator->coverage($month, 250000, 25000, [
            '2025-07' => 99000, '2025-09' => null, '2025-12' => 0, '2026-01' => 100000, '2026-02' => 99000,
        ]);
        self::assertSame(['2025-08', '2025-09', '2025-10', '2025-11'], $partial['missing_months']);
        self::assertSame(50000, $partial['average_expense_cents']);
        self::assertSame(225000, $partial['free_cents']);
        self::assertSame(450, $partial['months_covered']);
        self::assertNull($calculator->coverage($month, 100000, 0, [])['months_covered']);
        self::assertNull($calculator->coverage($month, 100000, 0, ['2026-01' => 0])['months_covered']);
        $complete = array_fill_keys($month->coverageMonths(), 100000);
        self::assertNull($calculator->coverage($month, null, 0, $complete)['months_covered']);
        $low = $calculator->coverage($month, 1000, 5000, $complete);
        self::assertSame([], $low['missing_months']);
        self::assertSame(-4000, $low['free_cents']);
        self::assertSame(0, $low['months_covered']);
    }

    public function test_changes_round_once_and_never_invent_percentages(): void
    {
        $calculator = new IndicatorCalculator;
        self::assertSame(['difference_cents' => null, 'change_basis_points' => null], $calculator->change(1, null));
        self::assertSame(['difference_cents' => 1, 'change_basis_points' => null], $calculator->change(1, 0));
        self::assertSame(['difference_cents' => -1, 'change_basis_points' => -313], $calculator->change(31, 32));
        self::assertSame(3333, $calculator->change(4, 3)['change_basis_points']);
        self::assertSame(10000, $calculator->change(2000000000000000, 1000000000000000)['change_basis_points']);
    }
}
