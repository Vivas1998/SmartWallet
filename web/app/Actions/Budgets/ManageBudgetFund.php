<?php

declare(strict_types=1);

namespace App\Actions\Budgets;

use App\Actions\Audit\RecordProjectAudit;
use App\Enums\CategoryType;
use App\Models\BudgetFund;
use App\Models\BudgetFundCycle;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ManageBudgetFund
{
    public function __construct(private RecordProjectAudit $audit, private AdvancedBudgetBalances $balances) {}

    public function save(Project $project, User $actor, array $definition, ?int $fundId = null, ?int $cycleId = null): void
    {
        DB::transaction(function () use ($project, $actor, $definition, $fundId, $cycleId) {
            $project = $this->lockProject($project, $actor);
            $fund = $fundId === null
                ? $project->budgetFunds()->make(['created_by_user_id' => $actor->id])
                : $project->budgetFunds()->lockForUpdate()->findOrFail($fundId);
            $cycle = $fund->exists
                ? $fund->cycles()->whereNull('closed_at')->lockForUpdate()->findOrFail($cycleId)
                : new BudgetFundCycle(['project_id' => $project->id]);

            if ($fund->archived_at) {
                throw ValidationException::withMessages(['fund' => 'Restaura el fondo antes de editarlo.']);
            }
            $before = $fund->exists ? $this->snapshot($fund, $cycle) : null;
            $this->checkCategories($project, $fund, $definition['fund']);
            $fund->fill($definition['fund']);
            $fund->updated_by_user_id = $actor->id;
            $cycle->fill($definition['cycle']);
            if ($cycle->exists && $cycle->hasActivity()) {
                if ($cycle->isDirty(['opening_cents', 'start_month'])) {
                    throw ValidationException::withMessages(['opening' => 'Con reservas o pagos se conservan el mes de inicio y el saldo inicial.']);
                }
                if ($fund->auto_renew && ($cycle->isDirty('due_on') || $fund->isDirty('auto_renew'))
                    && $cycle->links()->whereHas('movement', fn ($query) => $query
                        ->where('occurred_on', '>', $cycle->due_on->endOfMonth()->toDateString()))->exists()) {
                    throw ValidationException::withMessages(['due_on' => 'Incluye el mes del último pago vinculado antes de renovar el ciclo.']);
                }
                $balance = $this->balances->cycle($cycle);
                if ($cycle->isDirty('target_cents') && $cycle->target_cents < $balance['reserved_cents'] + $balance['paid_cents'] - $balance['covered_cents']) {
                    throw ValidationException::withMessages(['target' => 'El objetivo debe cubrir lo ya reservado y los gastos sin cubrir.']);
                }
            }
            if ($cycle->isDirty('due_on')) {
                if ($cycle->exists && $cycle->entries()->where('scheduled_month', '>', $cycle->due_on->toDateString())->exists()) {
                    throw ValidationException::withMessages(['due_on' => 'El vencimiento debe incluir el mes de la última cuota automática.']);
                }
                $cycle->anchor_day = $cycle->due_on->day;
            }
            if ($cycle->isDirty('start_month')) {
                $cycle->processed_through_month = null;
            }
            if ($cycle->opening_cents > 0) {
                $fund->first_used_at ??= now();
            }
            $fund->save();
            $fund->cycles()->save($cycle);
            $this->audit->handle($project, $actor, 'budget_fund', $fund->id, $before ? 'updated' : 'created',
                $before, $this->snapshot($fund, $cycle));
        }, 3);
    }

    public function archive(Project $project, User $actor, int $fundId, bool $archive): void
    {
        DB::transaction(function () use ($project, $actor, $fundId, $archive) {
            $project = $this->lockProject($project, $actor);
            $fund = $project->budgetFunds()->lockForUpdate()->findOrFail($fundId);
            if ((bool) $fund->archived_at === $archive) {
                return;
            }

            $before = $this->snapshot($fund);
            if (! $archive) {
                $this->resume($project, $fund);
            }
            $fund->update(['archived_at' => $archive ? now() : null, 'updated_by_user_id' => $actor->id]);
            $this->audit->handle($project, $actor, 'budget_fund', $fund->id, $archive ? 'archived' : 'restored',
                $before, $this->snapshot($fund));
        }, 3);
    }

    /** Una pausa deliberada no debe cargar cuotas de meses archivados al restaurar. */
    public function resume(Project $project, ?BudgetFund $fund = null): void
    {
        $month = now($project->timezone)->startOfMonth()->subMonth()->toDateString();
        BudgetFundCycle::query()->where('project_id', $project->id)->whereNull('closed_at')
            ->when($fund, fn ($query) => $query->where('fund_id', $fund->id))
            ->where('start_month', '<=', $month)
            ->where(fn ($query) => $query->whereNull('processed_through_month')->orWhere('processed_through_month', '<', $month))
            ->update(['processed_through_month' => $month]);
    }

    public function delete(Project $project, User $actor, int $fundId): void
    {
        DB::transaction(function () use ($project, $actor, $fundId) {
            $project = $this->lockProject($project, $actor);
            $fund = $project->budgetFunds()->lockForUpdate()->findOrFail($fundId);
            Gate::forUser($actor)->authorize('deleteBudgetFund', [$project, $fund]);
            $before = $this->snapshot($fund, $fund->cycles()->first());
            $fund->cycles()->delete();
            $fund->delete();
            $this->audit->handle($project, $actor, 'budget_fund', $fundId, 'purged', $before);
        }, 3);
    }

    private function lockProject(Project $project, User $actor): Project
    {
        $project = Project::query()->lockForUpdate()->findOrFail($project->id);
        $project->memberships()->where('user_id', $actor->id)->sharedLock()->first();
        Gate::forUser($actor)->authorize('manageBudgetFunds', $project);

        return $project;
    }

    private function checkCategories(Project $project, BudgetFund $fund, array $data): void
    {
        $parent = $data['category_id'];
        $child = $data['subcategory_id'];
        if (! $parent && ! $child) {
            return;
        }

        $categories = $project->categories()->where('type', CategoryType::Expense)
            ->whereIn('id', array_filter([$parent, $child]))->sharedLock()->get()->keyBy('id');
        $main = $categories->get($parent);
        $sub = $categories->get($child);
        if (! $main || ! $main->isMain() || ($main->isArchived() && $parent !== $fund->category_id)) {
            throw ValidationException::withMessages(['category_id' => 'Elige una categoría de gasto activa de este proyecto.']);
        }
        if ($child && (! $sub || $sub->parent_id !== $parent || (($main->isArchived() || $sub->isArchived()) && $child !== $fund->subcategory_id))) {
            throw ValidationException::withMessages(['subcategory_id' => 'Elige una subcategoría activa de la categoría seleccionada.']);
        }
    }

    private function snapshot(BudgetFund $fund, ?BudgetFundCycle $cycle = null): array
    {
        return [
            ...$fund->only(['name', 'color', 'icon', 'category_id', 'subcategory_id', 'interval_months', 'auto_renew']),
            'archived' => (bool) $fund->archived_at,
            ...($cycle ? [
                'cycle_id' => $cycle->id, 'start_month' => $cycle->start_month->toDateString(),
                'due_on' => $cycle->due_on->toDateString(),
                ...$cycle->only(['target_cents', 'opening_cents', 'monthly_cents']),
            ] : []),
        ];
    }
}
