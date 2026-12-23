<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Planning\BuildScenarioProjection;
use App\Actions\Planning\PersonalPlanning;
use App\Http\Requests\ScenarioRequest;
use App\Models\FinancialScenario;
use App\Models\Project;
use App\Support\ScenarioForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SimulatorController extends Controller
{
    public function __construct(
        private readonly PersonalPlanning $planning,
        private readonly BuildScenarioProjection $projection,
    ) {}

    public function index(Project $project, Request $request): View
    {
        $scenarios = $this->planning->scenarios($project, $request->user());

        return view('simulator.index', compact('project', 'scenarios'));
    }

    public function create(Project $project, Request $request): View
    {
        $this->authorize('managePersonalPlanning', $project);

        return $this->editor($project, $request);
    }

    public function edit(Project $project, int $scenario, Request $request): View
    {
        $this->authorize('managePersonalPlanning', $project);
        $saved = $this->planning->forComparison($project, $request->user(), [$scenario])->first();

        return $this->editor($project, $request, $saved);
    }

    public function save(Project $project, ScenarioRequest $request, ?int $scenario = null): View|RedirectResponse
    {
        $user = $request->user();
        $saved = $scenario === null ? null : $this->planning->forComparison($project, $user, [$scenario])->first();
        $input = $request->definition();
        $preview = $this->projection->preview($project, $user, $input);
        if ($request->validated('intent') === 'preview') {
            return $this->editor($project, $request, $saved, $preview);
        }

        $plan = $this->planning->saveScenario($project, $user, $input, $scenario);

        return to_route('simulator.show', [$project, $plan])->with('status', 'Escenario guardado. Solo tú puedes verlo.');
    }

    public function show(Project $project, int $scenario, Request $request): View
    {
        $results = $this->projection->handle($project, $request->user(), [$scenario]);

        return view('simulator.results', compact('project', 'results'));
    }

    public function compare(Project $project, Request $request): View
    {
        $this->authorize('view', $project);
        $selection = $request->validate([
            'ids' => 'required|array|list|min:1|max:3',
            'ids.*' => 'required|integer|min:1|distinct',
        ], ['ids.*' => 'Selecciona entre uno y tres escenarios distintos.']);

        $results = $this->projection->handle($project, $request->user(), array_map('intval', $selection['ids']));

        return view('simulator.results', compact('project', 'results'));
    }

    public function duplicate(Project $project, int $scenario, Request $request): RedirectResponse
    {
        $this->authorize('managePersonalPlanning', $project);
        $user = $request->user();
        $source = $this->planning->forComparison($project, $user, [$scenario])->first();
        $copy = $this->planning->duplicateScenario($project, $user, $scenario, mb_substr('Copia de '.$source->name, 0, 100));

        return to_route('simulator.edit', [$project, $copy])->with('status', 'Copia guardada. Puedes ajustar sus valores.');
    }

    public function destroy(Project $project, int $scenario, Request $request): RedirectResponse
    {
        $this->planning->deleteScenario($project, $request->user(), $scenario);

        return to_route('simulator.index', $project)->with('status', 'Escenario eliminado.');
    }

    private function editor(Project $project, Request $request, ?FinancialScenario $saved = null, ?array $preview = null): View
    {
        $loans = $project->loans()->where('remaining_cents', '>', 0)->whereNotNull('next_on')
            ->where('months', '>', 0)->orderBy('name')->pluck('name', 'id');
        $form = ScenarioForm::values($project, $saved, $preview ? $request->all() : $request->old());
        $results = $preview ? collect([$preview]) : collect();

        return view('simulator.editor', compact('project', 'saved', 'form', 'loans', 'results'));
    }
}
