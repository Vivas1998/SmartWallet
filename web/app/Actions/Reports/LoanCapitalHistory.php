<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Capital vivo de todos los créditos, incluidos los que hoy están liquidados. */
final class LoanCapitalHistory
{
    /** @return array{loans: Collection, opening: array, reductions: array, limits: array} */
    public function load(Project $project, NetWorthPeriod $period, CarbonImmutable $today): array
    {
        $loans = $project->loans()->where('started_on', '<=', $period->through->toDateString())
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'started_on', 'original_cents', 'opening_cents', 'remaining_cents', 'created_at']);
        $opening = $reductions = $limits = [];
        if ($loans->isEmpty()) {
            return compact('loans', 'opening', 'reductions', 'limits');
        }

        // Para verificar el saldo actual cuentan también los pagos posteriores al periodo pedido.
        // Las cuotas se sitúan en la fecha efectiva del movimiento, no en la del vencimiento.
        $payments = $project->movements()->whereIn('loan_id', $loans->modelKeys())
            ->whereNull('trashed_at')->where('occurred_on', '<=', $today->toDateString())
            ->whereIn('loan_kind', ['instalment', 'extra', 'history'])
            ->selectRaw("loan_id, occurred_on, SUM(IF(loan_kind = 'history', principal_cents, 0)) AS linked,
                SUM(IF(loan_kind = 'history', 0, principal_cents)) AS paid")
            ->groupBy('loan_id', 'occurred_on')->toBase()->get()->groupBy('loan_id');

        foreach ($loans as $loan) {
            $id = $loan->id;
            $registered = $loan->created_at?->setTimezone($today->timezone)->toDateString() ?? $today->toDateString();
            $linked = $paid = 0;
            foreach ($payments->get($id, []) as $payment) {
                // Solo los recibos históricos anteriores al alta explican el capital ya devuelto.
                $prior = $payment->occurred_on <= $registered ? (int) $payment->linked : 0;
                $linked += $prior;
                $paid += (int) $payment->paid;
                if ($payment->occurred_on <= $period->through->toDateString()) {
                    $key = $period->key($payment->occurred_on);
                    $reductions[$key][$id] = ($reductions[$key][$id] ?? 0) + $prior + (int) $payment->paid;
                }
            }

            // Se suma de vuelta el capital ya incluido en la apertura antes de fechar esos recibos.
            $opening[$id] = (int) $loan->opening_cents + $linked;
            if ($opening[$id] !== (int) $loan->original_cents) {
                $limits[$id] = ['known_from' => $registered, 'reason' => 'missing_history'];
            }
            if ((int) $loan->opening_cents - $paid !== (int) $loan->remaining_cents) {
                $limits[$id] = ['known_from' => $today->toDateString(), 'reason' => 'balance_mismatch'];
            }
        }

        return compact('loans', 'opening', 'reductions', 'limits');
    }
}
