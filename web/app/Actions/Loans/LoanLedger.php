<?php

declare(strict_types=1);

namespace App\Actions\Loans;

use App\Actions\Audit\RecordProjectAudit;
use App\Actions\Movements\RebuildMovementEntries;
use App\Enums\MovementType;
use App\Models\Loan;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use App\Services\Loans\Amortization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LoanLedger
{
    public function __construct(private Amortization $math, private RecordProjectAudit $audit, private RebuildMovementEntries $entries) {}

    public function lock(Project $project, Loan $loan, int $revision): Loan
    {
        $locked = $project->loans()->lockForUpdate()->findOrFail($loan->id);
        if ($locked->revision !== $revision) {
            throw ValidationException::withMessages(['revision' => 'El crédito ha cambiado. Vuelve a abrirlo y comprueba los importes.']);
        }

        return $locked;
    }

    // Called within the loan creation transaction. The bank receives cash, with zero ordinary income.
    public function fund(Loan $loan, User $actor): void
    {
        $account = $loan->project->financialAccounts()->findOrFail($loan->financial_account_id);
        if ($loan->started_on->toDateString() < $account->initial_balance_date->toDateString()) {
            throw ValidationException::withMessages(['started_on' => 'El desembolso es anterior al saldo inicial de la cuenta.']);
        }
        $movement = $loan->project->movements()->create([
            'type' => MovementType::Income, 'amount_cents' => $loan->original_cents, 'budget_amount_cents' => 0,
            'loan_id' => $loan->id, 'loan_kind' => 'funding', 'financial_account_id' => $account->id,
            'concept' => 'Capital recibido · '.$loan->name, 'occurred_on' => $loan->started_on->toDateString(),
            'created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id,
        ]);
        $this->entries->handle($movement);
        $this->audit->handle($loan->project, $actor, 'movement', $movement->id, 'created', null, $movement->auditSnapshot());
    }

    public function automatic(Loan $loan): Movement
    {
        $row = $this->math->split($loan->remaining_cents, $loan->rate_milli, $loan->instalment_cents, $loan->months);

        return $this->pay($loan->project, $loan, null, [
            'revision' => $loan->revision, 'kind' => 'instalment', 'amount' => $row['amount'], 'interest' => $row['interest'], 'fee' => 0,
            'account' => $loan->financial_account_id, 'date' => $loan->next_on->toDateString(),
        ]);
    }

    public function pay(Project $project, Loan $loan, ?User $actor, array $data): Movement
    {
        return DB::transaction(function () use ($project, $loan, $actor, $data) {
            $loan = $this->lock($project, $loan, (int) $data['revision']);
            $kind = $data['kind'];
            $historical = $kind === 'history';
            $extra = $kind === 'extra';
            $attribution = $actor?->id ?? $loan->created_by_user_id;
            $before = $loan->attributesToArray();
            if ($project->fresh()->isArchived() || (! $historical && ! $loan->remaining_cents) || (! $actor && ! $loan->automatic)) {
                throw ValidationException::withMessages(['loan' => 'Este crédito no admite el pago solicitado.']);
            }
            $linked = ! empty($data['movement_id']);
            $previous = null;
            if ($linked) {
                $movement = $project->movements()->whereNull('trashed_at')->whereNull('loan_id')->whereNull('budget_amount_cents')
                    ->where('type', 'expense')->whereDoesntHave('budgetLink')->whereDoesntHave('refunds')->lockForUpdate()->find($data['movement_id']);
                if (! $movement) {
                    throw ValidationException::withMessages(['movement_id' => 'Selecciona un gasto disponible sin devoluciones de este proyecto.']);
                }
                $previous = $movement->auditSnapshot();
                $amount = $movement->amount_cents;
                $date = $movement->occurred_on->toDateString();
                if ($movement->recurrence_template_id && ! empty($data['pause_series'])) {
                    abort_unless($actor?->can('manageLoans', $project), 403);
                    $series = $project->recurrenceTemplates()->lockForUpdate()->findOrFail($movement->recurrence_template_id);
                    if (! $series->paused_at) {
                        $oldSeries = $series->attributesToArray();
                        $series->update(['paused_at' => now()]);
                        $this->audit->handle($project, $actor, 'recurrence', $series->id, 'paused', $oldSeries, $series->attributesToArray());
                    }
                }
            } else {
                if ($historical) {
                    throw ValidationException::withMessages(['movement_id' => 'Selecciona el gasto que ya refleja el pago histórico.']);
                }
                $date = $data['date'];
                $amount = $data['amount'];
                $account = $project->financialAccounts()->whereIn('type', Loan::ACCOUNT_TYPES)->whereNull('archived_at')->find($data['account']);
                $category = $project->categories()->whereNull('archived_at')->whereNull('parent_id')->where('type', 'expense')->find($loan->category_id);
                if (! $account || $date < $account->initial_balance_date->toDateString() || ! $category ||
                    ($loan->subcategory_id && ! $project->categories()->where('parent_id', $category->id)->whereNull('archived_at')->whereKey($loan->subcategory_id)->exists())) {
                    throw ValidationException::withMessages(['account' => 'Revisa la cuenta, su fecha de saldo inicial y las categorías activas del crédito.']);
                }
                if (empty($data['allow_duplicate']) && $project->movements()->whereNull('trashed_at')->where('type', 'expense')
                    ->where('occurred_on', $date)->where('amount_cents', $amount)
                    ->where(function ($q) use ($account, $loan) {
                        $q->where('financial_account_id', $account->id)->orWhere(fn ($q) => $q->where('category_id', $loan->category_id)->where('subcategory_id', $loan->subcategory_id));
                    })->exists()) {
                    throw ValidationException::withMessages(['duplicate' => 'Hay un posible recibo duplicado. Vincula el gasto o confirma que son pagos distintos.']);
                }
                $movement = $project->movements()->make([
                    'type' => MovementType::Expense, 'amount_cents' => $amount, 'occurred_on' => $date,
                    'concept' => Loan::PAYMENT_TYPES[$kind].' · '.$loan->name,
                    'financial_account_id' => $account->id, 'category_id' => $loan->category_id, 'subcategory_id' => $loan->subcategory_id,
                    'created_by_user_id' => $attribution, 'generated_automatically_at' => $actor ? null : now(),
                ]);
            }
            if ($date < $loan->started_on->toDateString() || $date > now('Europe/Madrid')->toDateString()) {
                throw ValidationException::withMessages(['date' => 'El pago debe estar entre la contratación y hoy.']);
            }
            $cost = $data['interest'] + $data['fee'];
            $capital = $amount - $cost;
            $limit = $historical ? $loan->original_cents - $loan->opening_cents - (int) $loan->payments()->where('loan_kind', 'history')->sum('principal_cents') : $loan->remaining_cents;
            if ($capital <= 0 || $capital > $limit) {
                throw ValidationException::withMessages(['amount' => 'El capital debe ser positivo y caber en la deuda pendiente o en el capital histórico aún sin vincular.']);
            }
            $budget = $extra ? $cost + (! empty($data['include_capital']) ? $capital : 0) : $loan->budgetAmount($capital, $cost);
            $movement->fill([
                'loan_id' => $loan->id, 'loan_kind' => $kind, 'loan_due_on' => $kind === 'instalment' ? $loan->next_on?->toDateString() : null,
                'principal_cents' => $capital, 'interest_cents' => $data['interest'], 'fee_cents' => $data['fee'], 'budget_amount_cents' => $budget,
                'updated_by_user_id' => $attribution,
                'loan_context' => ['linked' => $linked, 'revision' => $loan->revision, 'before' => $loan->scheduleState(),
                    'strategy' => $extra ? $data['strategy'] : null, 'planned' => $kind === 'instalment' ? $this->math->split($loan->remaining_cents, $loan->rate_milli, $loan->instalment_cents, $loan->months)['amount'] : null],
            ])->save();
            if (! $linked) {
                $this->entries->handle($movement);
            }
            if (! $historical) {
                $this->applyCapital($loan, $capital, $extra, $data['strategy'] ?? 'term');
            }
            $loan->revision++;
            if (! $historical) {
                $loan->attention = null;
            }
            $loan->save();
            $this->audit->handle($project, $actor, 'movement', $movement->id, $linked ? 'updated' : 'created', $previous, $movement->auditSnapshot());
            $this->audit->handle($project, $actor, 'loan', $loan->id, $kind, $before, $loan->attributesToArray() + ['movement_id' => $movement->id]);

            return $movement;
        }, 3);
    }

    private function applyCapital(Loan $loan, int $capital, bool $extra, string $strategy): void
    {
        $loan->remaining_cents -= $capital;
        if (! $loan->remaining_cents) {
            $loan->months = 0;
            $loan->instalment_cents = 0;
            $loan->next_on = null;

            return;
        }
        if (! $extra) {
            if ($loan->months === 1) {
                throw ValidationException::withMessages(['amount' => 'La última cuota debe liquidar el capital. Si queda deuda, amplía antes el plazo en Configuración.']);
            }
            $loan->months--;
            $loan->next_on = $this->math->advance($loan->next_on, $loan->anchor_day);
        } elseif ($strategy === 'payment') {
            $loan->instalment_cents = $this->math->instalment($loan->remaining_cents, $loan->rate_milli, $loan->months);
        } else {
            $loan->months = $this->math->plan($loan)['months'];
        }
    }

    public function undo(Project $project, Loan $loan, User $actor, int $revision): void
    {
        DB::transaction(function () use ($project, $loan, $actor, $revision) {
            $loan = $this->lock($project, $loan, $revision);
            $movement = $loan->payments()->where('loan_kind', '!=', 'funding')->orderByRaw("CAST(JSON_EXTRACT(loan_context, '$.revision') AS UNSIGNED) DESC")->lockForUpdate()->firstOrFail();
            $before = $loan->attributesToArray();
            $previous = $movement->auditSnapshot();
            $context = $movement->loan_context;
            if ($movement->loan_kind !== 'history') {
                $loan->fill($context['before']);
            }
            // A corrected receipt must not be generated again before the owner reviews it.
            $loan->automatic = false;
            $loan->attention = $loan->remaining_cents ? 'Último pago deshecho. Revisa las condiciones y vuelve a activar el pago automático si procede.' : null;
            $loan->revision++;
            $loan->save();
            $movement->fill(array_fill_keys(['loan_id', 'loan_kind', 'loan_due_on', 'principal_cents', 'interest_cents', 'fee_cents', 'budget_amount_cents', 'loan_context'], null));
            $movement->updated_by_user_id = $actor->id;
            if (! $context['linked']) {
                $movement->fill(['trashed_at' => now(), 'purge_at' => now()->addDays(30), 'deleted_by_user_id' => $actor->id,
                    'notes' => 'Pago de crédito deshecho. Si se restaura como gasto, vuelve a vincularlo desde Créditos.']);
            }
            $movement->save();
            if (! $context['linked']) {
                $this->entries->handle($movement);
            }
            $this->audit->handle($project, $actor, 'movement', $movement->id, $context['linked'] ? 'updated' : 'trashed', $previous, $movement->auditSnapshot());
            $this->audit->handle($project, $actor, 'loan', $loan->id, 'undo', $before, $loan->attributesToArray() + ['movement_id' => $movement->id]);
        });
    }
}
