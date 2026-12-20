<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Actions\Audit\RecordProjectAudit;
use App\Actions\Budgets\ExpenseBudgetLinks;
use App\Models\Project;
use App\Models\User;
use App\Support\CustomFieldValues;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ConfirmMovementBatch
{
    public function __construct(
        private MovementBatchReview $reviews,
        private RebuildMovementEntries $entries,
        private CustomFieldValues $customFields,
        private RecordProjectAudit $audit,
        private ExpenseBudgetLinks $links,
    ) {}

    /** @return array{batch:string, count:int, replayed:bool} */
    public function handle(Project $project, User $actor, string $token, bool $acceptDuplicates): array
    {
        $sealed = $this->reviews->open($project, $actor, $token);

        return DB::transaction(function () use ($project, $actor, $sealed, $acceptDuplicates) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            $input = $sealed['input'];
            $this->lockSelection($project, $input);
            Gate::forUser($actor)->authorize('bulkEditMovements', $project);
            if (isset($input['changes']['event_id']) || isset($input['changes']['fund_cycle_id'])) {
                Gate::forUser($actor)->authorize('linkBudgetMovements', $project);
            }

            $batch = $sealed['batch'];
            $result = ['batch' => $batch, 'count' => $sealed['count']];
            // El bloqueo del proyecto serializa también dos confirmaciones de la misma revisión.
            $applied = $project->auditLogs()->where('subject_type', 'movement')
                ->whereIn('subject_id', $input['ids'])->where('actor_user_id', $actor->id)
                ->where('action', 'batch_updated')->where('after_values->batch_id', $batch)->exists();
            if ($applied) {
                return $result + ['replayed' => true];
            }

            try {
                $review = $this->reviews->build($project, $actor, $input);
            } catch (ValidationException $exception) {
                throw $exception->status(409);
            }
            if (! hash_equals($sealed['fingerprint'], $this->reviews->fingerprint($project, $review))) {
                throw ValidationException::withMessages([
                    'review' => 'Los movimientos, saldos o criterios han cambiado desde la revisión. No se ha aplicado el lote.',
                ])->status(409);
            }
            if ($review['duplicates'] && ! $acceptDuplicates) {
                throw ValidationException::withMessages(['accept_duplicates' => 'Confirma que has revisado los posibles duplicados.']);
            }

            foreach ($review['proposals']->sortBy('movement.id') as $row) {
                if ($row['diff']) {
                    $this->apply($project, $actor, $row, $batch);
                }
            }

            return $result + ['replayed' => false];
        }, 3);
    }

    /** Antes de la primera lectura sin bloqueo, tomar las filas siempre en el mismo orden. */
    private function lockSelection(Project $project, array $input): void
    {
        $ids = $input['ids'];
        $changes = $input['changes'];
        $project->memberships()->orderBy('id')->sharedLock()->get(['id']);
        $rows = $project->movements()->whereKey($ids)->orderBy('id')->lockForUpdate()
            ->get(['id', 'financial_account_id', 'category_id', 'subcategory_id', 'occurred_on']);

        $accounts = $rows->pluck('financial_account_id')->push($changes['financial_account_id'] ?? null)->filter();
        $project->financialAccounts()->whereKey($accounts->all())->orderBy('id')->lockForUpdate()->get(['id']);
        $categories = $rows->pluck('category_id')->concat($rows->pluck('subcategory_id'))
            ->push($changes['category_id'] ?? null, $changes['subcategory_id'] ?? null)->filter(fn ($id) => is_numeric($id));
        $project->categories()->whereKey($categories->all())->orderBy('id')->sharedLock()->get(['id']);

        $tags = DB::table('movement_tag')->whereIn('movement_id', $ids)
            ->orderBy('movement_id')->orderBy('tag_id')->lockForUpdate()->pluck('tag_id');
        $project->tags()->whereKey($tags->concat(array_keys($changes['tags'] ?? []))->all())
            ->orderBy('id')->sharedLock()->get(['id']);
        $fields = DB::table('custom_field_values')->whereIn('movement_id', $ids)
            ->orderBy('id')->lockForUpdate()->pluck('custom_field_definition_id');
        $project->customFieldDefinitions()->whereKey($fields->concat(array_keys($changes['fields'] ?? []))->all())
            ->orderBy('id')->sharedLock()->get(['id']);

        $months = $rows->pluck('occurred_on')->map(fn ($date) => $date->format('Y-m-01'))->unique();
        $budgets = $project->monthlyBudgets()->whereIn('month', $months)->orderBy('id')->sharedLock()->pluck('id');
        DB::table('monthly_budget_limits')->whereIn('monthly_budget_id', $budgets)->orderBy('id')->sharedLock()->get(['id']);
        $templates = $project->budgetTemplates()->orderBy('id')->sharedLock()->pluck('id');
        DB::table('budget_template_limits')->whereIn('budget_template_id', $templates)->orderBy('id')->sharedLock()->get(['id']);
    }

    private function apply(Project $project, User $actor, array $row, string $batch): void
    {
        $movement = $row['movement'];
        $before = $movement->auditSnapshot();
        $accountChanged = $movement->financial_account_id !== $row['account']->id;
        $movement->update([
            'category_id' => $row['category']->id,
            'subcategory_id' => $row['subcategory']?->id,
            'financial_account_id' => $row['account']->id,
            'paid_by_user_id' => $row['payer']?->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $this->links->save($movement, $actor, $row['event']?->id, $row['cycle']?->id, $row['covered']);
        if ($movement->tags->modelKeys() !== $row['tags']->modelKeys()) {
            $movement->tags()->sync($row['tags']->modelKeys());
        }
        if ($row['fields']) {
            $this->customFields->sync($movement, array_map(fn ($value) => $value?->getAttributes(), $row['fields']));
        }
        if ($accountChanged) {
            $movement->setRelation('account', $row['account']);
            $this->entries->handle($movement);
        }

        $after = $movement->auditSnapshot() + ['batch_id' => $batch, 'batch_changes' => $row['diff']];
        $this->audit->handle($project, $actor, 'movement', $movement->id, 'batch_updated', $before, $after);
    }
}
