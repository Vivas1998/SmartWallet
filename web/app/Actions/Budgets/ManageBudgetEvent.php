<?php

declare(strict_types=1);

namespace App\Actions\Budgets;

use App\Actions\Audit\RecordProjectAudit;
use App\Enums\CategoryType;
use App\Models\BudgetEvent;
use App\Models\Project;
use App\Models\Tag;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class ManageBudgetEvent
{
    public function __construct(private RecordProjectAudit $audit) {}

    public function save(Project $project, User $actor, array $definition, ?int $id = null): BudgetEvent
    {
        return DB::transaction(function () use ($project, $actor, $definition, $id) {
            $project = $this->lockProject($project, $actor);
            $event = $id === null
                ? $project->budgetEvents()->make(['created_by_user_id' => $actor->id])
                : $project->budgetEvents()->lockForUpdate()->findOrFail($id);
            if ($event->archived_at || $event->finished_at) {
                throw ValidationException::withMessages(['event' => 'Restaura o reabre el evento antes de editarlo.']);
            }
            $before = $event->exists ? $this->snapshot($event) : null;
            if (array_key_exists('fund_id', $definition)) {
                $fundId = $definition['fund_id'];
                if ($fundId && $fundId !== $event->fund_id && ! $project->budgetFunds()->whereKey($fundId)->whereNull('archived_at')->exists()) {
                    throw ValidationException::withMessages(['fund_id' => 'Elige un fondo activo de este proyecto.']);
                }
                $event->fund_id = $fundId;
            }
            $event->fill($definition['event']);
            $event->updated_by_user_id = $actor->id;
            if ($event->isDirty('name')) {
                $tag = $event->exists ? $event->tag()->lockForUpdate()->firstOrFail()
                    : $project->tags()->make(['created_by_user_id' => $actor->id]);
                $tag->name = $this->tagName($project, $event->name, $tag);
                $tag->updated_by_user_id = $actor->id;
                $tag->save();
                $event->tag()->associate($tag);
            }
            $event->save();
            $this->syncLimits($project, $event, $definition['limits']);
            $this->audit->handle($project, $actor, 'budget_event', $event->id, $before ? 'updated' : 'created',
                $before, $this->snapshot($event));

            return $event;
        }, 3);
    }

    public function transition(Project $project, User $actor, int $id, string $operation): BudgetEvent
    {
        return DB::transaction(function () use ($project, $actor, $id, $operation) {
            $project = $this->lockProject($project, $actor);
            $event = $project->budgetEvents()->lockForUpdate()->findOrFail($id);
            $before = $this->snapshot($event);
            $state = $event->state(CarbonImmutable::today($project->timezone));
            $action = match (true) {
                $operation === 'archive' && ! $event->archived_at => 'archived',
                $operation === 'restore' && $event->archived_at => 'restored',
                $operation === 'finish' && $state === 'ongoing' => 'completed',
                $operation === 'reopen' && $event->finished_at && ! $event->archived_at => 'reactivated',
                default => throw ValidationException::withMessages(['event' => 'El estado del evento ha cambiado. Revisa la lista.']),
            };

            if (in_array($operation, ['archive', 'restore'], true)) {
                $event->archived_at = $operation === 'archive' ? now() : null;
                $event->tag()->update(['archived_at' => $event->archived_at, 'updated_by_user_id' => $actor->id]);
            } else {
                $event->finished_at = $operation === 'finish' ? now() : null;
                $event->first_used_at ??= now();
            }
            $event->updated_by_user_id = $actor->id;
            $event->save();
            $this->audit->handle($project, $actor, 'budget_event', $event->id, $action, $before, $this->snapshot($event));

            return $event;
        }, 3);
    }

    public function delete(Project $project, User $actor, int $id): void
    {
        DB::transaction(function () use ($project, $actor, $id) {
            $project = $this->lockProject($project, $actor);
            $event = $project->budgetEvents()->lockForUpdate()->findOrFail($id);
            Gate::forUser($actor)->authorize('deleteBudgetEvent', [$project, $event]);
            $before = $this->snapshot($event);
            $tag = $event->tag()->lockForUpdate()->firstOrFail();
            $event->limits()->delete();
            $event->delete();
            // Una etiqueta elegida manualmente puede seguir sirviendo para otros registros.
            if (! $tag->movements()->exists() && ! $tag->plannedMovements()->exists() && ! $tag->recurrenceTemplates()->exists()
                && ! $project->tags()->where('merged_into_tag_id', $tag->id)->exists()) {
                $tag->delete();
            }
            $this->audit->handle($project, $actor, 'budget_event', $id, 'purged', $before);
        }, 3);
    }

    private function lockProject(Project $project, User $actor): Project
    {
        $project = Project::query()->lockForUpdate()->findOrFail($project->id);
        $project->memberships()->where('user_id', $actor->id)->sharedLock()->first();
        Gate::forUser($actor)->authorize('manageBudgetEvents', $project);

        return $project;
    }

    private function tagName(Project $project, string $name, Tag $tag): string
    {
        // Nunca apropiarse de una etiqueta que ya existía, incluso si está archivada.
        for ($number = 1; ; $number++) {
            $suffix = $number === 1 ? '' : ' ('.$number.')';
            $candidate = rtrim(Str::substr($name, 0, 60 - strlen($suffix))).$suffix;
            if (! $project->tags()->where('name_normalized', Str::lower($candidate))
                ->when($tag->exists, fn ($query) => $query->whereKeyNot($tag->id))->exists()) {
                return $candidate;
            }
        }
    }

    private function syncLimits(Project $project, BudgetEvent $event, array $limits): void
    {
        $existing = $event->limits()->lockForUpdate()->get()->keyBy('category_id');
        $categories = $project->categories()->whereNull('parent_id')->where('type', CategoryType::Expense)
            ->whereIn('id', array_keys($limits))->sharedLock()->get()->keyBy('id');

        foreach ($limits as $id => $amount) {
            $category = $categories->get($id);
            $current = $existing->get($id);
            if (! $category || ($category->isArchived() && $amount && $current?->limit_cents !== $amount)) {
                throw ValidationException::withMessages(['limits' => 'Elige categorías principales de gasto activas en este proyecto.']);
            }
            if ($amount === 0) {
                $current?->delete();
            } elseif ($current) {
                $current->update(['limit_cents' => $amount]);
            } else {
                $event->limits()->create(['category_id' => $id, 'project_id' => $project->id, 'limit_cents' => $amount]);
            }
        }
    }

    private function snapshot(BudgetEvent $event): array
    {
        return [
            ...$event->only(['name', 'icon', 'color', 'limit_cents', 'tag_id', 'fund_id']),
            'starts_on' => $event->starts_on->toDateString(), 'ends_on' => $event->ends_on->toDateString(),
            'finished' => (bool) $event->finished_at, 'archived' => (bool) $event->archived_at,
            'limits' => $event->limits()->pluck('limit_cents', 'category_id')->all(),
        ];
    }
}
