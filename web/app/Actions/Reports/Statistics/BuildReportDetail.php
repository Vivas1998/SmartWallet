<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class BuildReportDetail
{
    public const METRICS = BuildPeriodComparison::COLUMNS + [
        'purchase_cents' => 'Compras',
        'ticket_cents' => 'Importe medio por compra',
        'count_hundredths' => 'Número de compras',
        'weekly_hundredths' => 'Compras por semana',
        'refund_cents' => 'Devoluciones',
        'other_cents' => 'Otros cargos',
    ];

    public function __construct(private AnalyzeSpending $spending, private ReportEntries $entries) {}

    /** Se calculan tanto las cifras como sus fuentes a partir del informe autorizado. */
    public function handle(Project $project, array $data, array $input): array
    {
        $stat = $input['metric'];
        $metric = in_array($stat, ['ticket_cents', 'count_hundredths', 'weekly_hundredths'], true) ? 'purchase_cents' : $stat;
        $group = isset($input['group']) ? (int) $input['group'] : null;
        $child = isset($input['child']) ? (int) $input['child'] : null;
        $index = (int) $input['item'];
        $analysis = $input['source'] === 'spending';
        abort_if(! $analysis && (! isset(BuildPeriodComparison::COLUMNS[$metric]) || $child !== null), 404);
        $items = $data['comparisons'];
        $item = $items->get($index);
        abort_unless($item && $item['known'] && (! $analysis || ! $item['planned']), 404);
        $scope = $this->scope($project, $data['filters'], $metric, $group, $child);

        $average = $data['averageCount'] && $item['reference'];
        $sources = $average ? $data['samples']->where('known', true) : collect([$item]);

        $values = $items->map(function ($report) use ($data, $metric, $stat, $group, $child, $analysis) {
            if (! $report['known'] || ($analysis && $report['planned'])) {
                return null;
            }
            $reports = $data['averageCount'] && $report['reference'] ? $data['samples'] : collect([$report]);

            return $metric === $stat ? $this->value($reports, $report, $metric, $group, $child)
                : $this->spending->scopeTotals($reports, $group, $child)[$stat];
        });
        $samples = $sources->map(fn ($report) => $this->value(collect([$report]), $report, $metric, $group, $child));
        $sample = (int) ($input['sample'] ?? $samples->filter()->keys()->first() ?? $sources->keys()->first());
        abort_unless($sources->has($sample), 404);
        $period = $sources[$sample];
        $purchases = $metric === 'purchase_cents';
        $choices = $items->reject(fn ($report) => $report['reference']);
        $focus = $item['reference'] ? ($data['periodQuery']['focus'] ?? $choices->keys()->first()) : $index;
        $selected = $choices->get($focus, $choices->first());
        if ($analysis && $choices->count() > 1) {
            $data['periodQuery']['focus'] = $choices->has($focus) ? $focus : $choices->keys()->first();
        }
        $references = $data['averageCount'] ? $data['samples'] : collect([$data['reference']]);
        $entries = $this->entries->page($project, $period, $data['filters'], $metric, $group, $child);
        $query = $data['periodQuery'] + $input;
        unset($query['page']);
        $entries?->appends($query);

        return [
            'title' => self::METRICS[$stat], 'stat' => $stat, 'metric' => $metric, 'scope' => $scope,
            'source' => $input['source'], 'project' => $project, 'query' => $query,
            'backQuery' => $input['origin'] ?? $data['periodQuery'], 'items' => $items, 'index' => $index,
            'values' => $values, 'average' => $average, 'sources' => $sources,
            'sample' => $sample, 'sampleValues' => $samples, 'period' => $period,
            'purchases' => $purchases ? $this->spending->scopeTotals($sources, $group, $child) : null,
            'change' => $analysis ? $this->spending->scopeChange($selected, $references, $group, $child) : null,
            'entries' => $entries,
            'limits' => $this->limits($period, $metric),
            'adjustments' => $this->adjustments($project, $period, $metric),
        ];
    }

    private function scope(Project $project, array $filters, string $metric, ?int $group, ?int $child): ?string
    {
        if ($group === null) {
            abort_if($child !== null, 404);

            return null;
        }
        abort_unless(in_array($metric, ['purchase_cents', 'expense_cents', 'refund_cents', 'other_cents'], true), 404);
        abort_if($filters['category'] !== null && $filters['category'] !== $group, 404);
        $name = $group ? $project->categories()->whereNull('parent_id')->findOrFail($group)->name : 'Sin categoría';
        if ($child === null) {
            return $name;
        }

        return $name.' / '.($child ? $project->categories()->where('parent_id', $group)->findOrFail($child)->name : 'Sin subcategoría');
    }

    private function value(Collection $reports, array $report, string $metric, ?int $group, ?int $child): int
    {
        if ($metric === 'expense_cents') {
            if ($group === null) {
                return $report[$metric];
            }
            if ($child === null) {
                return $report['categories']->first(fn ($row) => (int) $row['category_id'] === $group)['expense_cents'] ?? 0;
            }

            return $this->spending->scopeTotals($reports, $group, $child)['net_cents'] ?? 0;
        }

        if (in_array($metric, ['purchase_cents', 'refund_cents', 'other_cents'], true)) {
            return $this->spending->scopeTotals($reports, $group, $child)[$metric] ?? 0;
        }

        return $report[$metric];
    }

    private function limits(array $period, string $metric): array
    {
        if ($metric === 'budget_cents') {
            return $period['monthly_limits'];
        }
        if ($metric !== 'remaining_cents') {
            return [];
        }

        // El saldo anual solo usa los límites de los meses ya iniciados.
        return isset($period['months'])
            ? $period['months']->where('planned', false)->pluck('budget_cents', 'key')->all()
            : $period['monthly_limits'];
    }

    public function adjustments(Project $project, array $period, string $metric): Collection
    {
        if (! in_array($metric, ['consumed_cents', 'remaining_cents'], true)) {
            return collect();
        }
        $rows = $period['fund_activity']->where('effect', '!=', 'allocated_cents')->where('amount', '>', 0);
        $funds = DB::table('budget_fund_cycles as c')->join('budget_funds as f', 'f.id', '=', 'c.fund_id')
            ->where('f.project_id', $project->id)->whereIn('c.id', $rows->pluck('cycle_id')->unique())
            ->select('c.id', 'f.name', 'f.id as fund_id')->get()->keyBy('id');

        return $rows->map(function ($row) use ($funds, $metric) {
            $fund = $funds[$row->cycle_id];
            $sign = in_array($row->effect, ['covered_cents', 'released_cents'], true) ? -1 : 1;

            return [
                'period' => $row->period, 'name' => $fund->name, 'fund' => $fund->fund_id, 'cycle' => $row->cycle_id,
                'effect' => $row->effect,
                'amount' => (int) $row->amount * $sign * ($metric === 'remaining_cents' ? -1 : 1),
            ];
        })->sortByDesc('period');
    }
}
