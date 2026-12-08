<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Models\Category;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ReorderCategories
{
    /**
     * @param  array<string, list<string>>  $original
     * @param  array<string, list<string>>  $order
     */
    public function save(Project $project, User $actor, array $original, array $order): void
    {
        $this->apply($project, $actor, function (array $current) use ($original, $order): array {
            ksort($original);
            ksort($order);
            abort_if($original !== $current, 409, 'El catálogo ha cambiado. Recarga la página y revisa el nuevo orden antes de volver a guardar.');

            if (array_keys($order) !== array_keys($current)) {
                $this->invalidOrder();
            }

            foreach ($order as $key => $ids) {
                if (! is_array($ids) || ! array_is_list($ids) || array_filter($ids, 'is_string') !== $ids) {
                    $this->invalidOrder();
                }

                $expected = $current[$key];
                sort($ids, SORT_STRING);
                sort($expected, SORT_STRING);
                if ($ids !== $expected) {
                    $this->invalidOrder();
                }
            }

            return $order;
        });
    }

    // Alternativa sin JavaScript. Comparte las restricciones y el bloqueo del guardado conjunto.
    public function move(Project $project, User $actor, Category $category, string $direction): void
    {
        $this->apply($project, $actor, function (array $current) use ($category, $direction): array {
            $key = $category->orderGroup();
            $index = array_search((string) $category->id, $current[$key] ?? [], true);
            if ($index === false) {
                $this->invalidOrder();
            }

            $target = $index + ($direction === 'up' ? -1 : 1);
            if (isset($current[$key][$target])) {
                [$current[$key][$index], $current[$key][$target]] = [$current[$key][$target], $current[$key][$index]];
            }

            return $current;
        });
    }

    private function apply(Project $project, User $actor, callable $propose): void
    {
        DB::transaction(function () use ($project, $actor, $propose): void {
            $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
            Gate::forUser($actor)->authorize('manageCategories', $locked);

            $categories = $locked->categories()
                ->orderBy('position')->orderBy('name')->orderBy('id')
                ->lockForUpdate()->get()->keyBy('id');

            $current = [];
            foreach ($categories as $category) {
                $parent = $categories->get($category->parent_id);
                if ($category->isArchived() || (! $category->isMain() && (! $parent || $parent->isArchived()))) {
                    continue;
                }

                $current[$category->orderGroup()][] = (string) $category->id;
            }
            ksort($current);

            foreach ($propose($current) as $key => $ids) {
                if ($ids === $current[$key]) {
                    continue;
                }

                // Reutilizar los huecos activos conserva la posición de las archivadas al reactivarlas.
                $positions = array_map(fn (string $id): int => $categories[$id]->position, $current[$key]);
                $ties = count(array_unique($positions)) !== count($positions);
                foreach ($ids as $index => $id) {
                    $position = $ties ? ($index + 1) * 10 : $positions[$index];
                    if ($categories[$id]->position !== $position) {
                        $categories[$id]->update(['position' => $position, 'updated_by_user_id' => $actor->id]);
                    }
                }
            }
        }, 3);
    }

    private function invalidOrder(): never
    {
        throw ValidationException::withMessages([
            'order' => 'Cada lista debe contener sus categorías activas una sola vez, sin cambiar de tipo ni de categoría principal.',
        ]);
    }
}
