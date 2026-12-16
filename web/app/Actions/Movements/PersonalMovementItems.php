<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Enums\PersonalMovementKind as Kind;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class PersonalMovementItems
{
    public function __construct(private PersonalMovementInput $input) {}

    public function count(Project $project, User $actor, Kind $kind): int
    {
        return $this->owned($project, $actor, $kind)->count();
    }

    /** @return Collection<int, PersonalMovementItem> */
    public function list(Project $project, User $actor, Kind $kind): Collection
    {
        return $this->owned($project, $actor, $kind)
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->get()->map(fn ($row) => PersonalMovementItem::fromRow($row));
    }

    public function find(Project $project, User $actor, Kind $kind, int $id): PersonalMovementItem
    {
        return $this->item($this->owned($project, $actor, $kind)->where('id', $id));
    }

    public function create(Project $project, User $actor, Kind $kind, array $payload, ?string $name = null): PersonalMovementItem
    {
        return DB::transaction(function () use ($project, $actor, $kind, $payload, $name) {
            $items = $this->owned($project, $actor, $kind, writing: true);
            $id = $items->insertGetId([
                'project_id' => $project->id,
                'user_id' => $actor->id,
                'created_at' => now(),
                ...$this->input->attributes($project, $kind, $payload, $name),
            ]);

            return $this->item($items->where('id', $id));
        });
    }

    public function update(Project $project, User $actor, Kind $kind, int $id, int $revision, array $payload, ?string $name = null): PersonalMovementItem
    {
        return DB::transaction(function () use ($project, $actor, $kind, $id, $revision, $payload, $name) {
            $items = $this->current($project, $actor, $kind, $id, $revision);
            $items->update([
                ...$this->input->attributes($project, $kind, $payload, $name),
                'revision' => $revision + 1,
            ]);

            return $this->item($items);
        });
    }

    public function delete(Project $project, User $actor, Kind $kind, int $id, int $revision): void
    {
        DB::transaction(fn () => $this->current($project, $actor, $kind, $id, $revision)->delete());
    }

    private function owned(Project $project, User $actor, Kind $kind, bool $writing = false): Builder
    {
        // El mismo orden de bloqueo que al cambiar miembros o archivar un proyecto.
        $current = Project::query()->when($writing, fn ($query) => $query->lockForUpdate())->findOrFail($project->id);
        $ability = ! $writing && $kind === Kind::Filter ? 'view' : $kind->manageAbility();
        Gate::forUser($actor)->authorize($ability, $current);

        return DB::table($kind->value)->where('project_id', $current->id)->where('user_id', $actor->id);
    }

    private function current(Project $project, User $actor, Kind $kind, int $id, int $revision): Builder
    {
        $row = $this->owned($project, $actor, $kind, writing: true)->where('id', $id)->lockForUpdate();
        $stored = (clone $row)->value('revision');
        if ($stored === null) {
            throw new ModelNotFoundException;
        }
        if ($stored !== $revision) {
            throw ValidationException::withMessages([
                'revision' => 'Hay cambios más recientes. Vuelve a abrir el elemento antes de continuar.',
            ]);
        }

        return $row;
    }

    private function item(Builder $items): PersonalMovementItem
    {
        $row = $items->first();
        if (! $row) {
            throw new ModelNotFoundException;
        }

        return PersonalMovementItem::fromRow($row);
    }
}
