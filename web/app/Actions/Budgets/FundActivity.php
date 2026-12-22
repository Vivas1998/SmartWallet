<?php

declare(strict_types=1);

namespace App\Actions\Budgets;

use App\Enums\FundEntryKind;
use App\Enums\MovementType;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as Movements;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Los importes firmados de cada mes se comparten entre el presupuesto y el control de saldo de los ciclos. */
final class FundActivity
{
    public function month(Project $project, CarbonImmutable $month): array
    {
        $rows = $this->rows([$project->id], $month);
        foreach ($rows as $row) {
            $amount = (int) $row->amount;
            $row->total_cents = match ($row->effect) {
                'allocated_cents' => 0,
                'covered_cents', 'released_cents' => -$amount,
                default => $amount,
            };
        }

        return [$rows, $this->totals($rows)];
    }

    /** Una consulta agrupada para todas las tarjetas, incluso si solo hay reservas. */
    public function byProject(array $ids, CarbonImmutable $month): Collection
    {
        return $this->rows($ids, $month)->groupBy('project_id')->map($this->totals(...));
    }

    /** Las reservas no tienen cuenta, pagador, evento ni etiqueta. Los pagos sí se filtran. */
    public function forReport(Project $project, CarbonImmutable $start, CarbonImmutable $end, Movements $payments, array $filters): Collection
    {
        $scope = array_filter($filters) ? (clone $payments)->select('movements.id') : null;

        return $this->rows([$project->id], $start, until: $end, selection: $scope, filters: $filters);
    }

    public function totals(Collection $rows): array
    {
        $totals = ['reserved_cents' => 0, 'released_cents' => 0, 'covered_cents' => 0, 'replenished_cents' => 0, 'allocated_cents' => 0];
        foreach ($rows as $row) {
            $totals[$row->effect] += (int) $row->amount;
        }
        $totals['impact_cents'] = $totals['reserved_cents'] - $totals['released_cents']
            - $totals['covered_cents'] + $totals['replenished_cents'];

        return $totals;
    }

    /** Saldos al cierre de los meses con cambios, sin el pago que se está corrigiendo. */
    public function balances(int $projectId, Collection $cycles, ?int $except = null, ?CarbonImmutable $through = null): array
    {
        if ($cycles->isEmpty()) {
            return [];
        }
        $balances = [];
        foreach ($cycles as $cycle) {
            $balances[$cycle->id] = [$cycle->start_month->format('Y-m') => $cycle->opening_cents];
        }
        foreach ($this->rows([$projectId], cycles: array_keys($balances), except: $except, until: $through) as $row) {
            $delta = in_array($row->effect, ['covered_cents', 'released_cents', 'carry_out'], true) ? -(int) $row->amount : (int) $row->amount;
            $balances[$row->cycle_id][$row->period] = ($balances[$row->cycle_id][$row->period] ?? 0) + $delta;
        }
        foreach ($balances as &$months) {
            ksort($months);
            $total = 0;
            foreach ($months as $key => $delta) {
                $total += $delta;
                $months[$key] = $total;
            }
        }

        return $balances;
    }

    private function rows(
        array $projects,
        ?CarbonImmutable $month = null,
        ?array $cycles = null,
        ?int $except = null,
        ?CarbonImmutable $until = null,
        ?Movements $selection = null,
        array $filters = [],
    ): Collection {
        $range = $month ? [($until ? $month : $month->startOfMonth())->toDateString(), ($until ?? $month->endOfMonth())->toDateString()] : null;
        $cutoff = $month === null ? $until?->toDateString() : null;
        $entries = DB::table('budget_fund_entries as e')
            ->join('budget_fund_cycles as c', 'c.id', '=', 'e.cycle_id')
            ->join('budget_funds as f', 'f.id', '=', 'c.fund_id')
            ->whereIn('e.project_id', $projects)
            ->when($cutoff, fn ($q) => $q->where('e.budget_month', '<=', $cutoff))
            ->when($range, fn ($q) => $q->whereBetween('e.budget_month', $range)->whereNotIn('e.kind', ['carry_in', 'carry_out']))
            ->when($filters['fund'] ?? null, fn ($q, $id) => $q->where('f.id', $id))
            ->when($filters['category'] ?? null, fn ($q, $id) => $q->where('f.category_id', $id))
            ->when(array_filter(array_intersect_key($filters, array_flip(['account', 'member', 'tag', 'event']))), fn ($q) => $q->whereRaw('1 = 0'))
            ->when($cycles, fn ($q) => $q->whereIn('e.cycle_id', $cycles))
            ->selectRaw("e.project_id, e.cycle_id, f.category_id, f.subcategory_id, DATE_FORMAT(e.budget_month, '%Y-%m') AS period,
                CASE e.kind WHEN 'carry_in' THEN 'carry_in' WHEN 'carry_out' THEN 'carry_out' WHEN ? THEN 'released_cents' WHEN ? THEN 'allocated_cents' ELSE 'reserved_cents' END AS effect,
                SUM(e.amount_cents) AS amount", [FundEntryKind::Release->value, FundEntryKind::Leftover->value])
            ->groupBy('e.project_id', 'e.cycle_id', 'f.category_id', 'f.subcategory_id', 'period', 'effect');

        $expenses = DB::table('budget_movement_links as l')
            ->join('movements as m', 'm.id', '=', 'l.movement_id')
            ->whereIn('l.project_id', $projects)->whereNotNull('l.cycle_id')->where('l.covered_cents', '>', 0)
            ->where('m.type', MovementType::Expense)->whereNull('m.trashed_at')
            ->when($except, fn ($q) => $q->where('m.id', '!=', $except))
            ->when($cycles, fn ($q) => $q->whereIn('l.cycle_id', $cycles));
        $payments = (clone $expenses)->when($range, fn ($q) => $q->whereBetween('m.occurred_on', $range))
            ->when($cutoff, fn ($q) => $q->where('m.occurred_on', '<=', $cutoff))
            ->when($selection, fn ($q) => $q->whereIn('m.id', clone $selection))
            ->selectRaw("l.project_id, l.cycle_id, m.category_id, m.subcategory_id, DATE_FORMAT(m.occurred_on, '%Y-%m') AS period,
                'covered_cents' AS effect, SUM(LEAST(l.covered_cents, COALESCE(m.budget_amount_cents, m.amount_cents))) AS amount")
            ->groupBy('l.project_id', 'l.cycle_id', 'm.category_id', 'm.subcategory_id', 'period');

        // El exceso se devuelve antes que la cobertura. Incluir el acumulado anterior incluso al consultar un solo mes.
        $refunds = $expenses->join('movements as r', 'r.original_movement_id', '=', 'm.id')
            ->whereNull('r.trashed_at')->where('r.type', MovementType::Refund)
            ->when($cutoff, fn ($q) => $q->where('r.occurred_on', '<=', $cutoff))
            ->when($range, fn ($q) => $q->whereBetween('r.occurred_on', $range))
            ->when($selection, fn ($q) => $q->whereIn('r.id', clone $selection))
            ->selectRaw("l.project_id, l.cycle_id, m.category_id, m.subcategory_id, DATE_FORMAT(r.occurred_on, '%Y-%m') AS period,
                r.amount_cents AS amount, CAST(COALESCE(m.budget_amount_cents, m.amount_cents) AS SIGNED) - CAST(l.covered_cents AS SIGNED) AS excess")
            ->selectSub(function (Builder $q) {
                $q->from('movements as prior')->selectRaw('COALESCE(SUM(prior.amount_cents), 0)')
                    ->whereColumn('prior.original_movement_id', 'm.id')->whereNull('prior.trashed_at')
                    ->whereRaw('(prior.occurred_on, prior.id) < (r.occurred_on, r.id)');
            }, 'previous');
        $restored = DB::query()->fromSub($refunds, 'returns_by_date')
            ->selectRaw("project_id, cycle_id, category_id, subcategory_id, period, 'replenished_cents' AS effect,
                SUM(GREATEST(0, CAST(amount AS SIGNED) - GREATEST(0, excess - previous))) AS amount")
            ->groupBy('project_id', 'cycle_id', 'category_id', 'subcategory_id', 'period');

        return $entries->unionAll($payments)->unionAll($restored)->get();
    }
}
