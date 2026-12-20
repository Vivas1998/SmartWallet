<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use App\Enums\AdvanceOperationKind;
use App\Models\AdvanceParty;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class BuildAdvanceOverview
{
    /** @return Collection<int, array{party: AdvanceParty, count: int, advanced: int, collected: int, offset: int, assumed: int, pending: int, due: int}> */
    public function rows(Project $project, ?AdvanceParty $only = null): Collection
    {
        $today = CarbonImmutable::today($project->timezone)->toDateString();
        $parties = $project->advanceParties()->when($only, fn ($q) => $q->whereKey($only->id))
            ->orderBy('name')->get();
        if ($parties->isEmpty()) {
            return collect();
        }

        // Agrupar por separado para que cada pago cuente una sola vez, aunque tenga varios cobros.
        $base = DB::table('advances as a')->join('movements as m', 'm.id', '=', 'a.movement_id')
            ->where('a.project_id', $project->id)->where('m.project_id', $project->id)
            ->when($only, fn ($q) => $q->where('a.party_id', $only->id))
            ->whereNull('m.trashed_at')->where('m.occurred_on', '<=', $today);
        $payments = (clone $base)->groupBy('a.party_id')
            ->selectRaw('a.party_id, COUNT(*) AS quantity, SUM(a.amount_cents) AS total')
            ->get()->keyBy('party_id');

        $parts = $base->join('advance_allocations as part', 'part.advance_id', '=', 'a.id')
            ->join('advance_operations as op', 'op.id', '=', 'part.operation_id')
            ->whereNull('op.voided_at')->where('op.occurred_on', '<=', $today)
            ->groupBy('a.party_id', 'op.kind')
            ->selectRaw('a.party_id, op.kind, SUM(part.amount_cents) AS total')
            ->get()->groupBy('party_id');

        // El pago de una diferencia liquida una aportación. No vuelve a reducir un adelanto.
        $contributions = DB::table('advance_operations as op')
            ->leftJoin('advance_operations as parent', 'parent.id', '=', 'op.contribution_id')
            ->where('op.project_id', $project->id)->whereNull('op.voided_at')->whereNull('parent.voided_at')
            ->where('op.occurred_on', '<=', $today)->when($only, fn ($q) => $q->where('op.party_id', $only->id))
            ->whereIn('op.kind', [AdvanceOperationKind::Contribution, AdvanceOperationKind::DifferencePayment])
            ->groupBy('op.party_id', 'op.kind')
            ->selectRaw('op.party_id, op.kind, SUM(op.amount_cents) AS total')
            ->get()->groupBy('party_id');

        return $parties->map(function (AdvanceParty $party) use ($payments, $parts, $contributions) {
            $payment = $payments->get($party->id);
            $split = $parts->get($party->id, collect())->pluck('total', 'kind');
            $amounts = $contributions->get($party->id, collect())->pluck('total', 'kind');
            $advanced = (int) ($payment->total ?? 0);
            $collected = (int) $split->get(AdvanceOperationKind::Reimbursement->value)
                + (int) $split->get(AdvanceOperationKind::LinkedIncome->value)
                + (int) $split->get(AdvanceOperationKind::TransferReceived->value);
            $offset = (int) $split->get(AdvanceOperationKind::Contribution->value);
            $assumed = (int) $split->get(AdvanceOperationKind::AssumedExpense->value);

            return [
                'party' => $party, 'count' => (int) ($payment->quantity ?? 0),
                'advanced' => $advanced, 'collected' => $collected, 'offset' => $offset, 'assumed' => $assumed,
                'pending' => $advanced - $collected - $offset - $assumed,
                'due' => (int) $amounts->get(AdvanceOperationKind::Contribution->value) - $offset
                    - (int) $amounts->get(AdvanceOperationKind::DifferencePayment->value),
            ];
        })->sortByDesc('pending')->values();
    }

    /** @return array<string,int> */
    public function totals(Collection $rows): array
    {
        $totals = [];
        foreach (['count', 'advanced', 'collected', 'offset', 'assumed', 'pending', 'due'] as $field) {
            $totals[$field] = $rows->sum($field);
        }

        return $totals;
    }
}
