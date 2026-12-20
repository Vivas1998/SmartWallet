<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use App\Actions\Audit\RecordProjectAudit;
use App\Actions\Movements\RebuildMovementEntries;
use App\Enums\AdvanceOperationKind as Kind;
use App\Enums\MovementType;
use App\Models\AdvanceOperation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CancelAdvanceOperation
{
    public function __construct(
        private BuildAdvanceOverview $overview,
        private AdvanceBalances $balances,
        private RebuildMovementEntries $entries,
        private RecordProjectAudit $audit,
    ) {}

    public function preview(Project $project, User $actor, int $id): array
    {
        return DB::transaction(fn () => $this->effects($project, $actor, $id));
    }

    public function handle(Project $project, User $actor, int $id, string $snapshot): AdvanceOperation
    {
        return DB::transaction(function () use ($project, $actor, $id, $snapshot) {
            // Mismo orden de bloqueo que al registrar una operación o editar el gasto.
            $current = Project::query()->lockForUpdate()->findOrFail($project->id);
            $state = $this->effects($current, $actor, $id, true);
            if (! hash_equals($state['snapshot'], $snapshot)) {
                throw ValidationException::withMessages(['operation' => 'Los importes o los vínculos han cambiado. Revisa de nuevo el resultado antes de confirmar.']);
            }

            $op = $state['operation'];
            $op->update(['voided_at' => now(), 'voided_by_user_id' => $actor->id]);
            if ($op->movement) {
                $this->reverseMovement($current, $actor, $op, $state['otherLinks']);
            }
            $this->audit->handle($current, $actor, 'advance_operation', $op->id, 'cancelled', [
                'party_id' => $op->party_id, 'kind' => $op->kind->value, 'amount_cents' => $op->amount_cents,
                'occurred_on' => $op->occurred_on->toDateString(), 'movement_id' => $op->movement_id,
                'contribution_id' => $op->contribution_id, 'budget_month' => $op->budget_month?->toDateString(),
                'category_id' => $op->category_id, 'subcategory_id' => $op->subcategory_id,
                'allocations' => $op->allocations->pluck('amount_cents', 'advance_id')->all(),
            ], [
                'account_delta_cents' => $state['bank'], 'budget_released_cents' => $state['released'],
                'reopened_cents' => $state['reopened'], 'income_delta_cents' => $state['income'],
                'due_delta_cents' => $state['dueChange'], 'preserved_payment_ids' => $op->payments->modelKeys(),
                'voided_at' => $op->voided_at->toIso8601String(),
            ]);

            return $op;
        }, 3);
    }

    private function effects(Project $project, User $actor, int $id, bool $lock = false): array
    {
        Gate::forUser($actor)->authorize('recordMovements', $project);
        $operation = $project->advanceOperations()->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        if ($operation->kind->isTransfer()) {
            throw ValidationException::withMessages(['operation' => 'Desvincula el reembolso desde Transferencias entre proyectos para actualizar ambos proyectos juntos.']);
        }
        if ($operation->voided_at) {
            throw ValidationException::withMessages(['operation' => 'Esta operación ya se anuló.']);
        }
        $operation->load([
            'party', 'category', 'subcategory', 'contribution',
            'payments' => fn ($q) => $q->whereNull('voided_at')->orderBy('id'),
            'allocations' => fn ($q) => $q->orderBy('id')->with([
                'advance' => fn ($a) => $a->with('movement')->withSum('activeAllocations as applied_cents', 'amount_cents'),
            ]),
        ]);
        if ($operation->party->archived_at) {
            throw ValidationException::withMessages(['operation' => 'Reactiva la ficha antes de anular operaciones.']);
        }

        $summary = $this->overview->rows($project, $operation->party)->sole();
        $reopened = (int) $operation->allocations->sum('amount_cents');
        $released = $operation->budgetAmountCents();
        $preserved = (int) $operation->payments->sum('amount_cents');
        $dueChange = match ($operation->kind) {
            Kind::Contribution => -$this->balances->amountDue($operation),
            Kind::DifferencePayment => $operation->contribution->voided_at ? 0 : $operation->amount_cents,
            default => 0,
        };
        $income = $operation->kind === Kind::LinkedIncome ? $operation->amount_cents : 0;
        $bank = $otherLinks = 0;
        $movement = null;
        if (in_array($operation->kind, [Kind::Reimbursement, Kind::LinkedIncome, Kind::DifferencePayment], true)) {
            $type = $operation->kind === Kind::DifferencePayment ? MovementType::Expense : MovementType::Income;
            $movement = $project->movements()->where('type', $type)->whereNull('trashed_at')
                ->whereNull('loan_id')->whereNull('transfer_pair')->with('account')
                ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($operation->movement_id);
            $otherLinks = (int) $movement->advanceOperations()->whereKeyNot($operation->id)->whereNull('voided_at')->sum('amount_cents');
            if ($movement->budget_amount_cents !== $movement->amount_cents - $operation->amount_cents - $otherLinks
                || ($operation->kind !== Kind::LinkedIncome && ($otherLinks || $movement->amount_cents !== $operation->amount_cents))) {
                throw ValidationException::withMessages(['operation' => 'Revisa la clasificación del movimiento vinculado antes de anular.']);
            }
            if ($operation->kind !== Kind::LinkedIncome) {
                $bank = -(int) $movement->entries()->sum('signed_amount_cents');
            }
        }
        $operation->setRelation('movement', $movement);

        $snapshot = hash_hmac('sha256', json_encode([
            $project->id, $actor->id, $id, $operation->amount_cents, $operation->party->name,
            $bank, $released, $income, $otherLinks, $dueChange, $summary['pending'], $summary['due'],
            $operation->payments->modelKeys(), $movement?->id, $movement?->amount_cents, $movement?->financial_account_id,
            $operation->allocations->map(fn ($row) => [$row->advance_id, $row->amount_cents,
                $row->advance->amount_cents, $row->advance->applied_cents, $row->advance->movement->concept]),
        ], JSON_THROW_ON_ERROR), config('app.key'));

        return compact('operation', 'summary', 'bank', 'income', 'otherLinks', 'reopened', 'released', 'preserved', 'dueChange', 'snapshot');
    }

    private function reverseMovement(Project $project, User $actor, AdvanceOperation $operation, int $otherLinks): void
    {
        $movement = $operation->movement;
        $before = $movement->auditSnapshot();
        $unlink = $operation->kind === Kind::LinkedIncome;
        if ($unlink) {
            // Un ingreso previo puede seguir cubriendo adelantos de otras fichas.
            $movement->update([
                'budget_amount_cents' => $otherLinks ? $movement->amount_cents - $otherLinks : null,
                'updated_by_user_id' => $actor->id,
            ]);
        } else {
            $now = now();
            $movement->update([
                'trashed_at' => $now, 'purge_at' => $now->copy()->addDays(30),
                'deleted_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id,
            ]);
            $this->entries->handle($movement);
        }
        $this->audit->handle($project, $actor, 'movement', $movement->id, $unlink ? 'unlinked' : 'trashed', $before, $movement->auditSnapshot());
    }
}
