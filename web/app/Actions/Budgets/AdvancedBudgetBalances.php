<?php

declare(strict_types=1);

namespace App\Actions\Budgets;

use App\Enums\MovementType;
use App\Models\BudgetEvent;
use App\Models\BudgetFundCycle;
use App\Models\BudgetFundEntry;
use App\Models\Movement;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class AdvancedBudgetBalances
{
    public function __construct(private MonthlySpending $spending, private FundActivity $activity) {}

    /** Los pagos ya cubiertos consumen disponibilidad, pero no vuelven a generar cuotas. */
    public function cycle(BudgetFundCycle $cycle, ?CarbonImmutable $through = null): array
    {
        return $this->cycles($cycle->project_id, collect([$cycle]), $through)->get($cycle->id);
    }

    /** Agrupa reservas y pagos por ciclo para toda la lista de fondos del proyecto. */
    public function cycles(int $projectId, Collection $cycles, ?CarbonImmutable $through = null): Collection
    {
        $cycles = $cycles->whereStrict('project_id', $projectId)->keyBy('id');
        if ($cycles->isEmpty()) {
            return collect();
        }
        $ids = $cycles->keys();
        $entries = BudgetFundEntry::query()->where('project_id', $projectId)->whereIn('cycle_id', $ids)
            ->when($through, fn ($query) => $query->where('budget_month', '<=', $through->toDateString()))
            ->groupBy('cycle_id')
            ->selectRaw("cycle_id, SUM(IF(kind IN ('release', 'carry_out'), -CAST(amount_cents AS SIGNED), amount_cents)) AS reserved")
            ->selectRaw("SUM(IF(kind = 'carry_in', amount_cents, 0)) AS carried")
            ->toBase()->get()->keyBy('cycle_id');
        $expenses = $this->expenses($projectId, $through)->whereIn('cycle_id', $ids)->groupBy('cycle_id')
            ->selectRaw('cycle_id, SUM(net) AS paid, SUM(LEAST(net, covered_cents)) AS covered')->get()->keyBy('cycle_id');

        return $cycles->map(function (BudgetFundCycle $cycle) use ($through, $entries, $expenses) {
            $started = ! $through || $cycle->start_month->toDateString() <= $through->toDateString();
            $entry = $entries->get($cycle->id);
            $opening = $started ? $cycle->opening_cents : 0;
            $reserved = $opening + (int) ($entry->reserved ?? 0);
            $totals = $expenses->get($cycle->id);

            return [
                'opening_cents' => $opening + (int) ($entry->carried ?? 0),
                ...$this->balance($cycle, $reserved, (int) ($totals->covered ?? 0), (int) ($totals->paid ?? 0)),
            ];
        });
    }

    private function balance(BudgetFundCycle $cycle, int $reserved, int $covered, int $paid): array
    {
        return [
            'reserved_cents' => $reserved,
            'paid_cents' => $paid,
            'covered_cents' => $covered,
            'available_cents' => $reserved - $covered,
            'pending_cents' => max(0, $cycle->target_cents - $reserved - ($paid - $covered)),
        ];
    }

    /** Un ingreso posterior no permite liberar dinero que ya se había gastado en un mes intermedio. */
    public function releasable(BudgetFundCycle $cycle, CarbonImmutable $month): int
    {
        $balances = $this->activity->balances($cycle->project_id, collect([$cycle]))[$cycle->id];
        $available = 0;
        foreach ($balances as $period => $balance) {
            $available = $period <= $month->format('Y-m') ? $balance : min($available, $balance);
        }

        return max(0, $available);
    }

    /** Las fechas del evento no excluyen billetes anticipados ni devoluciones posteriores. */
    public function event(BudgetEvent $event): array
    {
        return $this->events($event->project_id, collect([$event->load('limits')]))->get($event->id);
    }

    /** Un cálculo agrupado para las tarjetas. Los límites de categoría son independientes del total. */
    public function events(int $projectId, Collection $events): Collection
    {
        $events = $events->whereStrict('project_id', $projectId)->keyBy('id');
        if ($events->isEmpty()) {
            return collect();
        }
        $rows = $this->expenses($projectId)->whereIn('event_id', $events->keys())
            ->groupBy('event_id', 'category_id')->selectRaw('event_id, category_id, SUM(net) AS spent')
            ->get()->groupBy('event_id');

        return $events->map(function (BudgetEvent $event) use ($rows) {
            $categories = $rows->get($event->id, collect())->pluck('spent', 'category_id')->map(fn ($amount) => (int) $amount);
            $spent = $categories->sum();

            return [
                'spent_cents' => $spent,
                'remaining_cents' => $event->limit_cents - $spent,
                'by_category' => $categories,
                'remaining_by_category' => $event->limits->pluck('limit_cents', 'category_id')
                    ->map(fn ($limit, $id) => $limit - $categories->get($id, 0)),
            ];
        });
    }

    /** Proyección para el presupuesto. El saldo inicial y el reparto del cierre no son gasto del mes. */
    public function month(Project $project, CarbonImmutable $month): array
    {
        $usage = $this->spending->handle($project, $month);
        $funds = $usage['funds'];

        return [
            'base_cents' => $usage['baseCents'],
            'reserved_cents' => $funds['reserved_cents'] - $funds['released_cents'],
            'covered_cents' => $funds['covered_cents'] - $funds['replenished_cents'],
            'spent_cents' => $usage['spentCents'],
            'allocated_cents' => $funds['allocated_cents'],
        ];
    }

    /** Una fila por gasto. No se suman dos veces los gastos vinculados a un evento y a un fondo. */
    private function expenses(int $projectId, ?CarbonImmutable $through = null): Builder
    {
        $date = $through?->toDateString();
        $linked = Movement::query()->join('budget_movement_links as link', 'link.movement_id', '=', 'movements.id')
            ->where('link.project_id', $projectId)->where('movements.project_id', $projectId)
            ->where('movements.type', MovementType::Expense)->whereNull('movements.trashed_at')
            ->when($date, fn ($query) => $query->where('movements.occurred_on', '<=', $date))
            ->select('link.cycle_id', 'link.event_id', 'link.covered_cents', 'movements.category_id')
            ->selectRaw('COALESCE(movements.budget_amount_cents, movements.amount_cents) AS own_amount')
            ->withSum(['refunds as refunded' => fn ($query) => $query->whereNull('trashed_at')
                ->when($date, fn ($query) => $query->where('occurred_on', '<=', $date))], 'amount_cents');
        $net = DB::query()->fromSub($linked, 'expenses')->select('cycle_id', 'event_id', 'covered_cents', 'category_id')
            ->selectRaw('GREATEST(0, CAST(own_amount AS SIGNED) - COALESCE(refunded, 0)) AS net');

        return DB::query()->fromSub($net, 'linked_expenses');
    }
}
