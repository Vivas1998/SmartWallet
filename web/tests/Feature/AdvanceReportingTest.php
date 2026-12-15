<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\BuildMonthlyClosure;
use App\Actions\Projects\BuildProjectCardBudgetSummaries;
use App\Actions\Reports\BuildNetWorth;
use App\Actions\Reports\BuildProjectMonthSummary;
use App\Enums\AdvanceOperationKind as Kind;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAdvanceScenario;
use Tests\TestCase;

class AdvanceReportingTest extends TestCase
{
    use CreatesAdvanceScenario;
    use RefreshDatabase;

    public function test_cross_year_recoveries_follow_the_original_expense_but_cash_follows_the_receiving_account(): void
    {
        $advance = $this->advance(5500);
        $refund = $this->movement(3000, '2025-12-31', 'income');
        $this->record(Kind::Reimbursement, 3000, '2025-12-31', movementId: $refund->id);
        $other = $this->bank->replicate()->fill(['name' => 'Otra cuenta', 'initial_balance_cents' => 0]);
        $other->save();
        $income = $this->movement(4000, '2026-01-10', 'income', $other);
        $this->record(Kind::LinkedIncome, 2500, movementId: $income->id);

        $december = $this->reports->month($this->project, CarbonImmutable::parse('2025-12-01'));
        self::assertSame(5500, $december['paid_cents']);
        self::assertSame(3000, $december['received_cash_cents']);
        self::assertSame(0, $december['income_cents']);
        self::assertSame(0, $december['expense_cents']);
        self::assertSame(100000, $december['remaining_cents']);
        self::assertCount(0, $december['categories']);
        self::assertSame(2500, $december['advances']['closing']);
        self::assertSame(2500, $this->reports->year($this->project, 2025)['advances']['closing']);
        $year = $this->reports->year($this->project, 2026);
        self::assertSame(2500, $year['advances']['opening']);
        self::assertSame(2500, $year['advances']['collected']);
        self::assertSame(0, $year['advances']['closing']);
        self::assertSame(1500, $year['income_cents']);
        self::assertSame(4000, $year['received_cash_cents']);
        $original = $this->reports->year($this->project, 2026, ['account' => $this->bank->id]);
        self::assertSame(2500, $original['advances']['collected']);
        self::assertSame(0, $original['received_cash_cents']);
        $receiving = $this->reports->year($this->project, 2026, ['account' => $other->id]);
        self::assertSame(0, $receiving['advances']['collected']);
        self::assertSame(4000, $receiving['received_cash_cents']);

        $this->get(route('reports.monthly', [$this->project, 'month' => '2025-12']))->assertOk()
            ->assertSee('Adelantos y compensaciones')->assertSee('focus='.$advance->id);
        $this->get(route('reports.annual', [$this->project, 'year' => 2026]))->assertOk()
            ->assertSee('Pendiente al cierre de cada mes')->assertSee('Cuenta común');
        $this->get(route('reports.compare', [$this->project, 'mode' => 'months', 'periods' => ['2025-12', '2026-01']]))->assertOk();
    }

    public function test_a_single_charge_split_over_two_advances_reaches_every_budget_and_the_right_month(): void
    {
        $this->advance(4500);
        $this->advance(7500, '2025-12-10');
        $child = $this->project->categories()->where('type', 'expense')->whereNotNull('parent_id')->firstOrFail();
        $february = CarbonImmutable::parse('2026-02-01');
        $op = $this->record(Kind::Contribution, 10000, budgetMonth: $february, categoryId: $child->parent_id, subcategoryId: $child->id);
        self::assertCount(2, $op->allocations);
        $this->movement(500, '2026-02-02');
        $year = $this->reports->year($this->project, 2026);
        self::assertSame(12000, $year['advances']['opening']);
        self::assertSame(10000, $year['advances']['offset']);
        self::assertSame(2000, $year['advances']['closing']);
        self::assertSame(2000, $year['months'][0]['advances']['closing']);
        self::assertSame(0, $year['months'][0]['expense_cents']);
        self::assertSame(10500, $year['months'][1]['expense_cents']);
        self::assertSame(10500, $year['categories']->sum('expense_cents'));
        self::assertSame(10500, $year['expense_cents']);
        self::assertSame(-10500, $year['balance_cents']);
        self::assertSame(500, $year['paid_cents']);
        self::assertSame(10000, $this->reports->year($this->project, 2026, ['category' => $child->parent_id])['advances']['charged']);
        self::assertSame(0, $this->reports->year($this->project, 2026, ['account' => $this->bank->id])['advances']['charged']);
        self::assertSame(0, $this->reports->year($this->project, 2026, ['member' => User::factory()->create()->id])['advances']['charged']);
        self::assertSame(10500, app(BuildProjectMonthSummary::class)->handle($this->project, $february)['expense_cents']);
        $another = Project::factory()->for($this->owner, 'creator')->create();
        $cards = app(BuildProjectCardBudgetSummaries::class)->handle($this->project->newCollection([$this->project, $another]), $february);
        self::assertSame(89500, $cards[$this->project->id]['remaining_cents']);
        self::assertSame(0, $cards[$another->id]['expense_cents']);
        self::assertSame(0, array_sum($this->reports->year($another, 2026)['advances']));

        $params = [$this->project, 'month' => '2026-02'];
        $this->get(route('budgets.index', $params))->assertOk()->assertViewHas('spentCents', 10500)
            ->assertViewHas('advanceCharges', 10000)->assertViewHas('remainingCents', 89500)
            ->assertViewHas('spentBySubcategory', fn ($spent) => $spent[$child->id] === 10000)
            ->assertViewHas('spentByCategory', fn ($spent) => $spent[$child->parent_id] >= 10000);
        $this->get(route('movements.index', $params))->assertOk()->assertSee('contribution='.$op->id);
        $this->get(route('movements.index', $params + ['account' => $this->bank->id]))->assertOk()->assertDontSee('contribution='.$op->id);
        $this->get(route('reports.monthly', $params))->assertOk()->assertSee('contribution='.$op->id);
        $this->get(route('calendar.index', $params))->assertOk()
            ->assertViewHas('summary', fn ($summary) => $summary['actual_remaining_cents'] === 89500);
        $this->get(route('projects.show', $this->project))->assertOk();
    }

    public function test_calendar_uses_only_the_personal_share_and_unbudgeted_offsets_never_become_expenses(): void
    {
        $advance = $this->advance(3000, '2025-12-10', 5500);
        $advance->movement->update(['show_in_calendar' => true]);
        $this->record(Kind::Contribution, 2000);
        $this->get(route('calendar.index', [$this->project, 'month' => '2025-12']))->assertOk()
            ->assertViewHas('summary', fn ($summary) => $summary['calendar_expense_cents'] === 2500
                && $summary['actual_expense_cents'] === 2500 && $summary['actual_remaining_cents'] === 97500);
        $december = $this->reports->month($this->project, CarbonImmutable::parse('2025-12-10'));
        self::assertSame(2500, $december['categories']->sole()['expense_cents']);
        self::assertSame(5500, $december['paid_cents']);
        $year = $this->reports->year($this->project, 2026);
        self::assertSame(0, $year['expense_cents']);
        self::assertSame(2000, $year['advances']['offset']);
        self::assertSame(1000, $year['advances']['closing']);
        self::assertSame(1000, $year['months'][1]['advances']['opening']);
        self::assertSame(1000, $year['months'][1]['advances']['closing']);
        $this->get(route('reports.monthly', [$this->project, 'month' => '2026-02']))->assertOk()
            ->assertSee('Por recuperar al cierre')->assertDontSee('Ver operaciones e imputaciones');
    }

    public function test_difference_payment_affects_the_bank_but_never_charges_a_second_budget(): void
    {
        $this->advance(8000);
        $op = $this->record(Kind::Contribution, 10000, budgetMonth: CarbonImmutable::parse('2026-01-01'), categoryId: $this->category->id);
        $payment = $this->movement(2000, '2026-02-01');
        $this->record(Kind::DifferencePayment, 2000, '2026-02-01', movementId: $payment->id, contributionId: $op->id);
        $year = $this->reports->year($this->project, 2026);
        self::assertSame(8000, $year['advances']['offset']);
        self::assertSame(0, $year['advances']['closing']);
        self::assertSame(10000, $year['expense_cents']);
        self::assertSame(10000, $year['months'][0]['expense_cents']);
        self::assertSame(0, $year['months'][1]['expense_cents']);
        $cards = app(BuildProjectCardBudgetSummaries::class)->handle($this->project->newCollection([$this->project]), CarbonImmutable::parse('2026-01-01'));
        self::assertSame(90000, $cards[$this->project->id]['remaining_cents']);
        self::assertSame(2000, $year['months'][1]['paid_cents']);
        self::assertSame(190000, $this->bank->currentBalanceCents());
        self::assertSame(2000, $year['advances']['difference_paid']);
        $this->get(route('reports.monthly', [$this->project, 'month' => '2026-02']))->assertOk()
            ->assertSee('Pagos reales')->assertSee('Pago de diferencia')->assertSee('contribution='.$op->id);
        self::assertSame(0, $this->reports->month($this->project, CarbonImmutable::parse('2026-03-01'))['advances']['opening']);
    }

    public function test_retroactive_charge_warns_about_an_existing_closure_without_reversing_the_transfer(): void
    {
        $advance = $this->advance(5500);
        $savings = $this->bank->replicate()->fill(['type' => 'savings', 'name' => 'Ahorro', 'initial_balance_cents' => 0]);
        $savings->save();
        $this->post(route('budgets.closure.store', $this->project), [
            'month' => '2025-12', 'amount' => '990,00', 'financial_account_id' => $this->bank->id,
            'destination_account_id' => $savings->id, 'occurred_on' => '2026-02-10',
        ])->assertSessionHasNoErrors();
        $december = CarbonImmutable::parse('2025-12-01');
        $op = $this->record(Kind::AssumedExpense, 2500, '2026-02-15', allocations: [$advance->id => 2500],
            budgetMonth: $december, categoryId: $this->category->id);
        $closure = app(BuildMonthlyClosure::class)->handle($this->project, $december);
        self::assertSame(1500, $closure['overallocated_cents']);
        self::assertSame(99000, $savings->currentBalanceCents());
        $this->get(route('budgets.closure', [$this->project, 'month' => '2025-12']))->assertOk()->assertSee('Se destinó más dinero');
        $previous = $this->reports->year($this->project, 2025);
        self::assertSame(2500, $previous['expense_cents']);
        self::assertSame(5500, $previous['advances']['closing']);
        $current = $this->reports->year($this->project, 2026);
        self::assertSame(0, $current['expense_cents']);
        self::assertSame(2500, $current['advances']['assumed']);
        self::assertSame(3000, $current['advances']['closing']);
        $op->forceFill(['voided_at' => now(), 'voided_by_user_id' => $this->owner->id])->save();
        self::assertSame(0, app(BuildMonthlyClosure::class)->handle($this->project, $december)['overallocated_cents']);
        self::assertSame(5500, $this->reports->year($this->project, 2026)['advances']['closing']);
    }

    public function test_net_worth_opt_in_is_personal_per_project_and_recovery_only_replaces_the_receivable(): void
    {
        $this->advance(5500);
        $worth = app(BuildNetWorth::class);
        $reader = User::factory()->create();
        $this->project->memberships()->create(['user_id' => $reader->id, 'role' => 'reader', 'joined_at' => now(), 'added_by_user_id' => $this->owner->id]);
        $url = route('net-worth.advances', $this->project);
        $this->get(route('net-worth.show', $this->project))->assertOk()->assertSee('Incluir en mi patrimonio');
        $this->actingAs($reader)->patch($url, ['include_advances' => 1, 'archived' => 1])
            ->assertRedirect(route('net-worth.show', [$this->project, 'archived' => 1]));
        $this->get(route('projects.show', $this->project))->assertOk()->assertViewHas('worth', fn ($w) => $w['net_cents'] === 200000);
        self::assertSame(194500, $worth->handle($this->project, viewer: $this->owner)['net_cents']);
        $other = Project::factory()->for($reader, 'creator')->create();
        $other->memberships()->create(['user_id' => $reader->id, 'role' => 'owner', 'joined_at' => now(), 'added_by_user_id' => $reader->id]);
        self::assertFalse($worth->handle($other, viewer: $reader)['includeAdvances']);
        $refund = $this->movement(3000, '2026-01-10', 'income');
        $this->record(Kind::Reimbursement, 3000, movementId: $refund->id);
        $after = $worth->handle($this->project, viewer: $reader);
        self::assertSame(2500, $after['pending_cents']);
        self::assertSame(197500, $after['without_advances_cents']);
        self::assertSame(200000, $after['net_cents']);
        $this->get(route('net-worth.show', $this->project))->assertOk()->assertSee('Excluir de mi patrimonio');
        $this->patch($url, ['include_advances' => 'oops'])->assertSessionHasErrors('include_advances');
        $this->patch($url, ['include_advances' => 0])->assertSessionHasNoErrors();
        self::assertSame(197500, $worth->handle($this->project, viewer: $reader)['net_cents']);
        $this->actingAs(User::factory()->create())->patch($url, ['include_advances' => 1])->assertForbidden();
        $this->project->update(['archived_at' => now()]);
        $this->actingAs($reader)->patch($url, ['include_advances' => 1])->assertSessionHasErrors('project');
        $this->get(route('net-worth.show', $this->project))->assertOk()->assertDontSee('Incluir en mi patrimonio');
    }
}
