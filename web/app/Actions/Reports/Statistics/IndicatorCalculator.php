<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use App\Enums\FinancialIndicator as Indicator;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;

final class IndicatorCalculator
{
    /** La falta de referencia se distingue de una referencia de cero euros. */
    public function change(int $current, ?int $reference, int $periods = 1): array
    {
        // Para una media, el porcentaje usa la suma sin redondear previamente los céntimos.
        $mean = $reference === null ? null : $this->mean($reference, $periods);

        return [
            'difference_cents' => $mean === null ? null : $current - $mean,
            'change_basis_points' => $mean === null ? null : $this->ratio($current * $periods - $reference, $reference, 10000),
        ];
    }

    public function mean(int $total, int $periods, int $scale = 1): ?int
    {
        return $this->ratio($total, $periods, $scale);
    }

    /** Los datos aún no disponibles se dejan sin evaluar, incluso si hay un objetivo. */
    public function monthly(
        array $report,
        ?int $fixedCents = null,
        ?int $purchaseCents = null,
        ?int $purchases = null,
        ?int $spendingDays = null,
        ?int $monthsCovered = null,
    ): array {
        $days = $report['end']->day;
        $income = $report['income_cents'];
        $expense = $report['expense_cents'];
        $savings = $income - $expense;
        $payments = $report['principal_cents'] + $report['interest_cents'] + $report['fee_cents'];

        return [
            Indicator::SavingsRate->value => $this->ratio($savings, $income, 10000),
            Indicator::InvestmentRate->value => $this->ratio($report['investment_contribution_cents'], $income, 10000),
            Indicator::FixedExpenseShare->value => $fixedCents === null ? null : $this->ratio($fixedCents, $expense, 10000),
            Indicator::LoanPaymentRate->value => $this->ratio($payments, $income, 10000),
            Indicator::DailyExpense->value => $this->ratio($expense, $days),
            Indicator::AveragePurchase->value => $purchaseCents === null ? null : $this->ratio($purchaseCents, $purchases ?? 0),
            Indicator::MonthsCovered->value => $monthsCovered,
            Indicator::DaysWithoutSpending->value => $spendingDays === null ? null : $days - $spendingDays,
            Indicator::BudgetUsed->value => $this->ratio($report['consumed_cents'], $report['budget_cents'], 10000),
            Indicator::MonthlySavings->value => $savings,
        ];
    }

    /** @param array<string,int|null> $expenses Gasto neto por AAAA-MM. Ausente o null significa mes sin histórico. */
    public function coverage(StatisticsMonth $month, ?int $liquidCents, int $reservedCents, array $expenses): array
    {
        $months = $month->coverageMonths();
        $available = array_filter(array_intersect_key($expenses, array_flip($months)), fn ($value) => $value !== null);
        $total = array_sum($available);
        $free = $liquidCents === null ? null : $liquidCents - $reservedCents;

        return [
            'liquid_cents' => $liquidCents,
            'reserved_cents' => $reservedCents,
            'free_cents' => $free,
            'missing_months' => array_values(array_diff($months, array_keys($available))),
            'average_expense_cents' => $this->ratio($total, count($available)),
            'months_covered' => $free === null ? null : $this->ratio(max(0, $free), $total, 100 * count($available)),
        ];
    }

    /** Un solo redondeo, sin dividir por cero ni pasar importes por coma flotante. */
    private function ratio(int $numerator, int $denominator, int $scale = 1): ?int
    {
        if ($denominator <= 0) {
            return null;
        }

        return BigInteger::of($numerator)->multipliedBy($scale)->dividedBy($denominator, RoundingMode::HalfUp)->toInt();
    }
}
