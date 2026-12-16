<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Movements\MovementFilters;
use App\Actions\Movements\PersonalMovementItem;
use App\Actions\Movements\PersonalMovementItems;
use App\Enums\PersonalMovementKind as Kind;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MovementFilterController extends Controller
{
    public function __construct(
        private readonly PersonalMovementItems $items,
        private readonly MovementFilters $filters,
    ) {}

    public function create(Request $request, Project $project): View
    {
        return $this->editor($project, $this->filters->fromQuery($project, $request->query()));
    }

    public function edit(Request $request, Project $project, int $filter): View
    {
        $item = $this->items->find($project, $request->user(), Kind::Filter, $filter);
        try {
            $this->filters->validate($project, $item->payload);
        } catch (ValidationException $error) {
            return $this->editor($project, $item->payload, $item, $error->errors());
        }

        return $this->editor($project, $item->payload, $item);
    }

    public function apply(Request $request, Project $project, int $filter): RedirectResponse|View
    {
        $item = $this->items->find($project, $request->user(), Kind::Filter, $filter);
        try {
            $this->filters->validate($project, $item->payload);
        } catch (ValidationException) {
            if ($request->user()->can('manageMovementFilters', $project)) {
                return to_route('movements.filters.edit', [$project, $filter]);
            }

            return view('movements.filters.unavailable', compact('project', 'item'));
        }

        return $this->results($project, $item, 'aplicado');
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:120']]);
        $item = $this->items->create($project, $request->user(), Kind::Filter,
            $this->filters->criteria($project, $request->all()), $request->input('name'));

        return $this->results($project, $item, 'guardado');
    }

    public function update(Request $request, Project $project, int $filter): RedirectResponse
    {
        $item = $this->items->find($project, $request->user(), Kind::Filter, $filter);
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'intent' => ['required', Rule::in(['update', 'copy'])],
            'name' => ['required', 'string', 'max:120'],
        ]);
        if ($data['intent'] === 'copy') {
            if ($data['name'] === $item->name) {
                throw ValidationException::withMessages(['name' => 'Escribe otro nombre para guardar una copia.']);
            }

            return $this->store($request, $project);
        }

        $item = $this->items->update($project, $request->user(), Kind::Filter, $filter, (int) $data['revision'],
            $this->filters->criteria($project, $request->all()), $data['name']);

        return $this->results($project, $item, 'actualizado');
    }

    public function destroy(Request $request, Project $project, int $filter): RedirectResponse
    {
        $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $this->items->delete($project, $request->user(), Kind::Filter, $filter, $request->integer('revision'));

        return back()->with('status', 'Filtro eliminado. Los movimientos se conservan.');
    }

    private function results(Project $project, PersonalMovementItem $item, string $action): RedirectResponse
    {
        // La URL de resultados es fija e independiente del filtro privado y de su revisión.
        return to_route('movements.index', ['project' => $project] + $this->filters->resolve($item->payload))
            ->with('status', "Filtro «{$item->name}» {$action}.");
    }

    private function editor(Project $project, array $values, ?PersonalMovementItem $item = null, array $issues = []): View
    {
        return view('movements.filters.form', [
            ...$this->filters->options($project),
            'project' => $project,
            'item' => $item,
            'periods' => MovementFilters::PERIODS,
            'previews' => $this->filters->previews(),
            'values' => $values,
            'issues' => $issues,
        ]);
    }
}
