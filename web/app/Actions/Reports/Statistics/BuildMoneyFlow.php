<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use App\Actions\Reports\BuildFinancialReport;
use App\Enums\FinancialAccountType;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class BuildMoneyFlow
{
    public const GROUPS = [
        'income' => 'Ingresos ordinarios',
        'expenses' => 'Gastos propios',
        'refunds' => 'Devoluciones',
        'sent' => 'Envíos a otros proyectos',
        'received' => 'Entradas de otros proyectos',
        'transfers' => 'Traspasos entre cuentas',
        'investments' => 'Aportaciones a inversión',
        'withdrawals' => 'Retiradas de inversión',
        'advances' => 'Pagos con adelantos',
        'recovered' => 'Cobros con reembolso',
        'reimbursed' => 'Reembolsos enviados',
        'difference' => 'Pagos de diferencias',
        'funding' => 'Financiación recibida',
        'loans' => 'Cuotas y amortizaciones',
        'other' => 'Consumo de otras cuentas',
        'adjustments' => 'Imputaciones sin pago en el mes',
        'reserved_cents' => 'Reservas para fondos',
        'released_cents' => 'Liberaciones de fondos',
        'covered_cents' => 'Pagos cubiertos por fondos',
        'replenished_cents' => 'Reposiciones de fondos',
    ];

    public function __construct(
        private MoneyFlowEntries $entries,
        private BuildFinancialReport $reports,
        private BuildReportDetail $detail,
    ) {}

    public function handle(Project $project, User $viewer, StatisticsMonth $period, array $input): array
    {
        Gate::forUser($viewer)->authorize('view', $project);

        return DB::transaction(function () use ($project, $viewer, $period, $input) {
            $accounts = $project->financialAccounts()->orderByRaw('archived_at is not null')->orderBy('position')->get()->toBase()->keyBy('id');
            $selected = isset($input['accounts'])
                ? $accounts->only($input['accounts'])
                : $accounts->reject(fn ($account) => $account->type === FinancialAccountType::ExternalInvestment);
            if (isset($input['accounts']) && $selected->count() !== count($input['accounts'])) {
                throw ValidationException::withMessages(['accounts' => 'Selecciona solo cuentas de este proyecto.']);
            }

            $ids = $selected->keys()->all();
            $balances = $this->entries->balances($project, $selected, $period);
            $report = $this->reports->statistics($project, $viewer, $period);
            $movements = $this->entries->movements($project, $ids, $period);
            $charges = $this->entries->adjustments($project, $period);
            $funds = $this->detail->adjustments($project, $report, 'consumed_cents');

            $totals = (clone $movements)->selectRaw('flow_kind, COUNT(*) AS operations,
                SUM(GREATEST(0, cash_cents)) AS incoming, SUM(GREATEST(0, -cash_cents)) AS outgoing,
                SUM(consumption_cents) AS consumed,
                SUM(GREATEST(0, -cash_cents - GREATEST(0, consumption_cents - covered_cents))) AS outside_budget')
                ->groupBy('flow_kind')->get()->keyBy('flow_kind');
            $rows = [];
            foreach (self::GROUPS as $key => $label) {
                if ($item = $totals->get($key)) {
                    $rows[$key] = [
                        'label' => $label, 'count' => (int) $item->operations,
                        'cash' => (int) $item->incoming - (int) $item->outgoing, 'consumed' => (int) $item->consumed,
                    ];
                }
            }
            $adjustment = (clone $charges)->selectRaw('COUNT(*) AS operations, SUM(amount) AS total')->first();
            if ($adjustment->operations) {
                $rows['adjustments'] = [
                    'label' => self::GROUPS['adjustments'], 'count' => (int) $adjustment->operations,
                    'cash' => 0, 'consumed' => (int) $adjustment->total,
                ];
            }
            foreach ($funds->groupBy('effect') as $effect => $items) {
                $rows[$effect] = [
                    'label' => self::GROUPS[$effect], 'count' => $items->count(),
                    'cash' => 0, 'consumed' => $items->sum('amount'),
                ];
            }

            $query = ['month' => $report['key']];
            if (isset($input['day'])) {
                $query['day'] = $input['day'];
            }
            if (isset($input['accounts'])) {
                $query['accounts'] = $ids;
            }
            $group = $input['group'] ?? null;
            $entries = null;
            if ($group && isset($rows[$group])) {
                if ($group === 'adjustments') {
                    $entries = $charges->orderByDesc('event_on')->orderByDesc('operation_id')->simplePaginate(20);
                } elseif ($totals->has($group)) {
                    $entries = $movements->where('flow_kind', $group)->orderByDesc('occurred_on')->orderByDesc('id')->simplePaginate(20);
                }
                $entries?->appends($query + ['group' => $group]);
            }
            $change = (int) $totals->sum('incoming') - (int) $totals->sum('outgoing');

            return [
                'report' => $report, 'accounts' => $accounts, 'balances' => $balances, 'query' => $query,
                'opening' => $balances->sum('opening'), 'added' => $balances->sum('added'),
                'incoming' => (int) $totals->sum('incoming'), 'outgoing' => (int) $totals->sum('outgoing'),
                'outsideBudget' => (int) $totals->sum('outside_budget'), 'change' => $change,
                'closing' => $balances->sum('closing'), 'rows' => $rows, 'group' => $group,
                'entries' => $entries, 'funds' => $funds->where('effect', $group),
                'balanced' => $change === $balances->sum('change')
                    && array_sum(array_column($rows, 'consumed')) === $report['consumed_cents'],
            ];
        });
    }
}
