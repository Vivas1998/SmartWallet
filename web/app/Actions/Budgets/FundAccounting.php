<?php

declare(strict_types=1);

namespace App\Actions\Budgets;

use App\Models\BudgetFundCycle;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class FundAccounting
{
    /** Incluye el mes de vencimiento. Se reparte el resto en céntimos sin exceder el objetivo. */
    public function monthlyAmount(BudgetFundCycle $cycle, CarbonImmutable $month, int $pendingCents): int
    {
        $current = $month->year * 12 + $month->month;
        $first = $cycle->start_month->year * 12 + $cycle->start_month->month;
        $last = $cycle->due_on->year * 12 + $cycle->due_on->month;
        if ($cycle->closed_at || $current < $first || $current > $last || $pendingCents <= 0) {
            return 0;
        }

        $months = $last - $current + 1;

        return min($pendingCents, $cycle->monthly_cents ?? intdiv($pendingCents + $months - 1, $months));
    }

    /** @return array{covered_cents:int, budget_cents:int} */
    public function payment(int $expenseCents, int $availableCents): array
    {
        if ($expenseCents <= 0 || $availableCents < 0) {
            throw ValidationException::withMessages(['amount' => 'Revisa el importe del gasto y el saldo del fondo.']);
        }

        $covered = min($expenseCents, $availableCents);

        return ['covered_cents' => $covered, 'budget_cents' => $expenseCents - $covered];
    }

    /**
     * Se devuelve primero el exceso que consumió presupuesto y después se repone el fondo.
     * El límite es la parte propia del gasto, descontados los adelantos y las devoluciones previas.
     *
     * @return array{fund_cents:int, budget_cents:int}
     */
    public function refund(int $expenseCents, int $coveredCents, int $previousRefunds, int $refundCents): array
    {
        $remaining = $expenseCents - $previousRefunds;
        if ($coveredCents < 0 || $coveredCents > $expenseCents || $previousRefunds < 0 || $refundCents <= 0 || $refundCents > $remaining) {
            throw ValidationException::withMessages(['amount' => 'La devolución no corresponde al importe pendiente del gasto.']);
        }

        $budget = min($refundCents, max(0, $remaining - $coveredCents));

        return ['fund_cents' => $refundCents - $budget, 'budget_cents' => $budget];
    }
}
