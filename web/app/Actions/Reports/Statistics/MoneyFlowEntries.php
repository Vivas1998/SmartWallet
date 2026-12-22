<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use App\Actions\Reports\BuildAdvanceReport;
use App\Enums\FinancialAccountType;
use App\Models\Project;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class MoneyFlowEntries
{
    public function __construct(private BuildAdvanceReport $advances) {}

    /** La tarjeta registra deuda positiva. Al sumar cuentas, una compra reduce el saldo neto. */
    private function entries(Project $project, array $accounts, StatisticsMonth $period): Builder
    {
        return DB::table('account_entries as e')
            ->join('financial_accounts as a', 'a.id', '=', 'e.financial_account_id')
            ->join('movements as m', 'm.id', '=', 'e.movement_id')
            ->where('e.project_id', $project->id)->where('a.project_id', $project->id)
            ->where('m.project_id', $project->id)->whereNull('m.trashed_at')
            ->whereIn('e.financial_account_id', $accounts)
            ->where('e.occurred_on', '<=', $period->end->toDateString());
    }

    /** Apertura y cierre por cuenta, calculados independientemente del desglose de operaciones. */
    public function balances(Project $project, Collection $selected, StatisticsMonth $period): Collection
    {
        $totals = $this->entries($project, $selected->keys()->all(), $period)
            ->selectRaw('e.financial_account_id, SUM(CASE WHEN e.occurred_on < ? THEN e.signed_amount_cents ELSE 0 END) AS prior_cents,
                SUM(e.signed_amount_cents) AS total_cents', [$period->start->toDateString()])
            ->groupBy('e.financial_account_id')->get()->keyBy('financial_account_id');

        return $selected->map(function ($account) use ($period, $totals) {
            $sign = $account->type === FinancialAccountType::CreditCard ? -1 : 1;
            $initial = $account->initial_balance_date->lte($period->end) ? $sign * (int) $account->initial_balance_cents : 0;
            $added = $account->initial_balance_date->gt($period->start) ? $initial : 0;
            $row = $totals->get($account->id);
            $opening = $initial - $added + $sign * (int) ($row->prior_cents ?? 0);
            $closing = $initial + $sign * (int) ($row->total_cents ?? 0);

            return [
                'account' => $account, 'opening' => $opening, 'added' => $added, 'closing' => $closing,
                'change' => $closing - $opening - $added, 'debt' => $sign < 0,
            ];
        });
    }

    /** Una fila por movimiento local. El abono y el cargo de un mismo traspaso se compensan antes de sumar entradas y salidas. */
    public function movements(Project $project, array $accounts, StatisticsMonth $period): Builder
    {
        $start = $period->start->toDateString();
        $cash = $this->entries($project, $accounts, $period)
            ->where('e.occurred_on', '>=', $start)
            ->selectRaw("e.movement_id, SUM(CASE WHEN a.type = 'credit_card' THEN -CAST(e.signed_amount_cents AS SIGNED)
                ELSE e.signed_amount_cents END) AS cash_cents")
            ->groupBy('e.movement_id');

        // El reembolso tiene dos apuntes en proyectos distintos. Solo se consulta el vínculo local vigente.
        $transfers = DB::table('advance_operations')->where('project_id', $project->id)
            ->whereNull('voided_at')->whereIn('kind', ['transfer_sent', 'transfer_received'])
            ->whereBetween('occurred_on', [$start, $period->end->toDateString()])
            ->selectRaw('movement_id, MAX(budget_month) AS budget_month, SUM(amount_cents) AS amount')
            ->groupBy('movement_id');

        $rows = DB::table('movements as m')
            ->leftJoinSub($cash, 'cash', 'cash.movement_id', '=', 'm.id')
            ->leftJoinSub($transfers, 'reimbursement', 'reimbursement.movement_id', '=', 'm.id')
            ->leftJoin('advances as advance', fn ($join) => $join->on('advance.movement_id', '=', 'm.id')->where('advance.project_id', $project->id))
            ->leftJoin('budget_movement_links as link', fn ($join) => $join->on('link.movement_id', '=', 'm.id')
                ->where('link.project_id', $project->id)->whereNotNull('link.cycle_id'))
            ->join('financial_accounts as source', 'source.id', '=', 'm.financial_account_id')
            ->where('m.project_id', $project->id)->where('source.project_id', $project->id)
            ->whereNull('m.trashed_at')->whereBetween('m.occurred_on', [$start, $period->end->toDateString()])
            ->selectRaw("m.id, m.concept, m.occurred_on, m.financial_account_id, m.destination_account_id,
                m.amount_cents, m.budget_amount_cents, reimbursement.budget_month,
                CASE WHEN m.type = 'expense' THEN CAST(LEAST(COALESCE(link.covered_cents, 0),
                    COALESCE(m.budget_amount_cents, m.amount_cents)) AS SIGNED) ELSE 0 END AS covered_cents,
                COALESCE(cash.cash_cents, 0) AS cash_cents,
                CASE
                    WHEN m.type = 'expense' THEN CAST(COALESCE(m.budget_amount_cents, m.amount_cents) AS SIGNED)
                    WHEN m.type = 'refund' THEN -CAST(m.amount_cents AS SIGNED)
                    WHEN m.transfer_side = 'sent' AND reimbursement.budget_month = ? THEN CAST(reimbursement.amount AS SIGNED)
                    ELSE 0 END AS consumption_cents,
                CASE
                    WHEN cash.movement_id IS NULL THEN 'other'
                    WHEN m.loan_kind = 'funding' THEN 'funding'
                    WHEN m.loan_id IS NOT NULL THEN 'loans'
                    WHEN m.type = 'refund' THEN 'refunds'
                    WHEN m.type = 'income' AND m.budget_amount_cents IS NOT NULL THEN 'recovered'
                    WHEN m.type = 'income' THEN 'income'
                    WHEN advance.id IS NOT NULL THEN 'advances'
                    WHEN m.type = 'expense' AND m.budget_amount_cents = 0 THEN 'difference'
                    WHEN m.type = 'expense' THEN 'expenses'
                    WHEN m.transfer_side = 'sent' AND reimbursement.movement_id IS NOT NULL THEN 'reimbursed'
                    WHEN m.transfer_side = 'received' AND reimbursement.movement_id IS NOT NULL THEN 'recovered'
                    WHEN m.transfer_side = 'sent' THEN 'sent'
                    WHEN m.transfer_side = 'received' THEN 'received'
                    WHEN m.type = 'investment_contribution' AND source.type = 'external_investment' THEN 'withdrawals'
                    WHEN m.type = 'investment_contribution' THEN 'investments'
                    ELSE 'transfers' END AS flow_kind", [$start]);

        return DB::query()->fromSub($rows, 'flows')->where(fn ($q) => $q
            ->where('flow_kind', '!=', 'other')->orWhere('consumption_cents', '!=', 0));
    }

    /** Las imputaciones de transferencias en su propio mes ya van en la fila bancaria. */
    public function adjustments(Project $project, StatisticsMonth $period): Builder
    {
        $charges = $this->advances->charges($project, $period->start, $period->end, [])->addSelect('op.kind')
            ->where(fn ($q) => $q->where('op.kind', '!=', 'transfer_sent')
                ->orWhereRaw("op.budget_month <> DATE_FORMAT(op.occurred_on, '%Y-%m-01')"));

        return DB::query()->fromSub($charges, 'adjustments');
    }
}
