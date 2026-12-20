<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\BudgetEvent;
use App\Models\BudgetFundCycle;
use App\Models\Movement;

trait CreatesBudgetPayments
{
    use CreatesMovementBatch;

    private function cycle(int $opening = 90000, string $name = 'Vacaciones'): BudgetFundCycle
    {
        $fund = $this->project->budgetFunds()->create([
            'name' => $name, 'icon' => 'wallet', 'color' => '#147d68', 'auto_renew' => false,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);

        return $fund->cycles()->create([
            'project_id' => $this->project->id, 'start_month' => '2026-01-01', 'due_on' => '2026-12-31',
            'target_cents' => 150000, 'opening_cents' => $opening,
        ]);
    }

    private function definition(?BudgetFundCycle $cycle = null, string $name = 'Viaje a Italia'): array
    {
        return [
            'name' => $name, 'icon' => 'travel', 'color' => '#147d68', 'total_limit' => '1500',
            'starts_on' => '2026-07-12', 'ends_on' => '2026-07-16', 'fund_id' => $cycle?->fund_id,
        ];
    }

    private function event(?BudgetFundCycle $cycle = null, string $name = 'Viaje a Italia'): BudgetEvent
    {
        $this->post(route('budgets.events.store', $this->project), $this->definition($cycle, $name))->assertSessionHasNoErrors();

        return $this->project->budgetEvents()->latest('id')->firstOrFail();
    }

    private function data(?BudgetEvent $event, ?BudgetFundCycle $cycle = null, array $extras = []): array
    {
        return $extras + [
            'type' => 'expense', 'amount' => '600', 'occurred_on' => '2026-02-14', 'concept' => 'Billetes',
            'financial_account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'event_id' => $event?->id, 'fund_cycle_id' => $cycle?->id,
        ];
    }

    private function pay(BudgetEvent $event, ?BudgetFundCycle $cycle = null, array $extras = []): Movement
    {
        $this->post(route('movements.store', $this->project), $this->data($event, $cycle, $extras))
            ->assertRedirect()->assertSessionHasNoErrors();

        return $this->project->movements()->latest('id')->firstOrFail();
    }
}
