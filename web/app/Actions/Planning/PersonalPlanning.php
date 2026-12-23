<?php

declare(strict_types=1);

namespace App\Actions\Planning;

use App\Models\DashboardPreference;
use App\Models\FinancialScenario;
use App\Models\Project;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PersonalPlanning
{
    public function layout(Project $project, User $viewer): array
    {
        Gate::forUser($viewer)->authorize('view', $project);
        $stored = DashboardPreference::query()->where($this->owner($project, $viewer))->first();

        return $stored?->only(['blocks', 'indicators']) ?? DashboardLayout::defaults();
    }

    public function saveLayout(Project $project, User $viewer, array $layout, ?string $revision = null): void
    {
        $this->write($project, $viewer, function (Project $current) use ($viewer, $layout, $revision) {
            if ($revision !== null && $revision !== DashboardLayout::revision($this->layout($current, $viewer))) {
                throw ValidationException::withMessages([
                    'revision' => 'Tu resumen ha cambiado en otra pestaña. Revisa la distribución actual antes de volver a guardar.',
                ]);
            }
            DashboardLayout::validate($layout);
            $owner = $this->owner($current, $viewer);
            if ($layout == DashboardLayout::defaults()) {
                DashboardPreference::query()->where($owner)->delete();

                return;
            }

            DashboardPreference::query()->updateOrCreate($owner, $layout);
        });
    }

    /** @return Collection<int, FinancialScenario> */
    public function scenarios(Project $project, User $viewer): Collection
    {
        Gate::forUser($viewer)->authorize('view', $project);

        return $this->ownedScenarios($project, $viewer)->latest('updated_at')->orderByDesc('id')->get();
    }

    /** La situación real se calcula aparte y no ocupa una de las tres plazas. */
    public function forComparison(Project $project, User $viewer, array $ids): Collection
    {
        Gate::forUser($viewer)->authorize('view', $project);
        Validator::make(['ids' => $ids], [
            'ids' => 'required|array|list|max:3',
            'ids.*' => 'required|integer:strict|min:1|distinct',
        ])->validate();

        return $this->ownedScenarios($project, $viewer)->findOrFail($ids)
            ->sortBy(fn ($scenario) => array_search($scenario->id, $ids, true))->values();
    }

    public function saveScenario(Project $project, User $viewer, array $input, ?int $id = null): FinancialScenario
    {
        return $this->write($project, $viewer, function (Project $current) use ($viewer, $id, $input) {
            $scenario = $id === null ? new FinancialScenario : $this->ownedScenarios($current, $viewer)->findOrFail($id);
            $scenario->project_id = $current->id;
            $scenario->user_id = $viewer->id;
            $scenario->fill(ScenarioDefinition::validated($current, $input))->save();

            return $scenario;
        });
    }

    public function duplicateScenario(Project $project, User $viewer, int $id, string $name): FinancialScenario
    {
        return $this->write($project, $viewer, function (Project $current) use ($viewer, $id, $name) {
            $original = $this->ownedScenarios($current, $viewer)->findOrFail($id);
            Validator::make(['name' => $name], ['name' => 'required|string|max:100'])->validate();
            $copy = $original->replicate();
            $copy->name = trim($name);
            $copy->save();

            return $copy;
        });
    }

    public function deleteScenario(Project $project, User $viewer, int $id): void
    {
        $this->write($project, $viewer, fn (Project $current) => $this->ownedScenarios($current, $viewer)->findOrFail($id)->delete());
    }

    private function owner(Project $project, User $viewer): array
    {
        return ['project_id' => $project->id, 'user_id' => $viewer->id];
    }

    private function ownedScenarios(Project $project, User $viewer): Builder
    {
        return FinancialScenario::query()->where($this->owner($project, $viewer));
    }

    /** Mismo bloqueo que al archivar el proyecto o retirar a un miembro. */
    private function write(Project $project, User $viewer, Closure $operation): mixed
    {
        return DB::transaction(function () use ($project, $viewer, $operation) {
            $current = Project::query()->lockForUpdate()->findOrFail($project->id);
            Gate::forUser($viewer)->authorize('managePersonalPlanning', $current);

            return $operation($current);
        }, 3);
    }
}
