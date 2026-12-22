<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Reports\BuildFinancialReport;
use App\Actions\Reports\Statistics\AnalyzeSpending;
use App\Actions\Reports\Statistics\BuildPeriodComparison;
use App\Actions\Reports\Statistics\BuildReportDetail;
use App\Actions\Reports\Statistics\ComparisonPeriods;
use App\Actions\Reports\Statistics\IndicatorPeriod;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function monthly(Request $request, Project $project, BuildFinancialReport $reports, BuildPeriodComparison $comparison): View
    {
        $this->authorize('view', $project);
        $validated = $this->validatedFilters($request, ['month' => ['nullable', 'date_format:Y-m', 'after_or_equal:1900-01', 'before_or_equal:2199-12']]);
        $month = CarbonImmutable::createFromFormat('Y-m-d', ($validated['month'] ?? now('Europe/Madrid')->format('Y-m')).'-01', 'Europe/Madrid');
        $filters = $this->filters($validated);

        $report = $reports->month($project, $month, $filters);

        return view('reports.monthly', [
            ...$this->viewData($project, $filters),
            'month' => $month,
            'report' => $report,
            'advanceDetails' => $reports->advanceDetails($project, $report, $filters),
            'cards' => $comparison->monthlyCards($project, $request->user(), $report, $filters),
        ]);
    }

    public function annual(Request $request, Project $project, BuildFinancialReport $reports, BuildPeriodComparison $comparison): View
    {
        $this->authorize('view', $project);
        $validated = $this->validatedFilters($request, ['year' => ['nullable', 'integer', 'between:1900,2199']]);
        $year = (int) ($validated['year'] ?? now('Europe/Madrid')->year);
        $filters = $this->filters($validated);

        $report = $reports->year($project, $year, $filters);

        return view('reports.annual', [
            ...$this->viewData($project, $filters),
            'year' => $year,
            'historyStart' => $comparison->historyStart($project),
            'report' => $report,
            'advanceDetails' => $reports->advanceDetails($project, $report, $filters),
        ]);
    }

    public function compare(Request $request, Project $project, ComparisonPeriods $periods, BuildPeriodComparison $comparison, AnalyzeSpending $spending): View
    {
        $this->authorize('view', $project);
        $analysis = $request->routeIs('reports.spending');
        $data = $this->comparisonData($request, $project, $periods, $comparison, $analysis);
        $data += $this->viewData($project, $data['filters']);
        if (! $analysis) {
            return view('reports.compare', $data);
        }

        $choices = $data['comparisons']->reject(fn ($item) => $item['reference']);
        $selectedIndex = $request->integer('focus', $choices->keys()->first());
        if (! $choices->has($selectedIndex)) {
            $selectedIndex = $choices->keys()->first();
        }
        $selected = $choices[$selectedIndex];
        $references = $data['averageCount'] ? $data['samples'] : collect([$data['reference']]);
        $names = $project->categories()->whereNotNull('parent_id')->pluck('name', 'id');

        return view('reports.spending', [
            ...$data,
            'choices' => $choices,
            'selected' => $selected,
            'selectedIndex' => $selectedIndex,
            'analysis' => $spending->handle($selected, $references, $names),
        ]);
    }

    public function detail(Request $request, Project $project, ComparisonPeriods $periods, BuildPeriodComparison $comparison, BuildReportDetail $detail, IndicatorPeriod $indicators): View
    {
        $this->authorize('view', $project);
        $input = $request->validate([
            'source' => ['required', Rule::in(['spending', 'compare', 'indicators'])],
            'origin' => ['exclude_unless:source,indicators', 'required', 'array'],
            'metric' => ['required', Rule::in(array_keys(BuildReportDetail::METRICS))],
            'item' => ['required', 'integer', 'between:0,4'],
            'sample' => ['sometimes', 'integer', 'between:0,5'],
            'group' => ['sometimes', 'integer', 'min:0'],
            'child' => ['sometimes', 'integer', 'min:0'],
            'page' => ['sometimes', 'integer', 'between:1,100000'],
        ]);

        if ($input['source'] === 'indicators') {
            $input['origin'] = $indicators->resolve($input['origin'])['query'];
        }

        return DB::transaction(function () use ($request, $project, $periods, $comparison, $detail, $input) {
            $data = $this->comparisonData($request, $project, $periods, $comparison, $input['source'] === 'spending');
            if ($request->has('focus')) {
                $data['periodQuery']['focus'] = $request->integer('focus');
            }

            return view('reports.detail', $detail->handle($project, $data, $input));
        });
    }

    private function comparisonData(Request $request, Project $project, ComparisonPeriods $periods, BuildPeriodComparison $comparison, bool $analysis): array
    {
        $today = CarbonImmutable::today('Europe/Madrid');
        $month = ['bail', 'nullable', 'date_format:Y-m', 'after_or_equal:1900-01', 'before_or_equal:'.$today->format('Y-m')];
        $date = ['bail', 'required_if:mode,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.$today->toDateString()];
        $validated = $this->validatedFilters($request, [
            'mode' => ['nullable', Rule::in(array_keys(ComparisonPeriods::MODES))],
            'focus' => ['nullable', 'integer', 'between:0,4'],
            'periods' => ['nullable', 'array', 'max:5'],
            'periods.*' => ['nullable', 'string', 'max:7'],
            'month' => $month,
            'reference_month' => $month,
            'day' => ['nullable', 'integer', 'between:1,31'],
            'from' => $date,
            'to' => [...$date, 'after_or_equal:from'],
            'reference_from' => $date,
            'reference_to' => [...$date, 'after_or_equal:reference_from'],
        ]);
        $filters = $this->filters($validated);
        $plan = $periods->resolve($validated) + ['actualOnly' => $analysis];
        $comparisonData = $comparison->handle($project, $request->user(), $plan, $filters);
        unset($validated['focus']);
        $query = array_filter($validated, fn ($value) => $value !== null);
        $fixedDates = match ($plan['mode']) {
            'months', 'years' => ['periods' => $plan['periods']->all()],
            'custom' => [],
            default => ['month' => $plan['month']->format('Y-m'), 'day' => $plan['intervals'][0]->end->day],
        };

        return [
            'filters' => $filters,
            ...$plan,
            ...$comparisonData,
            'periodQuery' => $query,
            'detailQuery' => $query + $fixedDates + ['mode' => $plan['mode']],
            'modes' => ComparisonPeriods::MODES,
            'columns' => BuildPeriodComparison::COLUMNS,
        ];
    }

    /** @param array<string, mixed> $extra @return array<string, mixed> */
    private function validatedFilters(Request $request, array $extra): array
    {
        $project = $request->route('project');

        return $request->validate([
            'account' => ['bail', 'nullable', 'integer', Rule::exists('financial_accounts', 'id')->where('project_id', $project->id)],
            'category' => ['bail', 'nullable', 'integer', Rule::exists('categories', 'id')->where('project_id', $project->id)->whereNull('parent_id')],
            'member' => ['bail', 'nullable', 'integer', Rule::exists('project_members', 'user_id')->where('project_id', $project->id)->whereNull('removed_at')],
            'tag' => ['bail', 'nullable', 'integer', Rule::exists('tags', 'id')->where('project_id', $project->id)],
            'fund' => ['bail', 'nullable', 'integer', Rule::exists('budget_funds', 'id')->where('project_id', $project->id)],
            'event' => ['bail', 'nullable', 'integer', Rule::exists('budget_events', 'id')->where('project_id', $project->id)],
            ...$extra,
        ], [
            'mode.*' => 'Elige un tipo de comparación válido.',
            'periods.*' => 'Puedes elegir hasta cinco periodos válidos.',
            'day.*' => 'El día de corte debe estar entre 1 y 31.',
            'month.*' => $request->routeIs('reports.monthly') ? 'Elige un mes entre 1900 y 2199.' : 'Elige un mes válido hasta el mes actual.',
            'reference_month.*' => 'Elige un mes de referencia válido hasta el mes actual.',
            'required_if' => 'Completa las cuatro fechas de la comparación.',
            'before_or_equal' => 'El intervalo no puede incluir días futuros.',
            'after_or_equal' => 'El fin de cada intervalo debe ser igual o posterior al inicio.',
            'date_format' => 'Revisa las fechas de los periodos elegidos.',
            'exists' => 'Alguno de los filtros ya no está disponible en este proyecto.',
        ]);
    }

    /** @param array<string, mixed> $validated @return array<string, int|null> */
    private function filters(array $validated): array
    {
        return collect(['account', 'category', 'member', 'tag', 'fund', 'event'])->mapWithKeys(fn (string $key): array => [$key => isset($validated[$key]) ? (int) $validated[$key] : null])->all();
    }

    /** @param array<string, int|null> $filters @return array<string, mixed> */
    private function viewData(Project $project, array $filters): array
    {
        return [
            'project' => $project,
            'filters' => $filters,
            'accounts' => $project->financialAccounts()->orderByRaw('archived_at is not null')->orderBy('position')->get(),
            'categories' => $project->categories()->whereNull('parent_id')->orderByRaw('archived_at is not null')->orderBy('position')->get(),
            'members' => $project->activeMembers()->orderBy('name')->get(),
            'budgetFunds' => $project->budgetFunds()->orderByRaw('archived_at is not null')->orderBy('name')->get(),
            'budgetEvents' => $project->budgetEvents()->orderByRaw('archived_at is not null')->latest('starts_on')->get(),
            'tags' => $project->tags()->orderByRaw('archived_at is not null')->orderBy('name')->get(),
        ];
    }
}
