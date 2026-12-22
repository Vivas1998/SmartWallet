<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Actions\Budgets\FundActivity;
use App\Actions\Reports\Statistics\StatisticsMonth;
use App\Enums\FinancialAccountType;
use App\Enums\GoalAllocationDirection;
use App\Enums\MovementType;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

final class BuildFinancialReport
{
    public function __construct(private BuildAdvanceReport $advances, private FundActivity $funds) {}

    /** @param array<string, int|null> $filters @return array<string, mixed> */
    public function month(Project $project, CarbonImmutable $month, array $filters = [], bool $withCategories = true): array
    {
        return DB::transaction(fn () => $this->period($project, $month->startOfMonth(), $month->endOfMonth(), $filters, $withCategories));
    }

    /** El límite presupuestario sigue siendo mensual aunque el informe termine antes. */
    public function statistics(Project $project, User $viewer, StatisticsMonth $period, array $filters = [], bool $withCategories = false): array
    {
        return $this->interval($project, $viewer, $period->start, $period->end, $filters, $withCategories);
    }

    public function interval(Project $project, User $viewer, CarbonImmutable $start, CarbonImmutable $end, array $filters = [], bool $withCategories = true): array
    {
        Gate::forUser($viewer)->authorize('view', $project);
        $start = $start->setTimezone('Europe/Madrid')->startOfDay();
        $end = $end->setTimezone('Europe/Madrid')->endOfDay();
        if ($start->isAfter($end) || $end->isAfter(CarbonImmutable::today('Europe/Madrid')->endOfDay())) {
            throw new InvalidArgumentException('Las fechas del intervalo no son válidas.');
        }

        return DB::transaction(fn () => $this->period($project, $start, $end, $filters, $withCategories));
    }

    private function period(Project $project, CarbonImmutable $start, CarbonImmutable $end, array $filters, bool $withCategories): array
    {
        $payments = $this->movements($project, $end, $filters);
        $advances = $this->advances->handle($project, $payments, $start, $end, $filters);
        $base = $payments->where('movements.occurred_on', '>=', $start->toDateString());
        $stats = $this->withAdvances($this->aggregate($base), $advances['summary']);
        $activity = $this->funds->forReport($project, $start, $end, $base, $filters);
        $funds = $this->funds->totals($activity);
        $months = [];
        for ($date = $start->startOfMonth(); $date <= $end; $date = $date->addMonth()) {
            $months[] = $date;
        }
        $limits = $this->budgetSeries($project, $months);
        $budget = array_sum($limits);

        return [
            'key' => $start->format('Y-m'),
            'label' => ucfirst($start->locale('es')->translatedFormat('F Y')),
            'start' => $start,
            'end' => $end,
            ...$stats,
            'budget_cents' => $budget,
            'actual_budget_cents' => $budget,
            'monthly_limits' => $limits,
            'fund_activity' => $activity,
            ...$this->consumption($budget, $stats, $funds),
            'categories' => $withCategories ? $this->categories($base, $advances['categories']) : collect(),
            'planned' => $start->startOfMonth()->isAfter(CarbonImmutable::now('Europe/Madrid')->startOfMonth()),
        ];
    }

    /** @param array<string, int|null> $filters @return array<string, mixed> */
    public function year(Project $project, int $year, array $filters = [], bool $withCategories = true, bool $withMonths = true): array
    {
        return DB::transaction(fn () => $this->annual($project, $year, $filters, $withCategories, $withMonths));
    }

    private function annual(Project $project, int $year, array $filters, bool $withCategories, bool $withMonths): array
    {
        $start = CarbonImmutable::create($year, 1, 1, 0, 0, 0, 'Europe/Madrid');
        $end = $start->endOfYear();
        $payments = $this->movements($project, $end, $filters);
        $advances = $this->advances->handle($project, $payments, $start, $end, $filters);
        $base = $payments->where('movements.occurred_on', '>=', $start->toDateString());
        $stats = $this->withAdvances($this->aggregate($base), $advances['summary']);
        $activity = $this->funds->forReport($project, $start, $end, $base, $filters);
        $byMonth = $activity->groupBy('period');
        $monthDates = collect(range(1, 12))->map(fn (int $number): CarbonImmutable => $start->month($number));
        $budgets = $this->budgetSeries($project, $monthDates->all());
        $now = CarbonImmutable::now('Europe/Madrid')->startOfMonth();
        $monthStats = $withMonths ? $this->aggregateByMonth($base) : collect();
        $months = $monthDates->map(function (CarbonImmutable $month) use ($budgets, $monthStats, $now, $advances, $byMonth): array {
            $key = $month->format('Y-m');
            $values = $this->withAdvances($monthStats->get($key, $this->emptyStats()), $advances['months'][$key]);
            $budget = $budgets[$key];

            return [
                'key' => $key,
                'label' => ucfirst($month->locale('es')->translatedFormat('M')),
                ...$values,
                'budget_cents' => $budget,
                ...$this->consumption($budget, $values, $this->funds->totals($byMonth->get($key, collect()))),
                'planned' => $month->isAfter($now),
            ];
        });
        $actualBudget = (int) $months->where('planned', false)->sum('budget_cents');
        $plannedBudget = (int) $months->sum('budget_cents');

        return [
            'key' => (string) $year,
            'label' => (string) $year,
            'start' => $start,
            'end' => $end,
            ...$stats,
            'budget_cents' => $plannedBudget,
            'actual_budget_cents' => $actualBudget,
            'monthly_limits' => $budgets,
            'fund_activity' => $activity,
            ...$this->consumption($actualBudget, $stats, $this->funds->totals($activity)),
            'months' => $months,
            'categories' => $withCategories ? $this->categories($base, $advances['categories']) : collect(),
            'planned' => $start->isAfter($now->endOfYear()),
        ];
    }

    /** Una consulta agrupada por origen para toda la evolución, sin repetir informes completos por cada mes. */
    public function indicatorInputs(Project $project, CarbonImmutable $start, CarbonImmutable $end, array $months): array
    {
        $base = $this->movements($project, $end, [])->where('movements.occurred_on', '>=', $start->toDateString());
        $flows = $this->aggregateByMonth($base);
        $limits = $this->budgetSeries($project, $months);
        $activity = $this->funds->forReport($project, $start, $end, $base, [])->groupBy('period');

        return collect($limits)->map(function ($limit, $month) use ($flows, $activity) {
            return [
                ...$flows->get($month, $this->emptyStats()),
                'budget_cents' => $limit,
                'funds' => $this->funds->totals($activity->get($month, collect())),
            ];
        })->all();
    }

    private function consumption(int $budget, array $stats, array $funds): array
    {
        $consumed = $stats['expense_cents'] + $funds['impact_cents'];

        return ['funds' => $funds, 'consumed_cents' => $consumed, 'remaining_cents' => $budget - $consumed];
    }

    public function advanceDetails(Project $project, array $report, array $filters)
    {
        if (! array_sum($report['advances'])) {
            return null;
        }

        return $this->advances->details($project, $this->movements($project, $report['end'], $filters),
            $report['start'], $report['end'], $filters)->simplePaginate(8, pageName: 'adelantos')->withQueryString();
    }

    private function withAdvances(array $stats, array $advances): array
    {
        $stats['advances'] = $advances;
        $stats['expense_gross_cents'] += $advances['charged'];
        $stats['expense_cents'] += $advances['charged'];
        $stats['balance_cents'] -= $advances['charged'];

        return $stats;
    }

    /** @param array<string, int|null> $filters */
    public function movements(Project $project, CarbonImmutable $end, array $filters): Builder
    {
        return Movement::query()
            ->where('movements.project_id', $project->id)
            ->forBudgetLinks($filters)
            ->whereNull('movements.trashed_at')
            ->where('movements.occurred_on', '<=', $end->toDateString())
            ->when($filters['account'] ?? null, fn (Builder $query, int $id) => $query->where(fn (Builder $accounts) => $accounts->where('movements.financial_account_id', $id)->orWhere('movements.destination_account_id', $id)))
            ->when($filters['category'] ?? null, fn (Builder $query, int $id) => $query->where('movements.category_id', $id))
            ->when($filters['member'] ?? null, fn (Builder $query, int $id) => $query->where('movements.paid_by_user_id', $id))
            ->when($filters['tag'] ?? null, fn (Builder $query, int $id) => $query->whereHas('tags', fn (Builder $tags) => $tags->whereKey($id)));
    }

    /** @return array<string, int> */
    private function aggregate(Builder $query): array
    {
        $row = (clone $query)
            ->leftJoin('financial_accounts as report_source', 'movements.financial_account_id', '=', 'report_source.id')
            ->leftJoin('financial_accounts as report_destination', 'movements.destination_account_id', '=', 'report_destination.id')
            ->leftJoin('goal_allocations as report_goal', 'movements.id', '=', 'report_goal.movement_id')
            ->toBase()->selectRaw($this->aggregateSql())->first();

        return $this->statsFrom($row);
    }

    /** @return Collection<string, array<string, int>> */
    private function aggregateByMonth(Builder $query)
    {
        return (clone $query)
            ->leftJoin('financial_accounts as report_source', 'movements.financial_account_id', '=', 'report_source.id')
            ->leftJoin('financial_accounts as report_destination', 'movements.destination_account_id', '=', 'report_destination.id')
            ->leftJoin('goal_allocations as report_goal', 'movements.id', '=', 'report_goal.movement_id')
            ->toBase()
            ->selectRaw("DATE_FORMAT(movements.occurred_on, '%Y-%m') as period, ".$this->aggregateSql())
            ->groupBy('period')->get()->mapWithKeys(fn (object $row): array => [$row->period => $this->statsFrom($row)]);
    }

    private function aggregateSql(): string
    {
        $expense = MovementType::Expense->value;
        $refund = MovementType::Refund->value;
        $income = MovementType::Income->value;
        $transfer = MovementType::Transfer->value;
        $investment = MovementType::InvestmentContribution->value;
        $external = FinancialAccountType::ExternalInvestment->value;
        $contribution = GoalAllocationDirection::Contribution->value;
        $withdrawal = GoalAllocationDirection::Withdrawal->value;

        return "COUNT(movements.id) as movement_count,
            COALESCE(SUM(CASE WHEN movements.type = '{$expense}' THEN movements.amount_cents ELSE 0 END), 0) as paid_cents,
            COALESCE(SUM(CASE WHEN movements.type IN ('{$income}', '{$refund}') THEN movements.amount_cents ELSE 0 END), 0) as received_cash_cents,
            COALESCE(SUM(movements.principal_cents), 0) as principal_cents,
            COALESCE(SUM(movements.interest_cents), 0) as interest_cents,
            COALESCE(SUM(movements.fee_cents), 0) as fee_cents,
            COALESCE(SUM(CASE WHEN movements.loan_kind = 'funding' THEN movements.amount_cents ELSE 0 END), 0) as funding_cents,
            COALESCE(SUM(CASE WHEN movements.loan_kind != 'funding' THEN movements.budget_amount_cents ELSE 0 END), 0) as loan_budget_cents,
            COALESCE(SUM(CASE WHEN movements.type = '{$expense}' THEN COALESCE(movements.budget_amount_cents, movements.amount_cents) ELSE 0 END), 0) as expense_gross_cents,
            COALESCE(SUM(CASE WHEN movements.type = '{$refund}' THEN movements.amount_cents ELSE 0 END), 0) as refund_cents,
            COALESCE(SUM(CASE WHEN movements.type = '{$income}' THEN COALESCE(movements.budget_amount_cents, movements.amount_cents) ELSE 0 END), 0) as income_cents,
            COALESCE(SUM(CASE WHEN movements.type = '{$transfer}' AND movements.transfer_side IS NULL THEN movements.amount_cents ELSE 0 END), 0) as transfer_cents,
            COALESCE(SUM(CASE WHEN movements.transfer_side = 'sent' THEN movements.amount_cents ELSE 0 END), 0) as sent_cents,
            COALESCE(SUM(CASE WHEN movements.transfer_side = 'received' THEN movements.amount_cents ELSE 0 END), 0) as received_cents,
            COALESCE(SUM(CASE WHEN movements.type = '{$investment}' AND report_destination.type = '{$external}' THEN movements.amount_cents ELSE 0 END), 0) as investment_contribution_cents,
            COALESCE(SUM(CASE WHEN movements.type = '{$investment}' AND report_source.type = '{$external}' THEN movements.amount_cents ELSE 0 END), 0) as investment_withdrawal_cents,
            COALESCE(SUM(CASE WHEN report_goal.direction = '{$contribution}' THEN movements.amount_cents ELSE 0 END), 0) as savings_contribution_cents,
            COALESCE(SUM(CASE WHEN report_goal.direction = '{$withdrawal}' THEN movements.amount_cents ELSE 0 END), 0) as savings_withdrawal_cents";
    }

    /** @return array<string, int> */
    private function statsFrom(?object $row): array
    {
        $gross = (int) ($row?->expense_gross_cents ?? 0);
        $refunds = (int) ($row?->refund_cents ?? 0);
        $expenses = $gross - $refunds;
        $income = (int) ($row?->income_cents ?? 0);

        return [
            'paid_cents' => (int) ($row?->paid_cents ?? 0),
            'received_cash_cents' => (int) ($row?->received_cash_cents ?? 0),
            'principal_cents' => (int) ($row?->principal_cents ?? 0),
            'interest_cents' => (int) ($row?->interest_cents ?? 0),
            'fee_cents' => (int) ($row?->fee_cents ?? 0),
            'funding_cents' => (int) ($row?->funding_cents ?? 0),
            'loan_budget_cents' => (int) ($row?->loan_budget_cents ?? 0),
            'movement_count' => (int) ($row?->movement_count ?? 0),
            'expense_gross_cents' => $gross,
            'refund_cents' => $refunds,
            'expense_cents' => $expenses,
            'income_cents' => $income,
            'balance_cents' => $income - $expenses,
            'sent_cents' => (int) ($row?->sent_cents ?? 0),
            'received_cents' => (int) ($row?->received_cents ?? 0),
            'transfer_cents' => (int) ($row?->transfer_cents ?? 0),
            'investment_contribution_cents' => (int) ($row?->investment_contribution_cents ?? 0),
            'investment_withdrawal_cents' => (int) ($row?->investment_withdrawal_cents ?? 0),
            'savings_contribution_cents' => (int) ($row?->savings_contribution_cents ?? 0),
            'savings_withdrawal_cents' => (int) ($row?->savings_withdrawal_cents ?? 0),
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function categories(Builder $query, array $charges): Collection
    {
        $expense = MovementType::Expense->value;
        $refund = MovementType::Refund->value;
        $own = 'COALESCE(movements.budget_amount_cents, movements.amount_cents)';
        $purchase = "movements.type = '{$expense}' AND movements.loan_id IS NULL AND {$own} > 0";

        $rows = (clone $query)->whereIn('movements.type', [$expense, $refund])
            ->leftJoin('categories as report_category', 'movements.category_id', '=', 'report_category.id')
            ->toBase()->selectRaw("movements.category_id, movements.subcategory_id,
                COALESCE(report_category.name, 'Sin categoría') as name, COALESCE(report_category.color, '#718096') as color,
                SUM(CASE WHEN movements.type = '{$expense}' THEN {$own} ELSE 0 END) as gross_cents,
                SUM(CASE WHEN movements.type = '{$refund}' THEN movements.amount_cents ELSE 0 END) as refund_cents,
                SUM(CASE WHEN {$purchase} THEN {$own} ELSE 0 END) as purchase_cents,
                COUNT(CASE WHEN {$purchase} THEN 1 END) as purchases")
            ->groupBy('movements.category_id', 'movements.subcategory_id', 'report_category.name', 'report_category.color')
            ->get()->map(fn (object $row): array => [
                'category_id' => $row->category_id === null ? null : (int) $row->category_id,
                'subcategory_id' => $row->subcategory_id === null ? null : (int) $row->subcategory_id,
                'name' => $row->name,
                'color' => $row->color,
                'gross_cents' => (int) $row->gross_cents,
                'refund_cents' => (int) $row->refund_cents,
                'purchase_cents' => (int) $row->purchase_cents,
                'purchases' => (int) $row->purchases,
            ]);

        // El desglose reutiliza las filas agrupadas. Los cargos imputados no crean compras.
        return $rows->concat($charges)->filter(fn ($row) => $row['gross_cents'] || $row['refund_cents'])
            ->groupBy('category_id')->map(function (Collection $parts): array {
                $first = $parts->first();
                $gross = $parts->sum('gross_cents');
                $refunds = $parts->sum('refund_cents');

                return [
                    'category_id' => $first['category_id'], 'name' => $first['name'], 'color' => $first['color'],
                    'gross_cents' => $gross, 'refund_cents' => $refunds, 'expense_cents' => $gross - $refunds,
                    'purchase_cents' => $parts->sum('purchase_cents'), 'purchases' => $parts->sum('purchases'),
                    'parts' => $parts,
                ];
            })->sortByDesc('expense_cents')->values();
    }

    /** @param list<CarbonImmutable> $months @return array<string, int> */
    private function budgetSeries(Project $project, array $months): array
    {
        $keys = collect($months)->map(fn (CarbonImmutable $month): string => $month->format('Y-m'))->unique()->sort()->values();
        $first = $keys->first().'-01';
        $last = $keys->last().'-01';
        $existing = $project->monthlyBudgets()->whereBetween('month', [$first, $last])->orderBy('month')->get();
        $templates = $project->budgetTemplates()->whereDate('effective_from_month', '<=', $last)->orderBy('effective_from_month')->get();
        $previous = $project->monthlyBudgets()->whereDate('month', '<=', $last)->orderBy('month')->get();

        return $keys->mapWithKeys(function (string $key) use ($existing, $templates, $previous): array {
            $exact = $existing->first(fn ($budget): bool => $budget->month->format('Y-m') === $key);
            $template = $templates->last(fn ($item): bool => $item->effective_from_month->format('Y-m') <= $key);
            $prior = $previous->last(fn ($budget): bool => $budget->month->format('Y-m') < $key);

            return [$key => (int) ($exact?->total_limit_cents ?? $template?->total_limit_cents ?? $prior?->total_limit_cents ?? 0)];
        })->all();
    }

    /** @return array<string, int> */
    private function emptyStats(): array
    {
        return $this->statsFrom(null);
    }
}
