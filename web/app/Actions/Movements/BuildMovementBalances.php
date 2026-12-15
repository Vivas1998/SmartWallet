<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Models\Movement;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class BuildMovementBalances
{
    /**
     * @param  Collection<int, Movement>  $movements  Página con las dos cuentas precargadas.
     * @return array<int, array<int, int>> Saldo en céntimos por movimiento y cuenta.
     */
    public function handle(Project $project, Collection $movements): array
    {
        if ($movements->isEmpty()) {
            return [];
        }

        $accounts = $movements->pluck('account')->concat($movements->pluck('destinationAccount'))
            ->filter()->keyBy('id');
        $start = $movements->min('occurred_on')->toDateString();
        $end = $movements->max('occurred_on')->toDateString();
        $entries = DB::table('account_entries')
            ->where('project_id', $project->id)
            ->whereIn('financial_account_id', $accounts->keys());

        // Agrupar el histórico anterior evita ordenar años de apuntes en cada página.
        $previous = (clone $entries)->where('occurred_on', '<', $start)
            ->groupBy('financial_account_id')
            ->selectRaw('financial_account_id, SUM(signed_amount_cents) AS prior_cents');

        // El id del movimiento mantiene el orden del listado incluso al reconstruir sus apuntes.
        $running = $entries->whereBetween('occurred_on', [$start, $end])
            ->select('movement_id', 'financial_account_id')
            ->selectRaw('SUM(signed_amount_cents) OVER (
                PARTITION BY financial_account_id ORDER BY occurred_on, movement_id
                ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
            ) AS running_cents');

        // Filtrar después de sumar incluye los movimientos ocultos por los filtros y la paginación.
        $rows = DB::query()->fromSub($running, 'r')
            ->leftJoinSub($previous, 'p', 'p.financial_account_id', '=', 'r.financial_account_id')
            ->whereIn('r.movement_id', $movements->pluck('id'))
            ->get(['r.movement_id', 'r.financial_account_id', 'r.running_cents', 'p.prior_cents']);

        $balances = [];
        foreach ($rows as $row) {
            $balances[$row->movement_id][$row->financial_account_id] =
                (int) $accounts[$row->financial_account_id]->initial_balance_cents
                + (int) $row->prior_cents + (int) $row->running_cents;
        }

        return $balances;
    }
}
