<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Reports\Statistics\BuildMoneyFlow;
use App\Actions\Reports\Statistics\StatisticsMonth;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MoneyFlowController extends Controller
{
    public function __invoke(Request $request, Project $project, BuildMoneyFlow $flow): View
    {
        $this->authorize('view', $project);
        $today = CarbonImmutable::today('Europe/Madrid');
        $input = $request->validate([
            'month' => ['bail', 'date_format:Y-m', 'after_or_equal:1900-01', 'before_or_equal:'.$today->format('Y-m')],
            'day' => 'nullable|integer|between:1,31',
            'selection' => 'sometimes|in:custom',
            'accounts' => 'required_if:selection,custom|list|min:1',
            'accounts.*' => 'integer|min:1|distinct',
            'group' => ['sometimes', 'string', Rule::in(array_keys(BuildMoneyFlow::GROUPS))],
            'page' => 'sometimes|integer|between:1,100000',
        ], [
            'month.*' => 'Elige un mes entre enero de 1900 y el actual.',
            'day.*' => 'El día de corte debe estar entre 1 y 31.',
            'accounts.*' => 'Elige al menos una cuenta válida del proyecto.',
            'group.*' => 'Elige una fila del desglose.',
        ]);
        $month = isset($input['month']) ? CarbonImmutable::createFromFormat('!Y-m', $input['month'], 'Europe/Madrid') : $today->startOfMonth();
        $period = StatisticsMonth::through($month, (int) ($input['day'] ?? 31));

        return view('reports.money-flow', [
            'project' => $project, 'filters' => [], 'month' => $month, 'today' => $today,
            ...$flow->handle($project, $request->user(), $period, $input),
        ]);
    }
}
