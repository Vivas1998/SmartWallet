<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Actions\Budgets\AdvancedBudgetBalances;
use App\Actions\Budgets\ExpenseBudgetLinks;
use App\Actions\Budgets\FundActivity;
use App\Actions\Budgets\FundPayments;
use App\Enums\MovementType;
use App\Models\BudgetFundCycle;
use App\Models\Project;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final readonly class BatchBudgetLinks
{
    public function __construct(
        private ExpenseBudgetLinks $links,
        private FundPayments $payments,
        private FundActivity $activity,
        private AdvancedBudgetBalances $balances,
    ) {}

    public function options(Project $project, Collection $rows): array
    {
        $expenses = $rows->every(fn ($row) => $row->type === MovementType::Expense);
        $first = $rows->min('occurred_on')->format('Y-m');
        $last = $rows->max('occurred_on')->format('Y-m');

        return [
            'events' => $expenses ? $this->links->events($project) : new Models,
            'cycles' => $expenses ? $this->payments->cycles($project)->filter(fn ($cycle) => $cycle->start_month->format('Y-m') <= $first
                && (! $cycle->lastPaymentMonth() || $cycle->lastPaymentMonth() >= $last)) : new Models,
            'hasEvent' => $expenses && $rows->contains(fn ($row) => (bool) $row->budgetLink?->event_id),
            'hasCycle' => $expenses && $rows->contains(fn ($row) => (bool) $row->budgetLink?->cycle_id),
        ];
    }

    /** Un solo destino por lote. Los pagos que ya están en ese ciclo mantienen la cobertura original. */
    public function plan(Project $project, Collection $rows, array $options, array $changes): array
    {
        $eventChoice = $changes['event_id'] ?? null;
        $cycleChoice = $changes['fund_cycle_id'] ?? null;
        $target = $cycleChoice && $cycleChoice !== 'clear' ? $options['cycles']->find($cycleChoice) : null;
        $balances = $target ? $this->activity->balances($project->id, collect([$target]))[$target->id] : [];
        $used = 0;
        $plans = [];
        // Sin devoluciones ni adelantos en el lote. Cada nueva cobertura reduce todos los saldos posteriores.
        foreach ($rows->sortBy([['occurred_on', 'asc'], ['id', 'asc']]) as $movement) {
            $link = $movement->budgetLink;
            $event = match ($eventChoice) {
                null => $link?->event,
                'clear' => null,
                default => $options['events']->find($eventChoice),
            };
            $cycle = $cycleChoice === null ? $link?->cycle : $target;
            $covered = $link?->covered_cents ?? 0;
            $diff = [];
            if ($event?->id !== $link?->event_id) {
                $diff[] = ['Evento o viaje', $link?->event?->name, $event?->name];
            }
            if ($cycle?->id !== $link?->cycle_id) {
                $covered = 0;
                if ($cycle) {
                    $own = $movement->budget_amount_cents ?? $movement->amount_cents;
                    if ($own <= 0) {
                        throw ValidationException::withMessages(['fund_cycle_id' => 'Solo se puede cubrir la parte propia de un gasto.']);
                    }
                    $month = $movement->occurred_on->format('Y-m');
                    $free = $this->payments->available($balances, $month, PHP_INT_MAX, []);
                    $covered = min($own, max(0, $free - $used));
                    $used += $covered;
                }
                $diff[] = ['Fondo y cobertura', $this->label($link?->cycle, $link?->covered_cents ?? 0), $this->label($cycle, $covered)];
            }
            $plans[$movement->id] = compact('event', 'cycle', 'covered', 'diff');
        }

        return $plans;
    }

    private function label(?BudgetFundCycle $cycle, int $covered): ?string
    {
        return $cycle ? $cycle->fund->name.' · '.$cycle->due_on->format('m/Y').' · '.number_format($covered / 100, 2, ',', '.').' €' : null;
    }

    /** Se revisan también los saldos de los destinos que perderán el pago. */
    public function impact(Project $project, Collection $changes): array
    {
        $events = $cycles = $eventDeltas = $fundDeltas = [];
        foreach ($changes as $row) {
            $expense = $row['movement'];
            $old = $expense->budgetLink;
            $amount = $expense->budget_amount_cents ?? $expense->amount_cents;
            foreach ([[$old?->event, -$amount], [$row['event'], $amount]] as [$event, $delta]) {
                if ($event) {
                    $events[$event->id] = $event;
                    $eventDeltas[$event->id] = ($eventDeltas[$event->id] ?? 0) + $delta;
                }
            }
            foreach ([[$old?->cycle, $old?->covered_cents], [$row['cycle'], -$row['covered']]] as [$cycle, $delta]) {
                if ($cycle) {
                    $cycles[$cycle->id] = $cycle;
                    $fundDeltas[$cycle->id] = ($fundDeltas[$cycle->id] ?? 0) + $delta;
                }
            }
        }

        $summary = [];
        $models = (new Models($events))->load('limits');
        foreach ($this->balances->events($project->id, $models) as $id => $totals) {
            $event = $events[$id];
            $before = $totals['spent_cents'];
            $summary[] = [
                'name' => 'Gasto · '.$event->name, 'limit' => $event->limit_cents,
                'before' => $before, 'after' => $before + $eventDeltas[$id],
            ];
        }
        foreach ($this->activity->balances($project->id, collect($cycles)) as $id => $balances) {
            $cycle = $cycles[$id];
            $before = end($balances);
            $summary[] = [
                'name' => 'Disponible · '.$cycle->fund->name.' · '.$cycle->due_on->format('m/Y'), 'limit' => null,
                'before' => $before, 'after' => $before + $fundDeltas[$id],
            ];
        }

        return $summary;
    }
}
