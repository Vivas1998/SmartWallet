<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use App\Actions\Reports\BuildFinancialReport;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class BuildPeriodComparison
{
    public const COLUMNS = [
        'budget_cents' => 'Presupuesto',
        'expense_cents' => 'Gasto neto',
        'consumed_cents' => 'Consumo',
        'income_cents' => 'Ingresos',
        'balance_cents' => 'Balance',
        'remaining_cents' => 'Saldo presupuesto',
        'investment_contribution_cents' => 'Inversión aportada',
    ];

    public function __construct(private BuildFinancialReport $reports, private IndicatorCalculator $calculator) {}

    /** En el informe del mes en curso, las dos tarjetas usan los mismos cortes que el comparador. */
    public function monthlyCards(Project $project, User $viewer, array $report, array $filters): array
    {
        Gate::forUser($viewer)->authorize('view', $project);

        return DB::transaction(function () use ($project, $viewer, $report, $filters) {
            $history = $this->historyStart($project);
            $today = CarbonImmutable::today('Europe/Madrid');
            $month = $report['start'];
            $current = $month->isSameMonth($today);
            $actual = [$report['end']->day => $report['expense_cents']];
            $cards = [];
            foreach ([$month->subMonth(), $month->subYear()] as $other) {
                if ($current) {
                    [$selected, $previous] = StatisticsMonth::aligned($today->day, $month, $other);
                    $cut = $selected->end->day;
                    $amount = $actual[$cut] ??= $this->reports->statistics($project, $viewer, $selected, $filters)['expense_cents'];
                    $base = $this->reports->statistics($project, $viewer, $previous, $filters);
                } else {
                    $amount = $report['expense_cents'];
                    $base = $this->reports->month($project, $other, $filters, false);
                }
                $known = $history && $history <= $base['end']->toDateString();
                $base['change'] = $this->calculator->change($amount, $known ? $base['expense_cents'] : null);
                $base['known'] = $known;
                $cards[] = $base;
            }

            return $cards;
        });
    }

    /** Todos los periodos ven la misma instantánea aunque otro miembro edite un gasto. */
    public function handle(Project $project, User $viewer, array $plan, array $filters): array
    {
        Gate::forUser($viewer)->authorize('view', $project);

        return DB::transaction(function () use ($project, $viewer, $plan, $filters) {
            $history = $this->historyStart($project);
            $items = $this->reportsFor($project, $viewer, $plan, $filters)
                ->map(function (array $report) use ($history) {
                    $report['known'] = $report['planned'] || ($history && $history <= $report['end']->toDateString());
                    $report['incomplete'] = $report['known'] && $history && $history > $report['start']->toDateString();

                    return $report;
                });
            $samples = collect();
            if ($plan['averageCount']) {
                $samples = $items->slice(1)->values();
                $items = collect([$items->first(), $this->meanReport($samples)]);
            }
            $index = $plan['referenceIndex'];
            $reference = $items[$index];
            $included = $samples->where('known', true);
            $total = $samples->isEmpty() ? $reference['expense_cents'] : $included->sum('expense_cents');
            $items = $items->map(function (array $item, int $position) use ($index, $reference, $total, $included) {
                $item['reference'] = $position === $index;
                $item['change'] = $this->calculator->change($item['expense_cents'] ?? 0,
                    $item['known'] && $reference['known'] ? $total : null, max(1, $included->count()));

                return $item;
            });

            return [
                'comparisons' => $items,
                'reference' => $reference,
                'samples' => $samples,
                'historyStart' => $history ? CarbonImmutable::parse($history, 'Europe/Madrid') : null,
                'comparisonCategories' => $this->categories($items),
            ];
        });
    }

    /** El inicio no depende de la categoría, etiqueta o persona que se esté comparando. */
    public function historyStart(Project $project): ?string
    {
        return collect([
            $project->financialAccounts()->min('initial_balance_date'),
            $project->movements()->whereNull('trashed_at')->min('occurred_on'),
            DB::table('advance_operations')->where('project_id', $project->id)->whereNull('voided_at')->min('budget_month'),
            DB::table('budget_fund_entries')->where('project_id', $project->id)->min('budget_month'),
        ])->filter()->min();
    }

    private function reportsFor(Project $project, User $viewer, array $plan, array $filters): Collection
    {
        if (! $plan['intervals']) {
            return $plan['periods']->map(function ($key) use ($plan, $project, $viewer, $filters) {
                $monthly = $plan['mode'] === 'months';
                $today = $plan['today'];
                if (($plan['actualOnly'] ?? false) && $key === $today->format($monthly ? 'Y-m' : 'Y')) {
                    $start = $monthly ? $today->startOfMonth() : $today->startOfYear();

                    return [
                        'key' => $key, 'label' => $monthly ? ucfirst($start->locale('es')->translatedFormat('F Y')) : $key,
                    ] + $this->reports->interval($project, $viewer, $start, $today, $filters);
                }

                return $monthly
                    ? $this->reports->month($project, CarbonImmutable::parse($key.'-01', 'Europe/Madrid'), $filters)
                    : $this->reports->year($project, (int) $key, $filters, true, false);
            });
        }

        return collect($plan['intervals'])->map(function ($interval, $index) use ($project, $viewer, $filters) {
            if ($interval instanceof StatisticsMonth) {
                return $this->reports->statistics($project, $viewer, $interval, $filters, true);
            }
            [$start, $end] = $interval;

            return [
                'label' => $index === 0 ? 'Periodo elegido' : 'Periodo de referencia',
                'key' => $start->toDateString().'/'.$end->toDateString(),
            ] + $this->reports->interval($project, $viewer, $start, $end, $filters);
        });
    }

    /** Una categoría ausente en un mes conocido aporta cero a la media de ese mes. */
    private function meanReport(Collection $samples): array
    {
        $known = $samples->where('known', true);
        $count = $known->count();
        $result = [
            'label' => 'Media de '.$samples->count().' meses',
            'known' => $count > 0,
            'incomplete' => $count < $samples->count() || $known->contains('incomplete', true),
            'planned' => false,
            'categories' => $known->flatMap(fn ($item) => $item['categories'])->groupBy('category_id')
                ->map(fn ($group) => [
                    'category_id' => $group->first()['category_id'],
                    'name' => $group->first()['name'],
                    'expense_cents' => $this->calculator->mean($group->sum('expense_cents'), $count),
                ])->values(),
        ];
        foreach (array_keys(self::COLUMNS) as $key) {
            $result[$key] = $this->calculator->mean($known->sum($key), $count);
        }

        return $result;
    }

    private function categories(Collection $items): Collection
    {
        return $items->flatMap(fn ($item) => $item['categories'])->unique('category_id')
            ->map(function (array $category) use ($items) {
                $id = $category['category_id'];
                $values = $items->map(fn ($item) => $item['known']
                    ? ($item['categories']->firstWhere('category_id', $id)['expense_cents'] ?? 0) : null);

                return ['category_id' => $id, 'name' => $category['name'], 'values' => $values, 'total_cents' => $values->sum()];
            })->sortByDesc('total_cents')->values();
    }
}
