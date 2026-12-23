<?php

declare(strict_types=1);

namespace App\Actions\Planning;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** Proyección en céntimos a partir de una referencia mensual y cambios fechados. */
final class ProjectionTimeline
{
    public function calculate(
        CarbonImmutable $start,
        int $duration,
        array $baseline,
        ?int $opening,
        array $changes,
        array $loanEvents,
    ): array {
        $events = $this->events($start, $duration, $changes, $loanEvents);
        $reference = $baseline + ['allocation_cents' => 0, 'available_change_cents' => $baseline['cash_change_cents']];
        $months = $years = $warnings = $total = [];
        for ($offset = 0; $offset < $duration; $offset++) {
            $month = $start->addMonths($offset);
            $key = $month->format('Y-m');
            $entries = $events[$key] ?? [];
            $delta = $this->impact($entries);
            $projected = $this->add($reference, $delta);
            $flows = compact('reference', 'projected', 'delta');
            $total = $this->accumulate($total, $flows, $key);
            $year = $month->year;
            $years[$year] = $this->accumulate($years[$year] ?? [], $flows, $key);

            $balances = [
                'reference_balance_cents' => $this->balance($opening, $total['reference']['cash_change_cents']),
                'balance_cents' => $this->balance($opening, $total['projected']['cash_change_cents']),
                'available_cents' => $this->balance($opening, $total['projected']['available_change_cents']),
            ];
            $months[$key] = $flows + $balances + [
                'events' => $entries,
                'cumulative_savings_cents' => $total['projected']['savings_cents'],
                'cumulative_delta' => $total['delta'],
            ];
            // Los cierres son saldos en una fecha, nunca se suman entre meses.
            $years[$year] = array_replace($years[$year], $balances);
            $total = array_replace($total, $balances);

            if ($balances['balance_cents'] < 0) {
                $warnings[] = ['code' => 'negative_balance', 'month' => $key, 'amount_cents' => $balances['balance_cents']];
            } elseif ($balances['available_cents'] < 0) {
                $warnings[] = ['code' => 'negative_available', 'month' => $key, 'amount_cents' => $balances['available_cents']];
            }
            foreach (['income_cents', 'expense_cents', 'investment_cents'] as $field) {
                if ($projected[$field] < 0 && $delta[$field] < 0) {
                    $warnings[] = ['code' => 'negative_projection', 'month' => $key, 'field' => $field, 'amount_cents' => $projected[$field]];
                }
            }
        }

        return compact('months', 'years', 'total', 'warnings');
    }

    /** Cada aparición conserva el día original después de un febrero o de un mes corto. */
    private function events(CarbonImmutable $start, int $duration, array $changes, array $loanEvents): array
    {
        $events = [];
        foreach ($loanEvents as $event) {
            $events[substr($event['date'], 0, 7)][] = $event;
        }
        $end = $start->addMonths($duration)->subDay()->toDateString();
        foreach ($changes as $index => $change) {
            if (in_array($change['kind'], ['loan', 'repayment'], true)) {
                continue;
            }

            $first = CarbonImmutable::parse($change['start_on'], $start->timezone);
            $until = $change['frequency'] === 'once' ? $change['start_on'] : ($change['end_on'] ?? $end);
            $field = $change['kind'] === 'savings' ? 'allocation_cents' : $change['kind'].'_cents';
            $amount = $change['direction'] === 'increase' ? $change['amount_cents'] : -$change['amount_cents'];
            for ($offset = 0; $offset < $duration; $offset++) {
                $date = $first->addMonthsNoOverflow($offset)->toDateString();
                if ($date > $until || $date > $end) {
                    break;
                }
                $events[substr($date, 0, 7)][] = ['index' => $index, 'date' => $date, $field => $amount];
            }
        }
        foreach ($events as &$rows) {
            usort($rows, fn ($a, $b) => $a['date'] <=> $b['date']);
        }

        return $events;
    }

    private function impact(array $events): array
    {
        $amounts = [];
        foreach ($events as $event) {
            unset($event['index'], $event['date'], $event['loan_id']);
            $amounts = $this->add($amounts, $event);
        }
        $income = $amounts['income_cents'] ?? 0;
        $expense = $amounts['expense_cents'] ?? 0;
        $investment = $amounts['investment_cents'] ?? 0;
        $allocation = $amounts['allocation_cents'] ?? 0;
        // La salida bancaria incluye el capital. El gasto computable depende de la modalidad.
        $cash = $this->cents($income - $expense - $investment + ($amounts['funding_cents'] ?? 0)
            - ($amounts['principal_cents'] ?? 0) - ($amounts['interest_cents'] ?? 0) - ($amounts['fee_cents'] ?? 0));
        $expense = $this->cents($expense + ($amounts['loan_expense_cents'] ?? 0));

        return [
            'income_cents' => $income,
            'expense_cents' => $expense,
            'savings_cents' => $this->cents($income - $expense),
            'investment_cents' => $investment,
            'allocation_cents' => $allocation,
            'cash_change_cents' => $cash,
            'available_change_cents' => $this->cents($cash - $allocation),
        ];
    }

    private function accumulate(array $period, array $flows, string $month): array
    {
        $period['from_month'] ??= $month;
        $period['to_month'] = $month;
        $period['months'] = ($period['months'] ?? 0) + 1;
        foreach ($flows as $series => $values) {
            $period[$series] = $this->add($period[$series] ?? [], $values);
        }

        return $period;
    }

    private function add(array $total, array $values): array
    {
        foreach ($values as $key => $value) {
            $total[$key] = $this->cents(($total[$key] ?? 0) + $value);
        }

        return $total;
    }

    private function balance(?int $opening, int $change): ?int
    {
        return $opening === null ? null : $this->cents($opening + $change);
    }

    private function cents(int|float $value): int
    {
        if (! is_int($value)) {
            throw ValidationException::withMessages(['changes' => 'El importe acumulado supera la capacidad del simulador. Revisa los importes o el plazo.']);
        }

        return $value;
    }
}
