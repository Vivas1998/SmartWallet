<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use App\Actions\Reports\BuildAdvanceReport;
use App\Actions\Reports\BuildFinancialReport;
use App\Enums\FinancialAccountType;
use App\Enums\MovementType;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Una fila por importe imputado, aunque el adelanto se reparta entre varios pagos. */
final readonly class ReportEntries
{
    public function __construct(private BuildFinancialReport $reports, private BuildAdvanceReport $advances) {}

    public function page(Project $project, array $report, array $filters, string $metric, ?int $group, ?int $child, array $preferences = []): ?Paginator
    {
        if ($metric === 'budget_cents') {
            return null;
        }

        return $this->query($project, $report['start'], $report['end'], $filters, $metric, $group, $child, $preferences)
            ->orderByRaw('ABS(amount) DESC')->orderByDesc('event_on')
            ->orderByDesc('operation_id')->orderByDesc('movement_id')
            ->simplePaginate(20);
    }

    /** El detalle y los indicadores comparten la parte propia, la fecha de imputación y las reglas de gasto fijo. */
    public function spendingByMonth(Project $project, CarbonImmutable $start, CarbonImmutable $end, array $preferences): Collection
    {
        $rows = $this->query($project, $start, $end, [], 'expense_cents')
            ->selectRaw("DATE_FORMAT(event_on, '%Y-%m') AS period,
                SUM(amount) AS expense_cents,
                SUM(CASE WHEN kind = 'expense' THEN amount ELSE 0 END) AS purchase_cents,
                COUNT(CASE WHEN kind = 'expense' THEN 1 END) AS purchases,
                COUNT(DISTINCT CASE WHEN amount > 0 AND event_on = bank_date THEN event_on END) AS spending_days")
            ->groupBy('period')->get()->keyBy('period');
        if ($preferences['fixed_category_ids'] || $preferences['fixed_recurrence_ids']) {
            $fixed = $this->query($project, $start, $end, [], 'fixed_cents', preferences: $preferences)
                ->selectRaw("DATE_FORMAT(event_on, '%Y-%m') AS period, SUM(amount) AS fixed_cents")
                ->groupBy('period')->get();
            foreach ($fixed as $row) {
                $rows[$row->period]->fixed_cents = (int) $row->fixed_cents;
            }
        }

        return $rows;
    }

    private function query(
        Project $project,
        CarbonImmutable $start,
        CarbonImmutable $end,
        array $filters,
        string $metric,
        ?int $group = null,
        ?int $child = null,
        array $preferences = [],
    ): Builder {
        $payments = $this->reports->movements($project, $end, $filters)
            ->where('movements.occurred_on', '>=', $start->toDateString())->toBase();
        $this->narrow($payments, 'movements', $group, $child);

        $own = 'COALESCE(movements.budget_amount_cents, movements.amount_cents)';
        $expense = MovementType::Expense->value;
        $income = MovementType::Income->value;
        $refund = MovementType::Refund->value;
        $amount = "CASE WHEN movements.type = '{$refund}' THEN movements.amount_cents ELSE {$own} END";
        $sign = '1';
        switch ($metric) {
            case 'fixed_cents':
                $categories = $preferences['fixed_category_ids'];
                $series = $preferences['fixed_recurrence_ids'];
                $payments->whereIn('movements.type', [$expense, $refund])
                    ->where(function (Builder $q) use ($categories, $series, $project) {
                        $q->whereIn('movements.category_id', $categories)
                            ->orWhereIn('movements.subcategory_id', $categories)
                            ->orWhereIn('movements.recurrence_template_id', $series);
                        if ($series) {
                            $q->orWhereIn('movements.original_movement_id', $project->movements()
                                ->whereIn('recurrence_template_id', $series)->select('id'));
                        }
                    });
                $sign = "CASE WHEN movements.type = '{$refund}' THEN -1 ELSE 1 END";
                break;
            case 'spending_days':
                $payments->where('movements.type', $expense);
                break;
            case 'loan_payments':
                $payments->whereNotNull('movements.loan_id');
                $amount = 'COALESCE(movements.principal_cents, 0) + COALESCE(movements.interest_cents, 0) + COALESCE(movements.fee_cents, 0)';
                break;
            case 'purchase_cents':
                $payments->where('movements.type', $expense)->whereNull('movements.loan_id');
                break;
            case 'other_cents':
                $payments->where('movements.type', $expense)->whereNotNull('movements.loan_id');
                break;
            case 'refund_cents':
                $payments->where('movements.type', $refund);
                break;
            case 'income_cents':
                $payments->where('movements.type', $income);
                break;
            case 'investment_contribution_cents':
            case 'investment_withdrawal_cents':
                $account = $metric === 'investment_contribution_cents' ? 'destination_account_id' : 'financial_account_id';
                $payments->where('movements.type', MovementType::InvestmentContribution)
                    ->whereIn('movements.'.$account, $project->financialAccounts()
                        ->where('type', FinancialAccountType::ExternalInvestment)->select('id'));
                $amount = 'movements.amount_cents';
                break;
            case 'balance_cents':
                $payments->whereIn('movements.type', [$expense, $refund, $income]);
                $sign = "CASE WHEN movements.type = '{$expense}' THEN -1 ELSE 1 END";
                break;
            case 'remaining_cents':
                $payments->whereIn('movements.type', [$expense, $refund]);
                $sign = "CASE WHEN movements.type = '{$refund}' THEN 1 ELSE -1 END";
                break;
            default:
                $payments->whereIn('movements.type', [$expense, $refund]);
                $sign = "CASE WHEN movements.type = '{$refund}' THEN -1 ELSE 1 END";
        }

        $payments->whereRaw("{$amount} > 0")
            ->selectRaw("movements.occurred_on as event_on, movements.occurred_on as bank_date,
                movements.concept, movements.id as movement_id, movements.amount_cents as bank_cents,
                CASE WHEN movements.loan_id IS NOT NULL AND movements.type = '{$expense}' THEN 'loan' ELSE movements.type END as kind,
                CAST({$amount} AS SIGNED) * ({$sign}) as amount, NULL as operation_id, NULL as party_id, NULL as advance_id");

        if (in_array($metric, ['expense_cents', 'other_cents', 'balance_cents', 'consumed_cents', 'remaining_cents', 'fixed_cents', 'spending_days'], true)) {
            $charges = $this->advances->charges($project, $start, $end, $filters)->addSelect('op.kind');
            $this->narrow($charges, 'op', $group, $child);
            if ($metric === 'fixed_cents') {
                $charges->where(fn ($q) => $q->whereIn('op.category_id', $categories)->orWhereIn('op.subcategory_id', $categories));
            }
            if ($metric === 'spending_days') {
                $charges->whereRaw("op.budget_month = DATE_FORMAT(op.occurred_on, '%Y-%m-01')");
            }
            $factor = in_array($metric, ['balance_cents', 'remaining_cents'], true) ? -1 : 1;
            $payments->unionAll(DB::query()->fromSub($charges, 'charges')
                ->selectRaw('event_on, bank_date, concept, movement_id, NULL, kind,
                    CAST(amount AS SIGNED) * ? as amount, operation_id, party_id, advance_id', [$factor]));
        }

        return DB::query()->fromSub($payments, 'entries');
    }

    private function narrow(Builder $query, string $table, ?int $group, ?int $child): void
    {
        foreach (['category_id' => $group, 'subcategory_id' => $child] as $column => $id) {
            if ($id !== null) {
                $query->where($table.'.'.$column, $id ?: null);
            }
        }
    }
}
