<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use App\Actions\Audit\RecordProjectAudit;
use App\Actions\Movements\RebuildMovementEntries;
use App\Enums\AdvanceOperationKind;
use App\Enums\FinancialAccountType;
use App\Enums\MovementType;
use App\Models\Advance;
use App\Models\AdvanceOperation;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CollectAdvance
{
    public function __construct(
        private AdvanceLedger $ledger,
        private RebuildMovementEntries $entries,
        private RecordProjectAudit $audit,
    ) {}

    public function target(Project $project, int $id): Advance
    {
        return $project->advances()->with(['movement.account', 'party'])
            ->whereHas('movement', fn ($q) => $q->where('project_id', $project->id)->whereNull('trashed_at')
                ->where('occurred_on', '<=', CarbonImmutable::today($project->timezone)->toDateString()))
            ->withSum('activeAllocations as applied_cents', 'amount_cents')->findOrFail($id);
    }

    public function accounts(Project $project): HasMany
    {
        return $project->financialAccounts()->whereNull('archived_at')
            ->whereIn('type', [FinancialAccountType::Checking, FinancialAccountType::Savings, FinancialAccountType::Cash])
            ->where('initial_balance_date', '<=', CarbonImmutable::today($project->timezone)->toDateString());
    }

    public function incomes(Project $project, Advance $advance): HasMany
    {
        return $project->movements()->where('type', MovementType::Income)->whereNull('trashed_at')
            ->whereNull('transfer_pair')->whereNull('loan_id')
            ->whereBetween('occurred_on', [$advance->movement->occurred_on->toDateString(), CarbonImmutable::today($project->timezone)->toDateString()])
            ->whereRaw('COALESCE(budget_amount_cents, amount_cents) > 0');
    }

    /** Detectar cambios aunque un segundo cobro todavía quepa en el pendiente. */
    public static function targetKey(Advance $advance): string
    {
        return hash('sha256', $advance->editKey().':'.(int) $advance->applied_cents.':'.self::movementKey($advance->movement));
    }

    public static function movementKey(Movement $movement): string
    {
        return hash('sha256', json_encode($movement->only(
            'id', 'financial_account_id', 'amount_cents', 'budget_amount_cents', 'occurred_on', 'concept'
        ), JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $data Datos validados del formulario de compensación. */
    public function handle(Project $project, User $actor, int $advanceId, array $data): AdvanceOperation
    {
        return DB::transaction(function () use ($project, $actor, $advanceId, $data) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            Gate::forUser($actor)->authorize('recordMovements', $project);
            $advance = $this->target($project, $advanceId);
            if ($advance->party->archived_at || $data['advance_key'] !== self::targetKey($advance)) {
                throw ValidationException::withMessages(['advance' => 'El adelanto ha cambiado. Revisa el pendiente antes de continuar.']);
            }

            $amount = Money::toCents($data['amount']);
            if ($amount <= 0 || $amount > $advance->amount_cents - $advance->applied_cents) {
                throw ValidationException::withMessages(['amount' => 'Indica un importe positivo que no supere el pendiente de este gasto.']);
            }

            $link = $data['method'] === 'link';
            if ($link) {
                $income = $this->incomes($project, $advance)->lockForUpdate()->find($data['income_id']);
                if (! $income || ($data['income_keys'][$income->id] ?? null) !== self::movementKey($income)) {
                    throw ValidationException::withMessages(['income_id' => 'El ingreso ha cambiado o ya no está disponible. Vuelve a seleccionarlo.']);
                }
                if ($amount > ($income->budget_amount_cents ?? $income->amount_cents)) {
                    throw ValidationException::withMessages(['amount' => 'La cantidad supera la parte disponible del ingreso.']);
                }
                $before = $income->auditSnapshot();
            } else {
                $income = $this->receive($project, $actor, $advance, $amount, $data);
            }

            $operation = $this->ledger->post($project, $actor, $advance->party_id, new AdvancePosting(
                kind: $link ? AdvanceOperationKind::LinkedIncome : AdvanceOperationKind::Reimbursement,
                amountCents: $amount,
                date: CarbonImmutable::parse($income->occurred_on->toDateString(), $project->timezone),
                concept: $income->concept,
                requestId: $data['request_id'],
                allocations: [$advance->id => $amount],
                movementId: $income->id,
            ));
            $this->audit->handle($project, $actor, 'movement', $income->id, $link ? 'updated' : 'created',
                $before ?? null, $income->refresh()->auditSnapshot());

            return $operation;
        }, 3);
    }

    private function receive(Project $project, User $actor, Advance $advance, int $amount, array $data): Movement
    {
        $account = $this->accounts($project)->lockForUpdate()->find($data['financial_account_id']);
        if (! $account) {
            throw ValidationException::withMessages(['financial_account_id' => 'Selecciona una cuenta corriente, de ahorro o de efectivo activa del proyecto.']);
        }
        if ($data['occurred_on'] < max($account->initial_balance_date->toDateString(), $advance->movement->occurred_on->toDateString())) {
            throw ValidationException::withMessages(['occurred_on' => 'El cobro debe ser igual o posterior al pago y al saldo inicial de la cuenta.']);
        }
        $income = $project->movements()->create([
            'type' => MovementType::Income,
            'amount_cents' => $amount,
            'occurred_on' => $data['occurred_on'],
            'concept' => trim($data['concept']),
            'financial_account_id' => $account->id,
            'paid_by_user_id' => $actor->id,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
        $this->entries->handle($income);

        return $income;
    }
}
