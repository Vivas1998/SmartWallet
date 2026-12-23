<?php

declare(strict_types=1);

namespace App\Actions\Planning;

use App\Actions\Advances\BuildAdvanceOverview;
use App\Actions\Budgets\AdvancedBudgetBalances;
use App\Actions\Calendar\BuildMonthlyCalendar;
use App\Actions\Reports\BuildFinancialReport;
use App\Actions\Reports\Statistics\BuildIndicatorTimeline;
use App\Actions\Reports\Statistics\StatisticsMonth;
use App\Enums\FinancialIndicator;
use App\Enums\GoalAllocationDirection;
use App\Models\GoalAllocation;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class BuildDashboardCards
{
    public function __construct(
        private BuildMonthlyCalendar $calendar,
        private BuildFinancialReport $reports,
        private BuildIndicatorTimeline $timeline,
        private BuildAdvanceOverview $advances,
        private AdvancedBudgetBalances $balances,
    ) {}

    /** El presupuesto comparte los importes del resumen mensual. Solo se consultan las demás tarjetas visibles. */
    public function handle(Project $project, User $viewer, CarbonImmutable $today, array $keys, array $indicators): array
    {
        $cards = [];
        foreach ($keys as $key) {
            $cards[$key] = match ($key) {
                'upcoming' => $this->calendar->upcomingExpenses($project, $today, $today->addDays(29)),
                'categories' => $this->reports->statistics($project, $viewer, StatisticsMonth::through($today), withCategories: true)['categories'],
                'indicators' => $this->indicators($project, $viewer, $today, $indicators),
                'loans' => $project->loans()->where('remaining_cents', '>', 0)
                    ->orderBy('next_on')->orderBy('id')->get(['name', 'next_on', 'remaining_cents']),
                'savings' => $this->savings($project),
                'advances' => DB::transaction(fn () => $this->advances->totals($this->advances->rows($project))),
                'funds' => $this->funds($project),
                default => null,
            };
        }

        return $cards;
    }

    private function indicators(Project $project, User $viewer, CarbonImmutable $today, array $selected): Collection
    {
        $data = $this->timeline->handle($project, $viewer, $today->startOfMonth(), $today);
        $current = $data['timeline'][$today->format('Y-m')];

        return collect($selected)->map(fn (string $key) => [
            'indicator' => FinancialIndicator::from($key),
            'value' => $current['values'][$key],
            'meets' => $current['targets'][$key] ?? null,
        ]);
    }

    private function savings(Project $project): Collection
    {
        // El mismo saldo que SavingsGoal::currentAmountCents, sin cargar el historial de cada objetivo.
        $amounts = GoalAllocation::query()->join('movements as m', 'm.id', '=', 'goal_allocations.movement_id')
            ->where('m.project_id', $project->id)->whereNull('m.trashed_at')
            ->selectRaw('savings_goal_id, SUM(IF(goal_allocations.direction = ?, CAST(m.amount_cents AS SIGNED), -CAST(m.amount_cents AS SIGNED))) AS saved_cents',
                [GoalAllocationDirection::Contribution->value])
            ->groupBy('savings_goal_id');

        return $project->savingsGoals()->whereNull('archived_at')
            ->leftJoinSub($amounts, 'amounts', 'amounts.savings_goal_id', '=', 'savings_goals.id')
            ->orderByRaw('target_date IS NULL')->orderBy('target_date')->orderBy('name')
            ->get(['name', 'target_amount_cents', 'saved_cents']);
    }

    private function funds(Project $project): Collection
    {
        $funds = $project->budgetFunds()->whereNull('archived_at')->with('latestCycle')->orderBy('name')->get()
            ->filter(fn ($fund) => $fund->latestCycle)->sortBy('latestCycle.due_on');
        $balances = $this->balances->cycles($project->id, $funds->pluck('latestCycle'));

        return $funds->map(fn ($fund) => [
            'name' => $fund->name,
            'available' => $balances[$fund->latestCycle->id]['available_cents'],
            'pending' => $balances[$fund->latestCycle->id]['pending_cents'],
        ]);
    }
}
