<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\AdvancedBudgetBalances;
use App\Actions\Budgets\GenerateDueBudgetFunds;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesBudgetPayments;
use Tests\TestCase;

class AdvancedBudgetAcceptanceTest extends TestCase
{
    use CreatesBudgetPayments, RefreshDatabase;

    public static function insurancePayments(): array
    {
        return [
            'queda saldo' => ['450', 4000, 3000],
            'importe exacto' => ['480', 4000, 0],
            'exceso de gasto' => ['520', 8000, 0],
        ];
    }

    #[DataProvider('insurancePayments')]
    public function test_annual_insurance_from_creation_through_renewal(string $price, int $decemberConsumption, int $left): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-01 10:00', 'Europe/Madrid'));
        $this->post(route('budgets.funds.store', $this->project), [
            'name' => 'Seguro del coche', 'color' => '#147d68', 'icon' => 'car', 'category_id' => $this->category->id,
            'target' => '480', 'start_month' => '2026-01', 'due_on' => '2026-12-15', 'frequency' => '12', 'auto_renew' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $fund = $this->project->budgetFunds()->sole();
        $cycle = $fund->cycles()->sole();
        $generator = app(GenerateDueBudgetFunds::class);
        self::assertSame(1, $generator->handle()['reserved']);
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Europe/Madrid'));
        $this->artisan('smartwallet:generate-funds', ['--recovery' => true])->assertSuccessful();
        self::assertSame(0, $generator->handle(true)['reserved']);
        self::assertSame(12, $cycle->entries()->where('amount_cents', 4000)->count());
        self::assertSame(200000, $this->bank->currentBalanceCents());
        $this->assertDatabaseCount('movements', 0);

        $this->actingAs($this->member('member'))->post(route('movements.store', $this->project),
            $this->data(null, $cycle, ['concept' => 'Prima anual', 'amount' => $price, 'occurred_on' => '2026-12-15'])
        )->assertSessionHasNoErrors()->assertRedirect();
        $expense = $this->project->movements()->sole();
        $paid = (int) $price * 100;
        self::assertSame(min(48000, $paid), $expense->budgetLink->covered_cents);
        self::assertSame(200000 - $paid, $this->bank->currentBalanceCents());
        $this->get(route('budgets.index', [$this->project, 'month' => '2026-12']))->assertOk()
            ->assertViewHas('spentCents', $decemberConsumption)->assertViewHas('remainingCents', 100000 - $decemberConsumption);
        $balances = app(AdvancedBudgetBalances::class);
        self::assertSame($left, $balances->cycle($cycle)['available_cents']);

        $this->travelTo(CarbonImmutable::parse('2027-01-01 00:00', 'Europe/Madrid'));
        self::assertSame(1, $generator->handle()['renewed']);
        $next = $fund->cycles()->whereNull('closed_at')->sole();
        self::assertSame(4000, $balances->cycle($next)['available_cents']);
        if ($left) {
            $this->actingAs($this->owner)->get(route('budgets.funds.history', [$this->project, $fund, 'cycle' => $cycle->id]))
                ->assertOk()->assertViewHas('carryLimit', $left)->assertSeeText('Pasar saldo al ciclo siguiente');
            $this->post(route('budgets.funds.carry', [$this->project, $fund]), [
                'cycle_id' => $cycle->id, 'next_cycle_id' => $next->id, 'amount' => '30', 'request_id' => (string) Str::uuid(),
            ])->assertSessionHasNoErrors()->assertRedirect();
        }
        self::assertSame(4000 + $left, $balances->cycle($next)['available_cents']);
        self::assertSame(0, $balances->cycle($cycle)['available_cents']);
        $year = $this->get(route('reports.annual', [$this->project, 'year' => '2026']))->assertOk()->viewData('report');
        self::assertSame($paid, $year['expense_cents']);
        self::assertSame(44000 + $decemberConsumption, $year['consumed_cents']);
        self::assertSame(200000 - $paid, $this->bank->currentBalanceCents());
        $this->assertDatabaseCount('account_entries', 1);
    }

    public function test_advance_tickets_charge_the_event_and_leave_the_monthly_budget_intact(): void
    {
        $cycle = $this->cycle(90000);
        $event = $this->event($cycle);
        $payment = $this->pay($event, $cycle);
        self::assertSame([$event->tag_id], $payment->tags()->pluck('tags.id')->all());
        $balances = app(AdvancedBudgetBalances::class);
        self::assertSame(90000, $balances->event($event)['remaining_cents']);
        self::assertSame(30000, $balances->cycle($cycle)['available_cents']);
        self::assertSame(60000, $balances->cycle($cycle)['pending_cents']);
        $this->get(route('budgets.index', [$this->project, 'month' => '2026-02']))->assertOk()->assertViewHas('remainingCents', 100000);
        $this->travelTo(CarbonImmutable::parse('2026-08-01 10:00', 'Europe/Madrid'));
        $closure = $this->get(route('budgets.closure', [$this->project, 'month' => '2026-02']))->assertOk()->viewData('summary');
        self::assertSame(100000, $closure['remaining_cents']);
        self::assertSame(60000, $closure['expense_cents']);
        self::assertSame(140000, $this->bank->currentBalanceCents());
        $this->assertDatabaseCount('budget_movement_links', 1);
    }
}
