<?php

declare(strict_types=1);

namespace App\Actions\Planning;

use App\Models\Loan;
use App\Models\Project;
use App\Services\Loans\Amortization;
use Carbon\CarbonImmutable;

/** Efectos frente a mantener las cuotas actuales. No se crean préstamos ni movimientos. */
final readonly class ScenarioLoans
{
    public function __construct(private Amortization $math) {}

    public function calculate(Project $project, array $changes, CarbonImmutable $end): array
    {
        $events = $warnings = $loans = $repayments = [];
        foreach ($changes as $index => $change) {
            if ($change['kind'] === 'loan') {
                $loans[] = $this->financing($change, $index, $end, $events);
            } elseif ($change['kind'] === 'repayment') {
                $repayments[$change['loan_id']][$index] = $change;
            }
        }

        $existing = $repayments ? $project->loans()->whereKey(array_keys($repayments))
            ->withMax(['payments as last_payment' => fn ($query) => $query->where('project_id', $project->id)
                ->whereIn('loan_kind', ['instalment', 'extra'])], 'occurred_on')
            ->get()->keyBy('id') : [];
        $valid = true;
        foreach ($repayments as $id => $payments) {
            $loan = $existing[$id] ?? null;
            if (! $loan || ! $loan->remaining_cents || ! $loan->next_on || ! $loan->months) {
                $warnings[] = ['code' => 'loan_unavailable', 'loan_id' => $id];
                $valid = false;

                continue;
            }

            // El capital actual no permite reconstruir una amortización anterior a pagos ya registrados.
            $first = min(array_column($payments, 'start_on'));
            if ($first < $loan->started_on->toDateString() || $first < $loan->last_payment) {
                $warnings[] = ['code' => 'repayment_in_past', 'loan_id' => $id, 'date' => $first];
                $valid = false;

                continue;
            }

            $loans[] = $this->repayments($loan, $payments, $end, $events, $warnings);
        }

        return compact('valid', 'events', 'loans', 'warnings');
    }

    private function financing(array $change, int $index, CarbonImmutable $end, array &$events): array
    {
        $start = CarbonImmutable::parse($change['start_on'], $end->timezone);
        $balance = $change['amount_cents'];
        $rate = $change['rate_milli'];
        $months = $change['term_months'];
        $payment = $this->math->instalment($balance, $rate, $months);
        $date = $this->math->advance($start, $start->day);
        $events[] = ['date' => $change['start_on'], 'index' => $index, 'funding_cents' => $balance];
        $interest = 0;
        while ($balance > 0 && $date <= $end) {
            $row = $this->math->split($balance, $rate, $payment, $months);
            $balance -= $row['capital'];
            $interest += $row['interest'];
            $events[] = [
                'date' => $date->toDateString(), 'index' => $index, 'principal_cents' => $row['capital'],
                'interest_cents' => $row['interest'], 'loan_expense_cents' => $row['interest'],
            ];
            $date = $this->math->advance($date, $start->day);
            $months--;
        }

        return [
            'kind' => 'loan', 'index' => $index, 'name' => $change['name'], 'instalment_cents' => $payment,
            'interest_cents' => $interest, 'remaining_cents' => $balance,
        ];
    }

    /** Cada crédito se simula una vez, aunque tenga varias amortizaciones. A igualdad de fecha se paga primero la cuota. */
    private function repayments(Loan $loan, array $payments, CarbonImmutable $end, array &$events, array &$warnings): array
    {
        $calendar = [];
        foreach ($this->math->plan($loan)['rows'] as $offset => $row) {
            $date = $row['date']->toDateString();
            if ($date > $end->toDateString()) {
                break;
            }
            $calendar[$date]['regular'] = $row + ['months' => $loan->months - $offset];
        }
        foreach ($payments as $index => $change) {
            $calendar[$change['start_on']]['extras'][$index] = $change['amount_cents'];
        }
        ksort($calendar);

        $balance = $original = $loan->remaining_cents;
        $advanced = $fees = $saved = 0;
        foreach ($calendar as $date => $day) {
            if (isset($day['regular'])) {
                $base = $day['regular'];
                $actual = $balance > 0
                    ? $this->math->split($balance, $loan->rate_milli, $loan->instalment_cents, $base['months'])
                    : ['capital' => 0, 'interest' => 0];
                $balance -= $actual['capital'];
                $original -= $base['capital'];
                $principal = $actual['capital'] - $base['capital'];
                $interest = $actual['interest'] - $base['interest'];
                $saved -= $interest;
                if ($principal || $interest) {
                    // La cuota ordinaria ya está contemplada en la referencia mensual.
                    $events[] = [
                        'date' => $date, 'loan_id' => $loan->id, 'principal_cents' => $principal,
                        'interest_cents' => $interest, 'loan_expense_cents' => $loan->budgetAmount($principal, $interest),
                    ];
                }
            }

            foreach ($day['extras'] ?? [] as $index => $requested) {
                $amount = min($balance, $requested);
                if ($amount < $requested) {
                    $warnings[] = [
                        'code' => 'repayment_limited', 'index' => $index, 'date' => $date,
                        'requested_cents' => $requested, 'applied_cents' => $amount,
                    ];
                }
                if (! $amount) {
                    continue;
                }

                $fee = $loan->fee($amount);
                $balance -= $amount;
                $advanced += $amount;
                $fees += $fee;
                $events[] = [
                    'date' => $date, 'index' => $index, 'loan_id' => $loan->id,
                    'principal_cents' => $amount, 'fee_cents' => $fee, 'loan_expense_cents' => $fee,
                ];
            }
        }

        return [
            'kind' => 'repayment', 'loan_id' => $loan->id, 'name' => $loan->name,
            'advanced_cents' => $advanced, 'fees_cents' => $fees, 'interest_saved_cents' => $saved,
            'net_saved_cents' => $saved - $fees, 'reference_remaining_cents' => $original, 'remaining_cents' => $balance,
        ];
    }
}
