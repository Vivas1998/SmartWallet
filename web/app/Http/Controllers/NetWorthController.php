<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Advances\AdvanceBalances;
use App\Actions\Reports\BuildNetWorth;
use App\Actions\Reports\BuildNetWorthEvolution;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class NetWorthController extends Controller
{
    public function __invoke(Request $request, Project $project, BuildNetWorth $calculator): View
    {
        $this->authorize('view', $project);
        $request->validate(['archived' => ['sometimes', 'boolean']]);

        return view('projects.net-worth', [
            'project' => $project,
            'worth' => $calculator->handle($project, $request->boolean('archived'), $request->user()),
        ]);
    }

    public function history(Request $request, Project $project, BuildNetWorthEvolution $evolution): View
    {
        $this->authorize('view', $project);
        $today = CarbonImmutable::today($project->timezone ?: 'Europe/Madrid');
        $date = ['date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.$today->toDateString()];
        $input = $request->validate([
            'from' => ['bail', 'required_with:through', ...$date],
            'through' => ['bail', 'required_with:from', ...$date, 'after_or_equal:from'],
            'date' => ['bail', 'sometimes', ...$date],
            'frequency' => ['sometimes', Rule::in(array_keys(BuildNetWorthEvolution::FREQUENCIES))],
            'archived' => ['sometimes', 'boolean'],
        ], [
            'required_with' => 'Indica el inicio y el fin del intervalo.',
            'date_format' => 'Revisa el formato de las fechas.',
            'before_or_equal' => 'Solo puedes consultar cierres hasta hoy.',
            'after_or_equal' => 'Revisa el orden de las fechas. El primer año admitido es 1900.',
            'frequency.*' => 'Elige una frecuencia válida.',
            'archived.*' => 'Revisa la opción de cuentas archivadas.',
        ]);
        $presets = [
            '30 días' => $today->subDays(29),
            '12 meses' => $today->startOfMonth()->subMonths(11),
            '5 años' => $today->startOfYear()->subYears(4),
        ];
        $from = isset($input['from']) ? CarbonImmutable::parse($input['from'], $today->timezone) : $presets['12 meses'];
        $through = isset($input['through']) ? CarbonImmutable::parse($input['through'], $today->timezone) : $today;
        $archived = $request->boolean('archived');
        $query = [
            'from' => $from->toDateString(),
            'through' => $through->toDateString(),
            'frequency' => $input['frequency'] ?? 'auto',
            ...($archived ? ['archived' => 1] : []),
        ];

        return view('projects.net-worth-history', [
            'project' => $project,
            'today' => $today,
            'presets' => $presets,
            'query' => $query,
            'frequencies' => BuildNetWorthEvolution::FREQUENCIES,
            ...$evolution->handle($project, $request->user(), $from, $through, $query['frequency'], $archived, $input['date'] ?? null),
        ]);
    }

    public function advances(Request $request, Project $project, AdvanceBalances $balances): RedirectResponse
    {
        $this->authorize('view', $project);
        $request->validate(['include_advances' => ['required', 'boolean'], 'archived' => ['sometimes', 'boolean']]);
        $balances->setNetWorthPreference($project, $request->user(), $request->boolean('include_advances'));

        return to_route('net-worth.show', $request->boolean('archived') ? [$project, 'archived' => 1] : [$project])
            ->with('status', 'Preferencia de patrimonio guardada solo para ti en este proyecto.');
    }
}
