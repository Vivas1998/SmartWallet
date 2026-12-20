<?php

declare(strict_types=1);

namespace App\Actions\Budgets;

use App\Actions\Audit\RecordProjectAudit;
use App\Enums\FundEntryKind;
use App\Models\BudgetFund;
use App\Models\BudgetFundCycle;
use App\Models\BudgetFundEntry;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class BudgetFundLedger
{
    public function __construct(
        private AdvancedBudgetBalances $balances,
        private FundAccounting $accounting,
        private BuildMonthlyClosure $closure,
        private RecordProjectAudit $audit,
    ) {}

    /** Esta operación solo registra reservas presupuestarias. La cuenta cambia al registrar el pago real. */
    public function post(
        Project $project,
        User $actor,
        int $cycleId,
        FundEntryKind $kind,
        CarbonImmutable $month,
        int $amountCents,
        string $requestId,
    ): BudgetFundEntry {
        if (in_array($kind, [FundEntryKind::CarryOut, FundEntryKind::CarryIn], true)) {
            throw ValidationException::withMessages(['kind' => 'Los traspasos requieren dos ciclos consecutivos.']);
        }
        if ($amountCents <= 0 || ! Str::isUuid($requestId)) {
            throw ValidationException::withMessages(['amount' => 'Indica un importe positivo y una referencia válida.']);
        }

        $month = $month->startOfMonth();

        return DB::transaction(function () use ($project, $actor, $cycleId, $kind, $month, $amountCents, $requestId) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            $project->memberships()->where('user_id', $actor->id)->sharedLock()->first();
            Gate::forUser($actor)->authorize('manageBudgetFunds', $project);
            $fund = $project->budgetFunds()->whereHas('cycles', fn ($query) => $query->whereKey($cycleId))
                ->lockForUpdate()->firstOrFail();
            $cycle = $fund->cycles()->lockForUpdate()->findOrFail($cycleId);

            $previous = BudgetFundEntry::query()->where('project_id', $project->id)->where('request_id', $requestId)->first();
            if ($previous) {
                if ($previous->cycle_id !== $cycleId || $previous->kind !== $kind || $previous->amount_cents !== $amountCents
                    || ! $previous->budget_month->isSameMonth($month) || $previous->created_by_user_id !== $actor->id) {
                    throw ValidationException::withMessages(['request_id' => 'La referencia ya corresponde a otra reserva.']);
                }

                return $previous;
            }

            $current = CarbonImmutable::today($project->timezone)->startOfMonth();
            if ($fund->archived_at || ($cycle->closed_at && $kind !== FundEntryKind::Release)
                || $month->toDateString() < $cycle->start_month->toDateString()
                || $month->toDateString() > $current->toDateString()) {
                throw ValidationException::withMessages(['month' => 'Revisa el mes y el estado del fondo y de su ciclo.']);
            }

            $balance = $this->balances->cycle($cycle);
            if ($kind === FundEntryKind::Scheduled) {
                $due = $this->accounting->monthlyAmount($cycle, $month, $balance['pending_cents']);
                if ($amountCents !== $due || $cycle->entries()->where('scheduled_month', $month->toDateString())->exists()) {
                    throw ValidationException::withMessages(['month' => 'La cuota ha cambiado o ya está registrada.']);
                }
            }

            if ($kind === FundEntryKind::Release) {
                if ($amountCents > $this->balances->releasable($cycle, $month)) {
                    throw ValidationException::withMessages(['amount' => 'Solo puedes liberar el saldo que sigue disponible.']);
                }
            } elseif ($amountCents > $balance['pending_cents']) {
                throw ValidationException::withMessages(['amount' => 'La reserva superaría el objetivo del fondo.']);
            }

            if ($kind === FundEntryKind::Leftover) {
                $remaining = $this->closure->handle($project, $month)['available_to_allocate_cents'];
                if ($month->isSameMonth($current) || $amountCents > $remaining) {
                    throw ValidationException::withMessages(['amount' => 'Revisa el mes de cierre y su sobrante sin asignar.']);
                }
            }

            return $this->record($project, $fund, $cycle, $actor, $kind, $month, $amountCents, $requestId);
        }, 3);
    }

    /** Un traspaso entre ciclos del mismo fondo mantiene el presupuesto y los saldos bancarios. */
    public function carry(Project $project, User $actor, int $fundId, int $sourceId, int $targetId, int $amount, string $requestId): void
    {
        if ($amount <= 0 || ! Str::isUuid($requestId)) {
            throw ValidationException::withMessages(['amount' => 'Indica un importe positivo y una referencia válida.']);
        }

        DB::transaction(function () use ($project, $actor, $fundId, $sourceId, $targetId, $amount, $requestId) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            $project->memberships()->where('user_id', $actor->id)->sharedLock()->first();
            Gate::forUser($actor)->authorize('manageBudgetFunds', $project);
            $fund = $project->budgetFunds()->lockForUpdate()->findOrFail($fundId);
            $source = $fund->cycles()->lockForUpdate()->findOrFail($sourceId);
            $target = $fund->cycles()->where('start_month', '>', $source->start_month)->oldest('start_month')->lockForUpdate()->first();
            if (! $target || $target->id !== $targetId || ! $source->closed_at || $fund->archived_at
                || ! $target->hasStartedOn(CarbonImmutable::today($project->timezone))) {
                throw ValidationException::withMessages(['cycle_id' => 'Revisa el estado del fondo y el ciclo siguiente.']);
            }

            $previous = BudgetFundEntry::where('project_id', $project->id)->where('request_id', $requestId)->first();
            if ($previous) {
                if ($previous->cycle_id === $sourceId && $previous->kind === FundEntryKind::CarryOut
                    && $previous->amount_cents === $amount && $previous->created_by_user_id === $actor->id) {
                    return;
                }
                throw ValidationException::withMessages(['request_id' => 'La referencia ya corresponde a otra reserva.']);
            }

            if ($amount > $this->carryLimit($source, $target)) {
                throw ValidationException::withMessages(['amount' => 'Revisa el saldo del ciclo anterior y el importe pendiente del siguiente.']);
            }
            $this->record($project, $fund, $source, $actor, FundEntryKind::CarryOut, $target->start_month, $amount, $requestId, $requestId);
            $this->record($project, $fund, $target, $actor, FundEntryKind::CarryIn, $target->start_month, $amount, (string) Str::uuid(), $requestId);
        }, 3);
    }

    public function carryLimit(BudgetFundCycle $source, BudgetFundCycle $target): int
    {
        return min($this->balances->releasable($source, $target->start_month), $this->balances->cycle($target)['pending_cents']);
    }

    /** El planificador ya ha bloqueado proyecto, fondo y ciclo en la misma transacción. */
    public function reserveThrough(Project $project, BudgetFund $fund, BudgetFundCycle $cycle, CarbonImmutable $through): array
    {
        $month = $cycle->nextMonth();
        $last = $cycle->due_on->startOfMonth()->min($through);
        if ($fund->archived_at || $cycle->closed_at || $project->isArchived() || $month->gt($last)) {
            return [];
        }

        $existing = $cycle->entries()->whereBetween('scheduled_month', [$month->toDateString(), $last->toDateString()])
            ->pluck('scheduled_month')->flip();
        $pending = $this->balances->cycle($cycle)['pending_cents'];
        $details = [];
        for (; $month->lte($last) && $pending > 0; $month = $month->addMonth()) {
            if ($existing->has($month->toDateString())) {
                continue;
            }

            $amount = $this->accounting->monthlyAmount($cycle, $month, $pending);
            $this->record($project, $fund, $cycle, null, FundEntryKind::Scheduled, $month, $amount, (string) Str::uuid());
            $pending -= $amount;
            $details[] = ['kind' => 'reservation', 'date' => $month->toDateString(), 'amount_cents' => $amount];
        }
        // Un mes con el objetivo ya cubierto también queda revisado. Una liberación posterior no lo reabre.
        $cycle->update(['processed_through_month' => $last->toDateString()]);

        return $details;
    }

    private function record(
        Project $project,
        BudgetFund $fund,
        BudgetFundCycle $cycle,
        ?User $actor,
        FundEntryKind $kind,
        CarbonImmutable $month,
        int $amountCents,
        string $requestId,
        ?string $transferId = null,
    ): BudgetFundEntry {
        $entry = $cycle->entries()->create([
            'project_id' => $project->id, 'kind' => $kind, 'amount_cents' => $amountCents,
            'budget_month' => $month->toDateString(), 'created_by_user_id' => $actor?->id, 'request_id' => $requestId,
        ]);
        if (! $fund->first_used_at) {
            $fund->first_used_at = now();
            $fund->save();
        }
        $this->audit->handle($project, $actor, 'budget_fund_entry', $entry->id, $actor ? 'created' : 'generated', null, [
            'fund_id' => $fund->id, 'cycle_id' => $cycle->id, 'kind' => $kind->value,
            ...($transferId ? ['transfer_id' => $transferId] : []),
            'amount_cents' => $amountCents, 'budget_month' => $month->toDateString(),
        ]);

        return $entry;
    }
}
