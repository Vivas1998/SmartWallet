<?php

declare(strict_types=1);

namespace App\Actions\Planning;

use App\Actions\Reports\BuildFinancialReport;
use App\Actions\Reports\Statistics\BuildPeriodComparison;
use App\Actions\Reports\Statistics\IndicatorCalculator;
use App\Enums\FinancialAccountType;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class SimulationBaseline
{
    public function __construct(
        private BuildFinancialReport $reports,
        private BuildPeriodComparison $comparison,
        private IndicatorCalculator $calculator,
    ) {}

    /** Calcula la referencia sin guardar un escenario ni materializar los presupuestos. */
    public function handle(Project $project, User $viewer, CarbonImmutable $start, ?array $source = null): array
    {
        Gate::forUser($viewer)->authorize('view', $project);
        $reference = ScenarioDefinition::reference($start->setTimezone($project->timezone), $source);
        if ($reference['mode'] === 'manual') {
            $savings = $reference['income_cents'] - $reference['expense_cents'];

            return [
                'reference' => $reference, 'months' => 0, 'missing_months' => [],
                'monthly' => [
                    'income_cents' => $reference['income_cents'],
                    'expense_cents' => $reference['expense_cents'],
                    'investment_cents' => $reference['investment_cents'],
                    'savings_cents' => $savings,
                    'cash_change_cents' => $savings - $reference['investment_cents'] + $reference['other_cash_flow_cents'],
                ],
            ];
        }

        return DB::transaction(function () use ($project, $viewer, $reference) {
            $history = $this->comparison->historyStart($project);
            $first = CarbonImmutable::parse($reference['from_month'].'-01', $project->timezone);
            $end = CarbonImmutable::parse($reference['to_month'].'-01', $project->timezone)->endOfMonth();
            $missing = [];
            while ($first <= $end && (! $history || $first->toDateString() < $history)) {
                $missing[] = $first->format('Y-m');
                $first = $first->addMonth();
            }
            $months = $first > $end ? 0 : ($end->year - $first->year) * 12 + $end->month - $first->month + 1;
            $result = ['reference' => $reference, 'months' => $months, 'missing_months' => $missing];
            if (! $months) {
                return $result + ['monthly' => null];
            }

            $report = $this->reports->interval($project, $viewer, $first, $end, withCategories: false);
            // Las salidas ajenas al consumo (p. ej. aportación a otro proyecto) también afectan a la liquidez.
            $cashChange = DB::table('account_entries as e')
                ->join('financial_accounts as a', 'a.id', '=', 'e.financial_account_id')
                ->join('movements as m', 'm.id', '=', 'e.movement_id')
                ->where('e.project_id', $project->id)->where('a.project_id', $project->id)->where('m.project_id', $project->id)
                ->whereNull('m.trashed_at')->whereIn('a.type', [FinancialAccountType::Checking, FinancialAccountType::Cash, FinancialAccountType::Savings])
                ->whereBetween('e.occurred_on', [$first->toDateString(), $end->toDateString()])
                ->sum('e.signed_amount_cents');

            $totals = [
                'income_cents' => $report['income_cents'],
                'expense_cents' => $report['expense_cents'],
                'investment_cents' => $report['investment_contribution_cents'],
                'savings_cents' => $report['income_cents'] - $report['expense_cents'],
                'cash_change_cents' => (int) $cashChange,
            ];

            // Redondear el ahorro sobre la suma del periodo evita restar dos medias ya redondeadas.
            return $result + ['monthly' => array_map(fn (int $total) => $this->calculator->mean($total, $months), $totals)];
        });
    }
}
