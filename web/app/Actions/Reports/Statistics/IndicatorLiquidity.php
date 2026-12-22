<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use App\Actions\Budgets\FundActivity;
use App\Models\BudgetFundCycle;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class IndicatorLiquidity
{
    public function __construct(private FundActivity $funds) {}

    /** @param Collection<string,StatisticsMonth> $periods Meses ordenados, del más antiguo al más reciente. */
    public function balances(Project $project, array $accountIds, Collection $periods): Collection
    {
        $end = $periods->last()->end;
        $accounts = $project->financialAccounts()->whereKey($accountIds)
            ->whereDate('initial_balance_date', '<=', $end->toDateString())->orderBy('position')->get();
        $entries = DB::table('account_entries as e')
            ->join('movements as m', 'm.id', '=', 'e.movement_id')
            ->where('e.project_id', $project->id)->where('m.project_id', $project->id)->whereNull('m.trashed_at')
            ->whereIn('e.financial_account_id', $accounts->modelKeys())
            ->where('e.occurred_on', '<=', $end->toDateString())
            ->selectRaw("e.financial_account_id, GREATEST(DATE_FORMAT(e.occurred_on, '%Y-%m'), ?) AS period,
                SUM(e.signed_amount_cents) AS amount", [$periods->keys()->first()])
            ->groupBy('e.financial_account_id', 'period')->get()->groupBy('period');
        $cycles = BudgetFundCycle::query()->where('project_id', $project->id)->with('fund:id,name')
            ->where('start_month', '<=', $end->toDateString())->get();
        $available = $this->funds->balances($project->id, $cycles, through: $end);

        $balances = $accounts->pluck('initial_balance_cents', 'id')->all();
        $reserved = [];
        $result = collect();
        foreach ($periods as $key => $period) {
            foreach ($entries->get($key, []) as $entry) {
                $balances[$entry->financial_account_id] += (int) $entry->amount;
            }
            $liquid = [];
            foreach ($accounts as $account) {
                if ($account->initial_balance_date->toDateString() <= $period->end->toDateString()) {
                    $liquid[$account->id] = ['name' => $account->name, 'amount' => $balances[$account->id]];
                }
            }

            // Cada ciclo ya incorpora apertura, traspasos, liberaciones, pagos cubiertos y reposiciones.
            foreach ($cycles as $cycle) {
                if ($cycle->hasStartedOn($period->end)) {
                    $amount = $available[$cycle->id][$key] ?? null;
                    if ($amount === null && ! isset($reserved[$cycle->id])) {
                        $amount = collect($available[$cycle->id])->filter(fn ($v, $month) => $month <= $key)->last();
                    }
                    if ($amount !== null) {
                        $reserved[$cycle->id] = ['fund' => $cycle->fund_id, 'name' => $cycle->fund->name, 'amount' => $amount];
                    }
                }
            }
            $result->put($key, [
                'accounts' => $liquid,
                'funds' => array_filter($reserved, fn ($row) => $row['amount'] !== 0),
                'liquid_cents' => $liquid ? array_sum(array_column($liquid, 'amount')) : null,
                'reserved_cents' => array_sum(array_column($reserved, 'amount')),
            ]);
        }

        return $result;
    }
}
