<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Actions\Advances\AdvanceBalances;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class BuildNetWorthHistory
{
    public function __construct(private AdvanceBalances $advances, private LoanCapitalHistory $capital) {}

    /** El detalle solo se conserva para el cierre solicitado. La serie contiene los totales por grupo. */
    public function handle(
        Project $project,
        User $viewer,
        NetWorthPeriod $period,
        bool $includeArchived = false,
        ?string $detailOn = null,
    ): array {
        return DB::transaction(function () use ($project, $viewer, $period, $includeArchived, $detailOn) {
            // Esta consulta autoriza la pertenencia actual antes de leer saldos o preferencias.
            $includeAdvances = $this->advances->includedInNetWorth($project, $viewer);
            $today = CarbonImmutable::today($project->timezone ?: 'Europe/Madrid');
            if ($period->from->timezoneName !== $today->timezoneName || $period->through->startOfDay()->gt($today)) {
                throw new InvalidArgumentException('El intervalo debe usar las fechas locales del proyecto hasta hoy.');
            }

            $accounts = $project->financialAccounts()->orderBy('position')->orderBy('name')->orderBy('id')
                ->get(['id', 'name', 'type', 'initial_balance_date', 'initial_balance_cents', 'archived_at']);
            $balances = $accounts->pluck('initial_balance_cents', 'id')->all();
            $entries = $this->accountChanges($project, $period);
            $credits = $this->capital->load($project, $period, $today);
            $remaining = $credits['opening'];
            $advances = $this->advanceChanges($project, $period);
            $pending = 0;
            $historyStart = collect([
                $accounts->filter(fn ($account) => $includeArchived || ! $account->archived_at)
                    ->min(fn ($account) => $account->initial_balance_date->toDateString()),
                $credits['loans']->min(fn ($loan) => $loan->started_on->toDateString()),
                $includeAdvances ? $advances->min('first_date') : null,
            ])->filter()->min();

            $timeline = collect();
            $detail = null;
            foreach ($period->cutoffs() as $cutoff) {
                $date = $cutoff->toDateString();
                $key = $period->key($date);
                foreach ($entries->get($key, []) as $entry) {
                    $balances[$entry->financial_account_id] += (int) $entry->change_cents;
                }
                foreach ($credits['reductions'][$key] ?? [] as $id => $change) {
                    $remaining[$id] -= $change;
                }
                $pending += (int) ($advances->get($key)->change_cents ?? 0);

                $breakdown = new NetWorthBreakdown($date, $includeArchived);
                foreach ($accounts as $account) {
                    $breakdown->account($account, $balances[$account->id]);
                }
                $incomplete = [];
                foreach ($credits['loans'] as $loan) {
                    if ($loan->getRawOriginal('started_on') > $date) {
                        continue;
                    }
                    $limit = $credits['limits'][$loan->id] ?? null;
                    if ($limit && $date < $limit['known_from']) {
                        $incomplete[] = ['loan_id' => $loan->id, 'name' => $loan->name, ...$limit];

                        continue;
                    }
                    $breakdown->loan($loan, $date === $today->toDateString() ? $loan->remaining_cents : $remaining[$loan->id]);
                }

                $snapshot = $breakdown->result($pending, $includeAdvances);
                $snapshot['date'] = $date;
                $snapshot['incompleteLoans'] = $incomplete;
                $snapshot['status'] = 'complete';
                if ($historyStart === null || $date < $historyStart) {
                    $snapshot['status'] = 'no_data';
                    $snapshot['positive_cents'] = null;
                } elseif ($incomplete) {
                    $snapshot['status'] = 'incomplete';
                    $snapshot['totals']['loans'] = null;
                }
                if ($snapshot['status'] !== 'complete') {
                    // Nunca dibujar un cero ni un patrimonio artificialmente alto en los huecos.
                    $snapshot['negative_cents'] = $snapshot['net_cents'] = $snapshot['without_advances_cents'] = null;
                }
                if ($date === $detailOn) {
                    $detail = $snapshot;
                }
                unset($snapshot['groups'], $snapshot['positiveGroups'], $snapshot['negativeGroups']);
                $timeline->put($date, $snapshot);
            }

            return compact('timeline', 'detail', 'historyStart', 'includeArchived', 'includeAdvances');
        });
    }

    /** Cada apunte entra en un único cierre, incluidos los anteriores al primer día elegido. */
    private function accountChanges(Project $project, NetWorthPeriod $period): Collection
    {
        return DB::table('account_entries as e')
            ->join('movements as m', 'm.id', '=', 'e.movement_id')
            ->join('financial_accounts as a', 'a.id', '=', 'e.financial_account_id')
            ->where('e.project_id', $project->id)->where('m.project_id', $project->id)->where('a.project_id', $project->id)
            ->whereNull('m.trashed_at')->whereColumn('e.occurred_on', '>=', 'a.initial_balance_date')
            ->where('e.occurred_on', '<=', $period->through->toDateString())
            ->selectRaw('e.financial_account_id, GREATEST(LEFT(e.occurred_on, ?), ?) AS bucket, SUM(e.signed_amount_cents) AS change_cents',
                [$period->keyLength(), $period->key($period->from->toDateString())])
            ->groupBy('e.financial_account_id', 'bucket')->get()->groupBy('bucket');
    }

    /** El cobro o la compensación reduce el pendiente en su fecha efectiva, nunca en el mes presupuestario. */
    private function advanceChanges(Project $project, NetWorthPeriod $period): Collection
    {
        $base = DB::table('advances as a')->join('movements as m', 'm.id', '=', 'a.movement_id')
            ->where('a.project_id', $project->id)->where('m.project_id', $project->id)
            ->whereNull('m.trashed_at')->where('m.occurred_on', '<=', $period->through->toDateString());
        $created = (clone $base)->selectRaw('m.occurred_on AS effective_on, CAST(a.amount_cents AS SIGNED) AS amount');
        $allocated = $base->join('advance_allocations as part', 'part.advance_id', '=', 'a.id')
            ->join('advance_operations as op', 'op.id', '=', 'part.operation_id')
            ->where('op.project_id', $project->id)->whereNull('op.voided_at')
            ->where('op.occurred_on', '<=', $period->through->toDateString())
            ->selectRaw('GREATEST(m.occurred_on, op.occurred_on) AS effective_on, -CAST(part.amount_cents AS SIGNED) AS amount');

        return DB::query()->fromSub($created->unionAll($allocated), 'changes')
            ->selectRaw('GREATEST(LEFT(effective_on, ?), ?) AS bucket, MIN(effective_on) AS first_date, SUM(amount) AS change_cents',
                [$period->keyLength(), $period->key($period->from->toDateString())])
            ->groupBy('bucket')->get()->keyBy('bucket');
    }
}
