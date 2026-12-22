<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Reports\Statistics\BuildIndicatorTimeline;
use App\Actions\Reports\Statistics\IndicatorPeriod;
use App\Actions\Reports\Statistics\ReportEntries;
use App\Actions\Reports\Statistics\StatisticsPreferences;
use App\Enums\CategoryType;
use App\Enums\FinancialAccountType;
use App\Enums\FinancialIndicator;
use App\Enums\MovementType;
use App\Models\Project;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class IndicatorController extends Controller
{
    public function index(Request $request, Project $project, IndicatorPeriod $period, BuildIndicatorTimeline $timeline, ReportEntries $entries): View
    {
        $this->authorize('view', $project);
        $window = $period->resolve($request->query());
        $sources = $window['indicator']->sources();
        $input = $request->validate([
            'source' => ['sometimes', 'string', Rule::in($window['indicator'] === FinancialIndicator::BudgetUsed ? [] : array_keys($sources))],
            'page' => ['sometimes', 'integer', 'between:1,100000'],
        ], ['source.*' => 'Este desglose no corresponde al indicador elegido.']);

        return DB::transaction(function () use ($request, $project, $window, $timeline, $entries, $input, $sources) {
            $data = $timeline->handle($project, $request->user(), $window['first'], $window['last']);
            $current = $data['timeline'][$window['active']];
            $source = $input['source'] ?? null;
            $operations = $source && $current['known']
                ? $entries->page($project, $current['report'], [], $source, null, null, $data['settings'])
                    ?->appends($window['query'] + ['source' => $source])
                : null;

            return view('reports.indicators', [
                'project' => $project, 'filters' => [], 'sources' => $sources, 'source' => $source,
                'current' => $current, 'entries' => $operations, 'ranges' => IndicatorPeriod::RANGES,
                'indicators' => FinancialIndicator::cases(),
                'fixedCategories' => $project->categories()->where('type', CategoryType::Expense)->whereNull('parent_id')
                    ->with('children')->orderByRaw('archived_at is not null')->orderBy('position')->get(),
                'series' => $project->recurrenceTemplates()->where('type', MovementType::Expense)->orderBy('concept')->get(),
                'accounts' => $project->financialAccounts()->whereNull('archived_at')
                    ->whereIn('type', [FinancialAccountType::Checking, FinancialAccountType::Savings, FinancialAccountType::Cash])
                    ->orderBy('position')->get(),
                ...$window, ...$data,
            ]);
        });
    }

    public function update(Request $request, Project $project, IndicatorPeriod $period, StatisticsPreferences $preferences): RedirectResponse
    {
        $this->authorize('view', $project);
        $window = $period->resolve($request->query());
        $ids = ['integer', 'min:1', 'distinct'];
        $input = $request->validate([
            'user_id' => 'prohibited', 'project_id' => 'prohibited',
            'targets' => ['present', 'array:'.implode(',', array_column(FinancialIndicator::cases(), 'value'))],
            'targets.*' => 'required|array:direction,value',
            'targets.*.direction' => 'required|in:min,max',
            'targets.*.value' => 'present|nullable|string|max:22',
            'fixed_category_ids' => 'sometimes|list', 'fixed_category_ids.*' => $ids,
            'fixed_recurrence_ids' => 'sometimes|list', 'fixed_recurrence_ids.*' => $ids,
            'liquidity' => 'required|in:automatic,manual',
            'liquid_account_ids' => 'sometimes|list', 'liquid_account_ids.*' => $ids,
        ], [
            'targets.*.direction.*' => 'Elige mínimo o máximo para cada objetivo.',
            'targets.*.value.*' => 'Revisa el valor del objetivo.',
            'liquidity.*' => 'Elige cómo seleccionar las cuentas líquidas.',
        ]);

        $targets = [];
        foreach ($input['targets'] as $name => $target) {
            $value = $target['value'];
            if ($value === null) {
                continue;
            }
            $indicator = FinancialIndicator::from($name);
            $days = $indicator === FinancialIndicator::DaysWithoutSpending;
            if (! preg_match($days ? '/^\d{1,2}$/D' : '/^-?(?:\d{1,13}(?:[,.]\d{1,2})?|\d{1,3}(?:\.\d{3}){1,3}(?:,\d{1,2})?)$/D', $value)) {
                throw ValidationException::withMessages(['targets.'.$name.'.value' => $indicator->label().'. '.($days
                    ? 'Escribe un número entero de días.' : 'Usa un número con hasta dos decimales.')]);
            }
            $amount = $days ? (int) $value : Money::toCents($value);
            if (! $indicator->validTarget($amount)) {
                throw ValidationException::withMessages(['targets.'.$name.'.value' => $indicator->label().'. '.($days
                    ? 'Elige entre 0 y 31 días.' : 'El objetivo no puede ser negativo.')]);
            }
            $targets[$name] = ['direction' => $target['direction'], 'value' => $amount];
        }

        $list = fn ($key) => array_map('intval', $input[$key] ?? []);
        $preferences->save($project, $request->user(), [
            'targets' => $targets, 'fixed_category_ids' => $list('fixed_category_ids'),
            'fixed_recurrence_ids' => $list('fixed_recurrence_ids'),
            'liquid_account_ids' => $input['liquidity'] === 'automatic' ? null : $list('liquid_account_ids'),
        ]);

        return redirect()->route('reports.indicators', ['project' => $project, ...$window['query']])
            ->with('status', 'Tus preferencias de indicadores se han guardado en este proyecto.');
    }
}
