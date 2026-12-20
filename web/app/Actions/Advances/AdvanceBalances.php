<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use App\Enums\AdvanceOperationKind;
use App\Models\AdvanceOperation;
use App\Models\AdvanceParty;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AdvanceBalances
{
    public function __construct(private AdvanceAccounting $accounting) {}

    /** @return array<int,int> Pendientes por adelanto, primero el pago más antiguo. */
    public function available(AdvanceParty $party, CarbonImmutable $date): array
    {
        // Una operación retroactiva debe respetar también lo compensado después de su fecha.
        return $this->balances($party->project_id, $date, null)
            ->where('advances.party_id', $party->id)
            ->orderBy('movements.occurred_on')->orderBy('advances.id')
            ->get()->pluck('remaining', 'id')->map(fn ($amount) => (int) $amount)->all();
    }

    public function outstanding(Project $project, CarbonImmutable $date): int
    {
        // Para un cierre histórico, en cambio, solo cuentan los cobros hasta ese día.
        return (int) DB::query()->fromSub($this->balances($project->id, $date, $date), 'balances')->sum('remaining');
    }

    /** @return Collection<int,object> Pendientes para previsualizar el reparto en el orden del libro. */
    public function pendingItems(AdvanceParty $party, CarbonImmutable $date, ?int $only = null): Collection
    {
        return $this->balances($party->project_id, $date, null)
            ->where('advances.party_id', $party->id)
            ->when($only, fn ($q) => $q->where('advances.id', $only))
            ->addSelect(['movements.concept', 'movements.occurred_on'])
            ->orderBy('movements.occurred_on')->orderBy('advances.id')->get()
            ->each(function ($item) {
                $item->remaining = (int) $item->remaining;
            });
    }

    /** Pendientes de todas las fichas activas, en el mismo orden que el reparto automático. */
    public function transferItems(Project $project, CarbonImmutable $date): Collection
    {
        return $this->balances($project->id, $date, null)
            ->join('advance_parties as party', 'party.id', '=', 'advances.party_id')
            ->where('party.project_id', $project->id)->whereNull('party.archived_at')
            ->addSelect(['movements.concept', 'movements.occurred_on', 'advances.party_id', 'party.name as party_name'])
            ->orderBy('movements.occurred_on')->orderBy('advances.id')->get()
            ->each(function ($item) {
                $item->remaining = (int) $item->remaining;
            })->keyBy('id');
    }

    private function balances(int $projectId, CarbonImmutable $date, ?CarbonImmutable $cutoff): Builder
    {
        $totals = DB::table('advance_allocations as parts')
            ->join('advance_operations as op', 'op.id', '=', 'parts.operation_id')
            ->where('op.project_id', $projectId)
            ->whereNull('op.voided_at')
            ->when($cutoff, fn ($query) => $query->where('op.occurred_on', '<=', $cutoff->toDateString()))
            ->groupBy('parts.advance_id')
            ->selectRaw('parts.advance_id, SUM(parts.amount_cents) as applied');

        return DB::table('advances')
            ->join('movements', 'movements.id', '=', 'advances.movement_id')
            ->leftJoinSub($totals, 'totals', 'totals.advance_id', '=', 'advances.id')
            ->where('advances.project_id', $projectId)
            ->where('movements.project_id', $projectId)
            ->whereNull('movements.trashed_at')
            ->where('movements.occurred_on', '<=', $date->toDateString())
            ->whereRaw('advances.amount_cents > COALESCE(totals.applied, 0)')
            ->selectRaw('advances.id, advances.amount_cents - COALESCE(totals.applied, 0) as remaining');
    }

    public function amountDue(AdvanceOperation $contribution): int
    {
        if ($contribution->kind !== AdvanceOperationKind::Contribution || $contribution->voided_at !== null) {
            throw ValidationException::withMessages(['contribution' => 'Selecciona una aportación vigente.']);
        }

        return $this->accounting->difference(
            $contribution->amount_cents,
            (int) $contribution->allocations()->sum('amount_cents'),
            (int) $contribution->payments()->whereNull('voided_at')->sum('amount_cents'),
        );
    }

    /** Solo las imputaciones sin un gasto bancario computable. La parte propia ya figura en movimientos. */
    public function additionalBudgetExpense(Project $project, CarbonInterface $month): int
    {
        return (int) $this->charges([$project->id], $month, $month)->sum('op.amount_cents');
    }

    /** Una cuota se imputa completa, independientemente de cuántos adelantos o pagos la cubran. */
    public function charges(array $projectIds, CarbonInterface $start, CarbonInterface $end, array $filters = []): Builder
    {
        return DB::table('advance_operations as op')->whereIn('op.project_id', $projectIds)
            ->whereNull('op.voided_at')
            ->whereBetween('op.budget_month', [$start->format('Y-m-01'), $end->format('Y-m-01')])
            ->whereIn('op.kind', [AdvanceOperationKind::AssumedExpense, AdvanceOperationKind::Contribution, AdvanceOperationKind::TransferSent])
            ->when($filters['category'] ?? null, fn ($q, $id) => $q->where('op.category_id', $id))
            ->when($filters['member'] ?? null, fn ($q, $id) => $q->where('op.created_by_user_id', $id))
            ->when($filters['account'] ?? null, fn ($q, $id) => $q->where('op.kind', AdvanceOperationKind::TransferSent)
                ->whereIn('op.movement_id', DB::table('movements')->select('id')->where('financial_account_id', $id)))
            ->when(($filters['tag'] ?? null) || ($filters['fund'] ?? null) || ($filters['event'] ?? null), fn ($q) => $q->whereRaw('1 = 0'));
    }

    public function netWorthAdjustment(Project $project, User $user, CarbonImmutable $date): int
    {
        return $this->includedInNetWorth($project, $user) ? $this->outstanding($project, $date) : 0;
    }

    public function includedInNetWorth(Project $project, User $user): bool
    {
        Gate::forUser($user)->authorize('view', $project);

        return (bool) $project->advancePreferences()->where('user_id', $user->id)->value('include_in_net_worth');
    }

    public function setNetWorthPreference(Project $project, User $user, bool $include): void
    {
        DB::transaction(function () use ($project, $user, $include) {
            $current = Project::query()->lockForUpdate()->findOrFail($project->id);
            Gate::forUser($user)->authorize('view', $current);
            if ($current->isArchived()) {
                throw ValidationException::withMessages(['project' => 'El proyecto está archivado.']);
            }

            $current->advancePreferences()->updateOrCreate(['user_id' => $user->id], ['include_in_net_worth' => $include]);
        }, 3);
    }
}
