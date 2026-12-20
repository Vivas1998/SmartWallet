<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Actions\Audit\RecordProjectAudit;
use App\Enums\FinancialAccountType;
use App\Models\FinancialAccount;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProjectTransfers
{
    public function __construct(private readonly RebuildMovementEntries $entries, private readonly RecordProjectAudit $audit) {}

    /** Lock both sides in a consistent order inside the caller's transaction. */
    public function accounts(int $from, int $to): array
    {
        $accounts = FinancialAccount::whereKey([$from, $to])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        abort_unless(isset($accounts[$from], $accounts[$to]), 403);
        $projects = Project::whereKey($accounts->pluck('project_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($accounts as $account) {
            $account->setRelation('project', $projects[$account->project_id]);
            $account->project->activeMemberships()->lockForUpdate()->get();
        }

        return [$accounts[$from], $accounts[$to]];
    }

    public function allowed(User $actor, FinancialAccount $from, FinancialAccount $to, bool $series): bool
    {
        return $from->project_id !== $to->project_id
            && $actor->can($series ? 'manageRecurrences' : 'recordMovements', $from->project)
            && $actor->can('recordMovements', $to->project);
    }

    public function usable(FinancialAccount $from, FinancialAccount $to, string $date): bool
    {
        return ! $from->archived_at && ! $to->archived_at
            && $from->project->currency === $to->project->currency
            && $from->type !== FinancialAccountType::CreditCard
            && $date >= $from->initial_balance_date->toDateString()
            && $date >= $to->initial_balance_date->toDateString();
    }

    /** @return array{sent: Movement, received: Movement} */
    public function post(FinancialAccount $from, FinancialAccount $to, User $actor, string $date, array $data, ?int $seriesId = null): array
    {
        $pair = (string) Str::uuid();
        $posted = [];
        foreach (['sent' => $from, 'received' => $to] as $side => $account) {
            $movement = Movement::create([
                'project_id' => $account->project_id, 'financial_account_id' => $account->id,
                'transfer_pair' => $pair, 'transfer_side' => $side, 'transfer_series_id' => $seriesId,
                'type' => 'transfer', 'concept' => $data['concept'], 'amount_cents' => $data['amount_cents'],
                'occurred_on' => $date, 'show_in_calendar' => $seriesId || ! empty($data['show_in_calendar']),
                'generated_automatically_at' => $seriesId ? now() : null,
                'created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id,
            ]);
            $this->entries->handle($movement);
            $posted[$side] = $movement;
            $this->audit->handle($account->project, $seriesId ? null : $actor, 'movement', $movement->id,
                $seriesId ? 'generated' : 'created', null, $movement->auditSnapshot());
        }

        return $posted;
    }

    public function change(Movement $local, ?User $actor, string $action, array $data = []): int
    {
        return DB::transaction(function () use ($local, $actor, $action, $data): int {
            abort_unless($local->transfer_pair, 404);
            $pair = Movement::where('transfer_pair', $local->transfer_pair)->orderBy('id')->lockForUpdate()->get()->keyBy('transfer_side');
            $purge = $action === 'purged';
            if ($purge && $pair->isEmpty()) {
                return 0;
            }
            abort_unless(isset($pair['sent'], $pair['received']) && $pair->contains('id', $local->id), 409);
            $now = now();
            if ($purge) {
                if ($pair->contains(fn ($m) => ! $m->trashed_at || ! $m->purge_at || $m->purge_at->gt($now))) {
                    return 0;
                }
            } else {
                [$from, $to] = $this->accounts($pair['sent']->financial_account_id, $pair['received']->financial_account_id);
                abort_unless($actor && $this->allowed($actor, $from, $to, false), 403);
                if ($action !== 'trashed' && ! $this->usable($from, $to, $local->occurred_on->toDateString())) {
                    throw ValidationException::withMessages(['movement' => 'Comprueba que ambas cuentas estén activas y que sus fechas de inicio permitan la transferencia.']);
                }
            }
            foreach ($pair as $movement) {
                if ($movement->advanceOperations()->whereNull('voided_at')->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['movement' => 'Desvincula el reembolso antes de modificar o retirar la transferencia.']);
                }
            }
            foreach ($pair as $movement) {
                $before = $movement->auditSnapshot();
                if ($purge) {
                    $this->audit->handle($movement->project, null, 'movement', $movement->id, 'purged', $before, null);
                    $movement->delete();

                    continue;
                }
                abort_unless(($action === 'restored') === (bool) $movement->trashed_at, 409);
                if ($action === 'restored' && (! $movement->purge_at || $movement->purge_at->lte($now))) {
                    throw ValidationException::withMessages(['movement' => 'Ya ha vencido el plazo de restauración.']);
                }
                $changes = match ($action) {
                    'updated' => ['amount_cents' => $data['amount_cents'], 'concept' => $data['concept']],
                    'trashed' => ['trashed_at' => $now, 'purge_at' => $now->copy()->addDays(30), 'deleted_by_user_id' => $actor->id],
                    'restored' => ['trashed_at' => null, 'purge_at' => null, 'restored_by_user_id' => $actor->id],
                };
                $movement->update($changes + ['updated_by_user_id' => $actor->id]);
                $this->entries->handle($movement);
                $this->audit->handle($movement->project, $actor, 'movement', $movement->id, $action, $before, $movement->auditSnapshot());
            }

            return 2;
        }, 3);
    }
}
