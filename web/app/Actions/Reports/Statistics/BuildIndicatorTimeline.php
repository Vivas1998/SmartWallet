<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use App\Actions\Reports\BuildFinancialReport;
use App\Enums\FinancialIndicator as Indicator;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class BuildIndicatorTimeline
{
    public function __construct(
        private StatisticsPreferences $preferences,
        private BuildFinancialReport $reports,
        private BuildPeriodComparison $comparison,
        private ReportEntries $entries,
        private IndicatorLiquidity $liquidity,
        private IndicatorCalculator $calculator,
    ) {}

    /** Cada página abarca como máximo un año y consulta además los seis meses que necesita la primera cobertura. */
    public function handle(Project $project, User $viewer, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return DB::transaction(function () use ($project, $viewer, $start, $end) {
            $settings = $this->preferences->read($project, $viewer);
            $history = $this->comparison->historyStart($project);
            $periods = collect();
            for ($date = $start->startOfMonth(); $date <= $end; $date = $date->addMonth()) {
                $periods->put($date->format('Y-m'), StatisticsMonth::through($date));
            }
            $first = $periods->first()->start;
            $last = $periods->last()->end;
            $months = $periods->map(fn (StatisticsMonth $period) => $period->start)->values()->all();
            $inputs = $this->reports->indicatorInputs($project, $first, $last, $months);
            $spending = $this->entries->spendingByMonth($project, $first->subMonths(6), $last, $settings);
            $liquidity = $this->liquidity->balances($project, $settings['liquid_account_ids'], $periods);
            $expenses = [];
            for ($date = $first->subMonths(6); $date <= $last; $date = $date->addMonth()) {
                $key = $date->format('Y-m');
                $known = $history && $history <= $date->endOfMonth()->min($last)->toDateString();
                $expenses[$key] = $known ? (int) ($spending->get($key)->expense_cents ?? 0) : null;
            }

            $timeline = $periods->map(function ($period, $key) use ($settings, $inputs, $spending, $liquidity, $expenses, $history) {
                $row = $spending->get($key);
                $report = $inputs[$key];
                $report['start'] = $period->start;
                $report['end'] = $period->end;
                $report['expense_cents'] = $expenses[$key] ?? 0;
                $report['balance_cents'] = $report['income_cents'] - $report['expense_cents'];
                $report['consumed_cents'] = $report['expense_cents'] + $report['funds']['impact_cents'];
                $report['loan_payments'] = $report['principal_cents'] + $report['interest_cents'] + $report['fee_cents'];
                $report['fixed_cents'] = (int) ($row->fixed_cents ?? 0);
                $report['purchase_cents'] = (int) ($row->purchase_cents ?? 0);
                $report['purchases'] = (int) ($row->purchases ?? 0);
                $report['spending_days'] = (int) ($row->spending_days ?? 0);
                $cash = $liquidity[$key];
                $coverage = $this->calculator->coverage($period, $cash['liquid_cents'], $cash['reserved_cents'], $expenses);
                $known = $expenses[$key] !== null;
                $values = $known
                    ? $this->calculator->monthly($report, $report['fixed_cents'], $report['purchase_cents'],
                        $report['purchases'], $report['spending_days'], $coverage['months_covered'])
                    : array_fill_keys(array_column(Indicator::cases(), 'value'), null);

                return [
                    'key' => $key, 'label' => ucfirst($period->start->locale('es')->translatedFormat('F Y')),
                    'known' => $known, 'partial' => $known && $history > $period->start->toDateString(),
                    'report' => $report, 'values' => $values,
                    'coverage' => $coverage + $cash + ['months' => array_intersect_key($expenses, array_flip($period->coverageMonths()))],
                    'targets' => $this->evaluate($values, $settings['targets']),
                ];
            });

            return ['timeline' => $timeline, 'settings' => $settings, 'historyStart' => $history];
        });
    }

    private function evaluate(array $values, array $targets): array
    {
        $results = [];
        foreach ($targets as $id => $target) {
            $results[$id] = $values[$id] === null ? null : ($target['direction'] === 'min'
                ? $values[$id] >= $target['value']
                : $values[$id] <= $target['value']);
        }

        return $results;
    }
}
