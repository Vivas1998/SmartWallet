<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Actions\Advances\AdvanceBalances;
use App\Enums\AdvanceOperationKind as Kind;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

final class BuildAdvanceReport
{
    private const CHARGE_DATE = "CASE WHEN op.budget_month = DATE_FORMAT(op.occurred_on, '%Y-%m-01')
        THEN op.occurred_on ELSE op.budget_month END";

    public function __construct(private AdvanceBalances $balances) {}

    /** El filtro de los pendientes sigue al pago original, incluso cuando el cobro llega a otra cuenta. */
    private function events(Builder $payments, CarbonImmutable $start, CarbonImmutable $end): Query
    {
        $base = (clone $payments)->join('advances as a', 'a.movement_id', '=', 'movements.id')
            ->whereColumn('a.project_id', 'movements.project_id')->toBase();
        $issued = (clone $base)->selectRaw("movements.occurred_on as event_on, 'advanced' as event_kind,
            a.amount_cents as amount, a.party_id, a.id as advance_id, movements.concept, NULL as operation_id, NULL as bank_date, NULL as movement_id");
        $settled = $base->join('advance_allocations as part', 'part.advance_id', '=', 'a.id')
            ->join('advance_operations as op', 'op.id', '=', 'part.operation_id')
            ->whereNull('op.voided_at')->where('op.occurred_on', '<=', $end->toDateString())
            ->selectRaw('op.occurred_on, op.kind, part.amount_cents, a.party_id, a.id, movements.concept, op.id, NULL, NULL');

        // El pago de una diferencia pertenece a la cuota y a la cuenta que la pagó.
        // Nunca forma parte del saldo inicial ni de los repartos de los adelantos.
        $differences = (clone $payments)->join('advance_operations as op', 'op.movement_id', '=', 'movements.id')
            ->whereColumn('op.project_id', 'movements.project_id')->whereNull('op.voided_at')
            ->where('op.kind', Kind::DifferencePayment)->where('movements.occurred_on', '>=', $start->toDateString())
            ->toBase()->selectRaw('movements.occurred_on, op.kind, op.amount_cents, op.party_id, NULL, movements.concept, op.contribution_id, NULL, NULL');

        return $issued->unionAll($settled)->unionAll($differences);
    }

    /** @return array{summary: array, months: array, categories: array} */
    public function handle(Project $project, Builder $payments, CarbonImmutable $start, CarbonImmutable $end, array $filters): array
    {
        // Agrupar todo lo anterior en una sola apertura y calcular los doce cierres sin doce consultas.
        $events = DB::query()->fromSub($this->events($payments, $start, $end), 'events')
            ->selectRaw("CASE WHEN event_on < ? THEN 'opening' ELSE DATE_FORMAT(event_on, '%Y-%m') END as period,
                event_kind, SUM(amount) as total", [$start->toDateString()])
            ->groupBy('period', 'event_kind')->get()->groupBy('period');
        $charges = $this->periodCharges($project, $start, $end, $filters)
            ->selectRaw("DATE_FORMAT(op.budget_month, '%Y-%m') as period, op.subcategory_id, c.id, c.name, c.color, SUM(op.amount_cents) as total")
            ->groupBy('period', 'op.subcategory_id', 'c.id', 'c.name', 'c.color')->get();

        $categories = [];
        $monthlyCharges = [];
        foreach ($charges as $row) {
            $categories[] = [
                'category_id' => $row->id, 'name' => $row->name, 'color' => $row->color,
                'subcategory_id' => $row->subcategory_id,
                'gross_cents' => (int) $row->total, 'refund_cents' => 0,
                'purchase_cents' => 0, 'purchases' => 0,
            ];
            $monthlyCharges[$row->period] = ($monthlyCharges[$row->period] ?? 0) + (int) $row->total;
        }

        $opening = (int) $events->get('opening', collect())->sum(fn ($row) => $row->event_kind === 'advanced'
            ? (int) $row->total : -(int) $row->total);
        $totals = ['advanced' => 0, 'collected' => 0, 'offset' => 0, 'assumed' => 0, 'charged' => 0, 'difference_paid' => 0];
        $months = [];
        $pending = $opening;
        for ($date = $start->startOfMonth(); $date <= $end; $date = $date->addMonth()) {
            $key = $date->format('Y-m');
            $rows = $events->get($key, collect())->pluck('total', 'event_kind');
            $flows = [
                'advanced' => (int) $rows->get('advanced'),
                'collected' => (int) $rows->get(Kind::Reimbursement->value) + (int) $rows->get(Kind::LinkedIncome->value)
                    + (int) $rows->get(Kind::TransferReceived->value),
                'offset' => (int) $rows->get(Kind::Contribution->value),
                'assumed' => (int) $rows->get(Kind::AssumedExpense->value),
                'charged' => $monthlyCharges[$key] ?? 0,
                'difference_paid' => (int) $rows->get(Kind::DifferencePayment->value),
            ];
            $closing = $pending + $flows['advanced'] - $flows['collected'] - $flows['offset'] - $flows['assumed'];
            $months[$key] = ['opening' => $pending, ...$flows, 'closing' => $closing];
            foreach ($flows as $field => $amount) {
                $totals[$field] += $amount;
            }
            $pending = $closing;
        }

        return [
            'summary' => ['opening' => $opening, ...$totals, 'closing' => $pending],
            'months' => $months,
            'categories' => $categories,
        ];
    }

    private function periodCharges(Project $project, CarbonImmutable $start, CarbonImmutable $end, array $filters): Query
    {
        // Si se eligió otro mes, solo existe una imputación mensual, sin día bancario en ese mes.
        return $this->balances->charges([$project->id], $start, $end, $filters)
            ->join('categories as c', 'c.id', '=', 'op.category_id')
            ->when($start->day !== 1 || ! $end->isLastOfMonth(), fn ($q) => $q->whereRaw(
                self::CHARGE_DATE.' BETWEEN ? AND ?',
                [$start->toDateString(), $end->toDateString()]
            ));
    }

    public function charges(Project $project, CarbonImmutable $start, CarbonImmutable $end, array $filters): Query
    {
        // El enlace de una aportación muestra todo el reparto. Un gasto asumido apunta a su único adelanto.
        return $this->periodCharges($project, $start, $end, $filters)
            ->selectRaw(self::CHARGE_DATE." as event_on, 'charged' as event_kind, op.amount_cents as amount, op.party_id,
                CASE WHEN op.kind = ? THEN (SELECT MIN(advance_id) FROM advance_allocations WHERE operation_id = op.id) END as advance_id,
                CONCAT(c.name, ' · ', op.concept) as concept, op.id as operation_id, op.occurred_on as bank_date, op.movement_id", [Kind::AssumedExpense->value]);
    }

    public function details(Project $project, Builder $payments, CarbonImmutable $start, CarbonImmutable $end, array $filters): Query
    {
        $events = $this->events($payments, $start, $end)->unionAll($this->charges($project, $start, $end, $filters));

        return DB::query()->fromSub($events, 'events')
            ->leftJoin('advance_parties as party', fn ($join) => $join->on('party.id', '=', 'events.party_id')->where('party.project_id', $project->id))
            ->where('events.event_on', '>=', $start->toDateString())
            ->select('events.*', 'party.name as party_name')->orderByDesc('events.event_on')
            ->orderByDesc('events.operation_id')->orderBy('events.event_kind')->orderByDesc('events.advance_id');
    }
}
