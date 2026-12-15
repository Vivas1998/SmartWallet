<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use App\Actions\Audit\RecordProjectAudit;
use App\Actions\Movements\RebuildMovementEntries;
use App\Enums\AdvanceOperationKind as Kind;
use App\Enums\MovementType;
use App\Models\Advance;
use App\Models\AdvanceOperation;
use App\Models\Project;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SettleAdvance
{
    public function __construct(
        private AdvanceBalances $balances,
        private AdvanceLedger $ledger,
        private CollectAdvance $collection,
        private RebuildMovementEntries $entries,
        private RecordProjectAudit $audit,
    ) {}

    /** @return array{advance: Advance, items: Collection, pending: int, snapshot: string} */
    public function proposal(Project $project, int $id, bool $assume): array
    {
        $advance = $this->collection->target($project, $id);
        $items = $this->balances->pendingItems($advance->party, CarbonImmutable::today($project->timezone), $assume ? $id : null);

        return [
            'advance' => $advance,
            'items' => $items,
            'pending' => $items->sum('remaining'),
            'snapshot' => hash('sha256', json_encode([$id, $advance->party_id, $assume, $items], JSON_THROW_ON_ERROR)),
        ];
    }

    /** @param array<string,mixed> $data */
    public function record(Project $project, User $actor, int $id, bool $assume, array $data): AdvanceOperation
    {
        return DB::transaction(function () use ($project, $actor, $id, $assume, $data) {
            $project = $this->lockProject($project, $actor);
            $proposal = $this->proposal($project, $id, $assume);
            $advance = $proposal['advance'];
            if ($advance->party->archived_at || $advance->amount_cents <= $advance->applied_cents || $data['snapshot'] !== $proposal['snapshot']) {
                throw ValidationException::withMessages(['snapshot' => 'Los pendientes han cambiado. Revisa los importes antes de guardar.']);
            }

            $amount = Money::toCents($data['amount']);
            $date = CarbonImmutable::parse($data['occurred_on'], $project->timezone);
            $parts = $assume ? [$id => $amount] : null;
            if (! $assume && $data['distribution'] === 'manual') {
                $parts = [];
                foreach ($data['parts'] as $key => $value) {
                    if ($value !== null && ($part = Money::toCents($value)) > 0) {
                        if (! is_int($key) || $key < 1) {
                            throw ValidationException::withMessages(['parts' => 'Selecciona gastos pendientes de esta ficha.']);
                        }
                        $parts[$key] = $part;
                    }
                }
            }

            $budget = $assume || ! empty($data['consume_budget']);

            return $this->ledger->post($project, $actor, $advance->party_id, new AdvancePosting(
                kind: $assume ? Kind::AssumedExpense : Kind::Contribution,
                amountCents: $amount,
                date: $date,
                concept: $data['concept'],
                requestId: $data['request_id'],
                allocations: $parts,
                budgetMonth: $budget ? CarbonImmutable::parse($data['budget_month'].'-01', $project->timezone) : null,
                categoryId: $budget ? (int) $data['category_id'] : null,
                subcategoryId: $budget && isset($data['subcategory_id']) ? (int) $data['subcategory_id'] : null,
            ));
        }, 3);
    }

    public function contribution(Project $project, int $id): AdvanceOperation
    {
        return $project->advanceOperations()->with('party')->where('kind', Kind::Contribution)
            ->whereNull('voided_at')->findOrFail($id);
    }

    /** @param array<string,mixed> $data */
    public function pay(Project $project, User $actor, int $id, array $data): AdvanceOperation
    {
        return DB::transaction(function () use ($project, $actor, $id, $data) {
            $project = $this->lockProject($project, $actor);
            $contribution = $this->contribution($project, $id);
            $due = $this->balances->amountDue($contribution);
            if ($contribution->party->archived_at || $due !== (int) $data['due_cents']) {
                throw ValidationException::withMessages(['due_cents' => 'El pendiente de la aportación ha cambiado. Revisa la diferencia antes de pagar.']);
            }
            $amount = Money::toCents($data['amount']);
            if ($amount <= 0 || $amount > $due) {
                throw ValidationException::withMessages(['amount' => 'Indica un pago positivo que no supere la diferencia pendiente.']);
            }
            $account = $this->collection->accounts($project)->lockForUpdate()->find($data['financial_account_id']);
            if (! $account) {
                throw ValidationException::withMessages(['financial_account_id' => 'Selecciona una cuenta corriente, de ahorro o de efectivo activa del proyecto.']);
            }
            if ($data['occurred_on'] < max($account->initial_balance_date->toDateString(), $contribution->occurred_on->toDateString())) {
                throw ValidationException::withMessages(['occurred_on' => 'La fecha del pago no puede preceder a la aportación ni al saldo inicial de la cuenta.']);
            }
            $expense = $project->movements()->create([
                'type' => MovementType::Expense,
                'amount_cents' => $amount,
                'occurred_on' => $data['occurred_on'],
                'concept' => $data['concept'],
                'financial_account_id' => $account->id,
                'paid_by_user_id' => $actor->id,
                'created_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);
            $this->entries->handle($expense);
            $operation = $this->ledger->post($project, $actor, $contribution->party_id, new AdvancePosting(
                kind: Kind::DifferencePayment,
                amountCents: $amount,
                date: CarbonImmutable::parse($data['occurred_on'], $project->timezone),
                concept: $expense->concept,
                requestId: $data['request_id'],
                movementId: $expense->id,
                contributionId: $contribution->id,
            ));
            $this->audit->handle($project, $actor, 'movement', $expense->id, 'created', null, $expense->refresh()->auditSnapshot());

            return $operation;
        }, 3);
    }

    private function lockProject(Project $project, User $actor): Project
    {
        $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
        Gate::forUser($actor)->authorize('recordMovements', $locked);

        return $locked;
    }
}
