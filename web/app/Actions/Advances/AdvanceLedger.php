<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use App\Actions\Audit\RecordProjectAudit;
use App\Enums\AdvanceOperationKind;
use App\Enums\CategoryType;
use App\Enums\MovementType;
use App\Models\Advance;
use App\Models\AdvanceOperation;
use App\Models\AdvanceParty;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AdvanceLedger
{
    public function __construct(
        private AdvanceAccounting $accounting,
        private AdvanceBalances $balances,
        private AdvancePartyRegistry $parties,
        private RecordProjectAudit $audit,
    ) {}

    /** Se ejecuta dentro de la transacción del movimiento, con el proyecto y el gasto bloqueados. */
    public function syncExpense(Project $project, User $actor, Movement $payment, ?ExpenseAdvanceInput $input): void
    {
        if ($payment->type !== MovementType::Expense || ($payment->budget_amount_cents === null && ! $input)) {
            return;
        }
        abort_unless($payment->project_id === $project->id && $payment->trashed_at === null, 404);
        Gate::forUser($actor)->authorize('recordMovements', $project);
        $advance = $payment->advance()->lockForUpdate()->first();
        if ($input?->original !== null && $input->original !== ($advance?->editKey() ?? 'none')) {
            throw ValidationException::withMessages(['advance' => 'El adelanto ha cambiado. Vuelve a abrir el gasto antes de guardarlo.']);
        }

        if ($advance && (! $input || $advance->party_id === $input->partyId)) {
            // Si el formulario no envía la opción, conservar el adelanto y recalcular la parte propia.
            $this->revise($project, $actor, $advance->id, $input?->amountCents ?? $advance->amount_cents);
            $payment->refresh();

            return;
        }
        if ($advance) {
            if ($advance->activeAllocations()->exists()) {
                throw ValidationException::withMessages(['advance' => 'Anula las compensaciones antes de cambiar de persona o quitar el adelanto.']);
            }
            $before = $advance->only('party_id', 'movement_id', 'amount_cents');
            $before['voided_allocations'] = $advance->allocations()->get(['operation_id', 'amount_cents'])->toArray();
            $this->audit->handle($project, $actor, 'advance', $advance->id, 'unlinked', $before);
            $advance->delete();
            $payment->update(['budget_amount_cents' => null, 'updated_by_user_id' => $actor->id]);
        }
        if (! $input?->amountCents) {
            return;
        }

        $partyId = $input->partyId;
        if ($partyId === null) {
            $partyId = $this->parties->create($project, $actor, $input->partyName, 'advance_party_name')->id;
        } elseif (! $project->advanceParties()->whereKey($partyId)->whereNull('archived_at')->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['advance_party_id' => 'Selecciona una persona o entidad activa de este proyecto.']);
        }
        $this->register($project, $actor, $partyId, $payment->id, $input->amountCents);
        $payment->refresh();
    }

    /** Clasifica un pago existente sin volver a generar los apuntes de la cuenta. */
    public function register(Project $project, User $actor, int $partyId, int $movementId, int $amountCents): Advance
    {
        return DB::transaction(function () use ($project, $actor, $partyId, $movementId, $amountCents) {
            $party = $this->lockParty($project, $actor, $partyId);
            $payment = $this->movement($project, $movementId, MovementType::Expense);
            if ($payment->advance()->exists() || $payment->budget_amount_cents !== null) {
                throw ValidationException::withMessages(['movement' => 'Este pago ya tiene una clasificación especial.']);
            }

            $own = $this->accounting->ownShare($payment->amount_cents, $amountCents, refunded: $this->refunded($payment));
            $advance = $party->advances()->create([
                'project_id' => $project->id,
                'movement_id' => $payment->id,
                'amount_cents' => $amountCents,
                'created_by_user_id' => $actor->id,
            ]);
            $payment->update(['budget_amount_cents' => $own, 'updated_by_user_id' => $actor->id]);
            $this->audit->handle($project, $actor, 'advance', $advance->id, 'created', null,
                $advance->only('party_id', 'movement_id', 'amount_cents'));

            return $advance;
        }, 3);
    }

    public function revise(Project $project, User $actor, int $advanceId, int $amountCents): Advance
    {
        return DB::transaction(function () use ($project, $actor, $advanceId, $amountCents) {
            $this->lockProject($project, $actor);
            $advance = $project->advances()->lockForUpdate()->findOrFail($advanceId);
            $payment = $this->movement($project, $advance->movement_id, MovementType::Expense);
            $own = $this->accounting->ownShare(
                $payment->amount_cents, $amountCents,
                (int) $advance->activeAllocations()->sum('amount_cents'), $this->refunded($payment),
            );
            if ($advance->amount_cents !== $amountCents) {
                if ($advance->party->archived_at) {
                    throw ValidationException::withMessages(['advance' => 'Reactiva la ficha antes de cambiar el importe del adelanto.']);
                }
                $before = $advance->only('amount_cents');
                $advance->update(['amount_cents' => $amountCents]);
                $this->audit->handle($project, $actor, 'advance', $advance->id, 'updated', $before, $advance->only('amount_cents'));
            }
            if ($payment->budget_amount_cents !== $own) {
                $payment->update(['budget_amount_cents' => $own, 'updated_by_user_id' => $actor->id]);
            }

            return $advance;
        }, 3);
    }

    /** Si hay un movimiento nuevo se crea en la misma transacción exterior que la operación. */
    public function post(Project $project, User $actor, int $partyId, AdvancePosting $post): AdvanceOperation
    {
        return DB::transaction(function () use ($project, $actor, $partyId, $post) {
            $party = $this->lockParty($project, $actor, $partyId);
            $this->validatePosting($project, $post);
            $parts = [];
            if ($post->kind === AdvanceOperationKind::DifferencePayment) {
                $this->payDifference($party, $actor, $post);
            } else {
                $split = $this->accounting->distribute($post->amountCents, $this->balances->available($party, $post->date), $post->allocations);
                if ($split['difference'] && $post->kind !== AdvanceOperationKind::Contribution) {
                    throw ValidationException::withMessages(['amount' => 'El reparto debe cubrir todo el importe sin superar el pendiente.']);
                }
                $parts = $split['allocations'];
                if ($post->movementId !== null) {
                    $this->linkIncome($project, $actor, $post);
                }
            }

            $operation = $party->operations()->create([
                'project_id' => $project->id,
                'kind' => $post->kind,
                'request_id' => $post->requestId,
                'movement_id' => $post->movementId,
                'contribution_id' => $post->contributionId,
                'occurred_on' => $post->date->toDateString(),
                'concept' => trim($post->concept),
                'amount_cents' => $post->amountCents,
                'budget_month' => $post->budgetMonth?->startOfMonth()->toDateString(),
                'category_id' => $post->categoryId,
                'subcategory_id' => $post->subcategoryId,
                'created_by_user_id' => $actor->id,
            ]);
            foreach ($parts as $id => $part) {
                $operation->allocations()->create(['party_id' => $party->id, 'advance_id' => $id, 'amount_cents' => $part]);
            }
            $this->audit->handle($project, $actor, 'advance_operation', $operation->id, 'created', null, [
                ...$operation->only('party_id', 'movement_id', 'contribution_id', 'amount_cents', 'category_id', 'subcategory_id'),
                'kind' => $post->kind->value,
                'occurred_on' => $post->date->toDateString(),
                'budget_month' => $operation->budget_month?->toDateString(),
                'allocations' => $parts,
            ]);

            return $operation;
        }, 3);
    }

    private function lockProject(Project $project, User $actor): void
    {
        // Serializar el cálculo y la escritura, incluido el caso de un ingreso compartido entre entidades.
        $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
        Gate::forUser($actor)->authorize('recordMovements', $locked);
    }

    private function lockParty(Project $project, User $actor, int $partyId): AdvanceParty
    {
        $this->lockProject($project, $actor);

        return $project->advanceParties()->whereNull('archived_at')->lockForUpdate()->findOrFail($partyId);
    }

    private function movement(Project $project, int $id, MovementType $type): Movement
    {
        return $project->movements()->where('type', $type)->whereNull('trashed_at')
            ->whereNull('loan_id')->whereNull('transfer_pair')->where('occurred_on', '<=', CarbonImmutable::today($project->timezone)->toDateString())
            ->lockForUpdate()->findOrFail($id);
    }

    private function refunded(Movement $payment): int
    {
        return (int) $payment->refunds()->whereNull('trashed_at')->sum('amount_cents');
    }

    private function validatePosting(Project $project, AdvancePosting $post): void
    {
        if ($post->kind->isTransfer()) {
            throw ValidationException::withMessages(['operation' => 'Los reembolsos entre proyectos requieren confirmar ambos apuntes.']);
        }
        if (! Str::isUuid($post->requestId) || $project->advanceOperations()->where('request_id', $post->requestId)->exists()) {
            throw ValidationException::withMessages(['request_id' => 'Solicitud no válida o ya registrada.']);
        }
        $today = CarbonImmutable::today($project->timezone);
        if ($post->amountCents <= 0 || trim($post->concept) === '' || mb_strlen($post->concept) > 180
            || $post->date->toDateString() > $today->toDateString()) {
            throw ValidationException::withMessages(['operation' => 'Indica un importe positivo, un concepto y una fecha que no sea futura.']);
        }

        $payment = $post->kind === AdvanceOperationKind::DifferencePayment;
        $income = in_array($post->kind, [AdvanceOperationKind::LinkedIncome, AdvanceOperationKind::Reimbursement], true);
        if (($post->movementId !== null) !== ($payment || $income) || ($post->contributionId !== null) !== $payment
            || ($payment && $post->allocations !== null)) {
            throw ValidationException::withMessages(['movement' => 'Los vínculos no corresponden al tipo de operación.']);
        }

        if ($post->budgetMonth === null) {
            if ($post->kind === AdvanceOperationKind::AssumedExpense || $post->categoryId !== null || $post->subcategoryId !== null) {
                throw ValidationException::withMessages(['budget_month' => 'Revisa el mes y la categoría de imputación.']);
            }

            return;
        }
        if ($payment || $income || $post->budgetMonth->format('Y-m') > $today->format('Y-m')) {
            throw ValidationException::withMessages(['budget_month' => 'Esta operación no puede imputarse a ese mes.']);
        }
        $categories = $project->categories()->whereNull('archived_at')->where('type', CategoryType::Expense);
        if ($post->categoryId === null || ! (clone $categories)->whereNull('parent_id')->whereKey($post->categoryId)->exists()
            || ($post->subcategoryId !== null && ! $categories->where('parent_id', $post->categoryId)->whereKey($post->subcategoryId)->exists())) {
            throw ValidationException::withMessages(['category_id' => 'Selecciona una categoría de gasto del proyecto y una subcategoría compatible.']);
        }
    }

    private function linkIncome(Project $project, User $actor, AdvancePosting $post): void
    {
        $income = $this->movement($project, $post->movementId, MovementType::Income);
        $linked = (int) $income->advanceOperations()->whereNull('voided_at')->sum('amount_cents');
        $remaining = $income->amount_cents - $linked - $post->amountCents;
        if ($income->occurred_on->toDateString() !== $post->date->toDateString() || $remaining < 0
            || ($post->kind === AdvanceOperationKind::Reimbursement && ($linked > 0 || $remaining !== 0))) {
            throw ValidationException::withMessages(['movement' => 'Comprueba la fecha y el importe disponible del cobro.']);
        }
        $income->update(['budget_amount_cents' => $remaining, 'updated_by_user_id' => $actor->id]);
    }

    private function payDifference(AdvanceParty $party, User $actor, AdvancePosting $post): void
    {
        $contribution = $party->operations()->lockForUpdate()->findOrFail($post->contributionId);
        $expense = $this->movement($party->project, $post->movementId, MovementType::Expense);
        if ($contribution->occurred_on->toDateString() > $post->date->toDateString() || $post->amountCents > $this->balances->amountDue($contribution)
            || $expense->occurred_on->toDateString() !== $post->date->toDateString() || $expense->amount_cents !== $post->amountCents
            || $expense->budget_amount_cents !== null || $expense->budgetLink()->exists() || $this->refunded($expense) > 0) {
            throw ValidationException::withMessages(['amount' => 'Revisa el pago real y la diferencia pendiente de esta aportación.']);
        }
        $expense->update(['budget_amount_cents' => 0, 'updated_by_user_id' => $actor->id]);
    }
}
