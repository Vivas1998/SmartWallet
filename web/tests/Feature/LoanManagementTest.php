<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Calendar\BuildMonthlyCalendar;
use App\Actions\Loans\GenerateDueLoans;
use App\Actions\Recurrences\GenerateDueRecurrences;
use App\Actions\Reports\BuildFinancialReport;
use App\Actions\Reports\BuildProjectMonthSummary;
use App\Models\Loan;
use App\Models\Project;
use App\Models\User;
use App\Services\Loans\Amortization;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoanManagementTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    private User $member;

    private array $fields;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-03-31 12:00:00', 'Europe/Madrid'));
        $this->owner = User::factory()->create();
        $this->member = User::factory()->create();
        $this->project = Project::factory()->for($this->owner, 'creator')->create();
        foreach (['owner' => $this->owner, 'member' => $this->member] as $role => $user) {
            $this->project->memberships()->create(['user_id' => $user->id, 'role' => $role, 'added_by_user_id' => $this->owner->id, 'joined_at' => now()]);
        }
        $account = $this->project->financialAccounts()->create(['name' => 'Banco', 'type' => 'checking', 'initial_balance_cents' => 0, 'initial_balance_date' => '2025-01-01', 'created_by_user_id' => $this->owner->id]);
        $category = $this->project->categories()->create(['name' => 'Transporte', 'type' => 'expense', 'color' => '#147d68', 'icon' => 'cart', 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id]);
        $this->fields = ['name' => 'Coche', 'kind' => 'car', 'icon' => 'car', 'color' => '#147d68', 'origin' => 'existing', 'started_on' => '2025-01-01',
            'original' => '15.000,00', 'opening' => '12000', 'rate' => '6', 'months' => 48, 'next_on' => '2026-01-31', 'rate_type' => 'fixed',
            'budget_mode' => 'full', 'fee_type' => 'percent', 'financial_account_id' => $account->id, 'category_id' => $category->id];
        $this->actingAs($this->owner);
    }

    private function loan(array $overrides = []): Loan
    {
        $this->post(route('loans.store', $this->project), $overrides + $this->fields)->assertSessionHasNoErrors()->assertRedirect();

        return $this->project->loans()->sole();
    }

    private function pay(Loan $loan, array $overrides = [])
    {
        return $this->post(route('loans.pay', [$this->project, $loan]), $overrides + [
            'kind' => 'instalment', 'revision' => $loan->revision, 'date' => '2026-01-31', 'amount' => '281,82', 'interest' => '60',
            'account' => $this->fields['financial_account_id'],
        ]);
    }

    public function test_schedules_simulations_and_public_project_views(): void
    {
        $loan = $this->loan();
        $math = app(Amortization::class);
        $base = $math->plan($loan);
        $this->assertSame(28182, $base['first']);
        $this->assertSame(152740, $base['interest']);
        $this->assertSame(28186, $base['rows'][47]['amount']);
        $this->assertSame(0, $base['rows'][47]['balance']);
        $this->assertSame('2026-02-28', $base['rows'][1]['date']->toDateString());
        $this->assertSame('2026-03-31', $base['rows'][2]['date']->toDateString());
        $this->assertSame(23485, $math->plan($loan, 200000, 'payment')['first']);
        $this->assertSame(40, $math->plan($loan, 200000, 'term')['months']);
        foreach (['show', 'edit', 'payment', 'simulate'] as $page) {
            $this->get(route('loans.'.$page, [$this->project, $loan]))->assertOk()->assertSee('Coche');
        }
        $this->get(route('loans.create', $this->project))->assertOk();
        $this->get(route('loans.index', $this->project))->assertOk()->assertSee('12.000,00 €');
        $this->get(route('loans.simulate', [$this->project, $loan, 'extra' => '2000', 'offset' => 0, 'every' => 0]))
            ->assertOk()->assertSee('254,58 €')->assertSee('491,49 €');
        $this->get(route('loans.payment', [$this->project, $loan, 'kind' => 'extra']))->assertOk();
        $this->get(route('loans.payment', [$this->project, $loan, 'kind' => 'history']))->assertOk();
        $this->assertDatabaseCount('movements', 0);
    }

    public function test_periodic_simulations_apply_fees_only_on_actual_extra_payments(): void
    {
        $loan = $this->loan(['rate' => '0', 'fee' => '1,25']);
        $math = app(Amortization::class);
        $annual = $math->plan($loan, 100000, 'term', 2, 12);
        $this->assertSame(0, $annual['interest']);
        $this->assertSame(0, $annual['rows'][0]['extra']);
        $this->assertSame(100000, $annual['rows'][1]['extra']);
        $this->assertSame(1250, $annual['rows'][13]['fee']);
        $monthly = $math->plan($loan, 10000, 'term', 0, 1);
        $this->assertLessThan(48, $monthly['months']);
        $this->assertSame(1200000, array_sum(array_column($monthly['rows'], 'capital')) + $monthly['advanced']);
        $this->assertSame(0, $math->plan($loan, 1200000)['months']);
        $this->assertSame(1200000, $loan->fresh()->remaining_cents);
    }

    public function test_receipt_debits_the_bank_once_and_reports_only_selected_budget_share(): void
    {
        $loan = $this->loan(['budget_mode' => 'cost']);
        $month = CarbonImmutable::parse('2026-01-01');
        $this->get(route('calendar.index', [$this->project, 'month' => '2026-01', 'day' => '2026-01-31']))
            ->assertOk()->assertSee('Cuota · Coche')->assertViewHas('summary', fn ($summary) => $summary['pending_expense_cents'] === 6000);
        $this->actingAs($this->member);
        $this->pay($loan)->assertSessionHasNoErrors();
        $this->pay($loan)->assertSessionHasErrors('revision');
        $this->assertSame(1177818, $loan->fresh()->remaining_cents);
        $this->assertDatabaseHas('account_entries', ['signed_amount_cents' => -28182]);
        $this->assertDatabaseCount('account_entries', 1);
        $report = app(BuildFinancialReport::class)->month($this->project, $month);
        $this->assertSame(6000, $report['expense_cents']);
        $this->assertSame(22182, $report['principal_cents']);
        $this->assertSame(6000, $report['categories']->first()['expense_cents']);
        $analysis = $this->get(route('reports.spending', [$this->project, 'mode' => 'custom',
            'from' => '2026-01-01', 'to' => '2026-01-31', 'reference_from' => '2025-12-01', 'reference_to' => '2025-12-31',
        ]))->assertOk()->viewData('analysis')['summary']['current'];
        $this->assertSame(6000, $analysis['other_cents']);
        $this->assertSame(0, $analysis['total_purchases']);
        $this->assertNull($analysis['ticket_cents']);
        $this->get(route('reports.detail', [$this->project, 'metric' => 'other_cents', 'source' => 'spending',
            'item' => 0, 'mode' => 'custom', 'from' => '2026-01-01', 'to' => '2026-01-31',
            'reference_from' => '2025-12-01', 'reference_to' => '2025-12-31',
        ]))->assertOk()->assertSee('Movimiento original de 281,82 €')
            ->assertViewHas('entries', fn ($entries) => (int) $entries->sole()->amount === 6000);
        $this->assertSame(6000, app(BuildProjectMonthSummary::class)->handle($this->project, $month)['expense_cents']);
        $payment = $this->get(route('reports.indicators', [$this->project, 'indicator' => 'loan_payment_rate',
            'source' => 'loan_payments', 'month' => '2026-01',
        ]))->assertOk()->assertSee('281,82 €');
        $this->assertSame(28182, $payment->viewData('entries')->sum('amount'));
        $this->assertSame(6000, $payment->viewData('current')['report']['expense_cents']);
        $this->assertSame(28182, $payment->viewData('current')['report']['loan_payments']);
        $this->get(route('reports.money-flow', [$this->project, 'month' => '2026-01', 'group' => 'loans']))
            ->assertOk()->assertViewHas('balanced', true)->assertSee('281,82 €')
            ->assertViewHas('rows', fn ($rows) => $rows['loans']['cash'] === -28182 && $rows['loans']['consumed'] === 6000);
        $events = app(BuildMonthlyCalendar::class)->handle($this->project, $month)['events'];
        $this->assertCount(1, $events);
        $this->assertSame('completed', $events[0]['status']);
        $this->get(route('movements.index', [$this->project, 'month' => '2026-01']))->assertOk()->assertSee('Ver crédito');
        $this->delete(route('movements.destroy', [$this->project, $loan->payments()->sole()]))->assertSessionHasErrors('movement');
        $this->assertDatabaseHas('audit_logs', ['subject_type' => 'loan', 'action' => 'instalment', 'actor_user_id' => $this->member->id]);
    }

    public function test_net_worth_counts_only_outstanding_principal_and_the_actual_bank_balance(): void
    {
        $loan = $this->loan(['origin' => 'new', 'original' => '12000', 'fund' => 1, 'budget_mode' => 'none']);
        $url = route('net-worth.show', $this->project);
        $this->get($url)->assertOk()->assertSee(route('loans.show', [$this->project, $loan]))
            ->assertViewHas('worth', fn ($w) => $w['net_cents'] === 0 && $w['totals']['loans'] === 1200000);

        $this->pay($loan)->assertSessionHasNoErrors();
        $this->get($url)->assertSee('11.778,18 €')
            ->assertViewHas('worth', fn ($w) => $w['net_cents'] === -6000);

        $this->pay($loan->refresh(), ['kind' => 'extra', 'strategy' => 'term', 'amount' => '11778,18', 'interest' => '0', 'fee' => '10'])
            ->assertSessionHasNoErrors();
        $this->get($url)->assertDontSee(route('loans.show', [$this->project, $loan]))
            ->assertViewHas('worth', fn ($w) => $w['net_cents'] === -7000 && ! isset($w['totals']['loans']));

        $this->post(route('loans.undo', [$this->project, $loan]), ['revision' => $loan->refresh()->revision, 'confirm' => 1])
            ->assertSessionHasNoErrors();
        $this->get($url)->assertViewHas('worth', fn ($w) => $w['net_cents'] === -6000 && $w['totals']['loans'] === 1177818);
    }

    public function test_funding_early_repayment_settlement_and_reversal(): void
    {
        $loan = $this->loan(['origin' => 'new', 'original' => '12000', 'fund' => 1, 'fee' => '1']);
        $this->assertDatabaseHas('account_entries', ['signed_amount_cents' => 1200000]);
        $this->assertSame(0, app(BuildProjectMonthSummary::class)->handle($this->project, CarbonImmutable::parse('2025-01-01'))['income_cents']);
        $this->pay($loan, ['kind' => 'extra', 'strategy' => 'payment', 'amount' => '2000', 'interest' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(23485, $loan->refresh()->instalment_cents);
        $this->assertDatabaseHas('movements', ['loan_kind' => 'extra', 'fee_cents' => 2000, 'budget_amount_cents' => 2000]);
        $this->pay($loan, ['kind' => 'extra', 'strategy' => 'term', 'amount' => '10000', 'interest' => '0', 'fee' => '0', 'include_capital' => 1])->assertSessionHasNoErrors();
        $this->assertNull($loan->refresh()->next_on);
        $this->get(route('loans.index', $this->project))->assertOk()->assertSee('Mostrar finalizados');
        $this->post(route('loans.undo', [$this->project, $loan]), ['revision' => $loan->revision, 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1000000, $loan->refresh()->remaining_cents);
        $this->assertSame(2, $loan->payments()->count());
        $this->assertDatabaseCount('account_entries', 2);
    }

    public function test_linking_an_old_recurring_receipt_keeps_the_bank_and_opening_debt_and_can_pause_the_series(): void
    {
        $loan = $this->loan(['budget_mode' => 'none']);
        $series = $this->project->recurrenceTemplates()->create([
            'type' => 'expense', 'amount_cents' => 28182, 'concept' => 'Recibo antiguo', 'category_id' => $loan->category_id, 'financial_account_id' => $loan->financial_account_id,
            'frequency' => 'monthly', 'start_on' => '2025-12-31', 'next_occurrence_on' => '2025-12-31', 'anchor_day' => 31,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        app(GenerateDueRecurrences::class)->handle(CarbonImmutable::parse('2025-12-31'));
        $movement = $this->project->movements()->sole();
        $this->pay($loan, ['kind' => 'history', 'movement_id' => $movement->id, 'pause_series' => 1])->assertSessionHasNoErrors();
        $this->assertNotNull($series->fresh()->paused_at);
        $this->assertSame(1200000, $loan->refresh()->remaining_cents);
        $this->assertSame(0, $movement->fresh()->budget_amount_cents);
        $this->assertDatabaseCount('account_entries', 1);
        $events = app(BuildMonthlyCalendar::class)->handle($this->project, CarbonImmutable::parse('2025-12-01'))['events'];
        $this->assertCount(1, $events);
        $this->pay($loan, ['movement_id' => $movement->id])->assertSessionHasErrors('movement_id');
        $this->post(route('loans.undo', [$this->project, $loan]), ['revision' => $loan->revision, 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertNull($movement->fresh()->loan_id);
        $this->assertDatabaseCount('account_entries', 1);
        $this->pay($loan->fresh(), ['movement_id' => $movement->id])->assertSessionHasNoErrors();
        $this->assertSame(1177818, $loan->fresh()->remaining_cents);
        $this->assertDatabaseCount('account_entries', 1);
    }

    public function test_recovery_handles_month_ends_once_leaves_manual_loans_alone_and_preserves_paid_history_on_rate_change(): void
    {
        $loan = $this->loan(['rate_type' => 'variable']);
        $run = app(GenerateDueLoans::class);
        $this->assertSame(0, $run->handle(true));
        $loan->update(['automatic' => true]);
        $this->assertSame(3, $run->handle(true));
        $this->assertSame(0, $run->handle(true));
        $this->assertDatabaseHas('recurrence_recovery_notices', ['generated_count' => 3]);
        $this->assertSame('2026-04-30', $loan->refresh()->next_on->toDateString());
        $this->patch(route('loans.update', [$this->project, $loan]), ['revision' => $loan->revision, 'rate' => '3,125', 'next_on' => '2026-04-30', 'months' => 45] + $this->fields)->assertSessionHasNoErrors();
        $this->assertLessThan(28182, $loan->refresh()->instalment_cents);
        $this->assertSame(6000, $loan->payments()->oldest('loan_due_on')->first()->interest_cents);
        $this->assertSame(31, $loan->anchor_day);
    }

    public function test_isolation_permissions_and_archived_projects(): void
    {
        $loan = $this->loan(['automatic' => true]);
        $foreign = Project::factory()->for($this->owner, 'creator')->create();
        $foreign->memberships()->create(['user_id' => $this->owner->id, 'role' => 'owner', 'added_by_user_id' => $this->owner->id, 'joined_at' => now()]);
        $this->get(route('loans.show', [$foreign, $loan]))->assertNotFound();
        $this->post(route('loans.store', $foreign), $this->fields)->assertSessionHasErrors('financial_account_id');
        $this->actingAs(User::factory()->create())->get(route('loans.show', [$this->project, $loan]))->assertForbidden();
        $this->actingAs($this->member)->get(route('loans.simulate', [$this->project, $loan]))->assertOk();
        $this->get(route('loans.edit', [$this->project, $loan]))->assertForbidden();
        $this->pay($loan, ['kind' => 'extra'])->assertForbidden();
        $this->project->update(['archived_at' => now()]);
        $this->pay($loan)->assertForbidden();
        $this->assertSame(0, app(GenerateDueLoans::class)->handle());
        $this->assertDatabaseCount('movements', 0);
    }

    public function test_fixed_fee_and_shorter_term_match_the_simulator_and_full_budget_is_visible(): void
    {
        $loan = $this->loan(['fee_type' => 'fixed', 'fee' => '10']);
        $plan = app(Amortization::class)->plan($loan, 200000, 'term');
        $this->pay($loan, ['kind' => 'extra', 'strategy' => 'term', 'amount' => '2000', 'interest' => '0'])->assertSessionHasNoErrors();
        $this->assertSame($plan['months'], $loan->refresh()->months);
        $this->assertSame(1000, $plan['fees']);
        $this->assertSame(28182, $loan->instalment_cents);
        $this->pay($loan, ['interest' => '50'])->assertSessionHasNoErrors();
        $report = app(BuildFinancialReport::class)->year($this->project, 2026);
        $this->assertSame(29182, $report['expense_cents']);
        $this->assertSame(223182, $report['principal_cents']);
        $this->assertSame(5000, $report['interest_cents']);
        $this->assertSame(1000, $report['fee_cents']);
        $this->get(route('reports.annual', [$this->project, 'year' => 2026]))->assertOk()->assertSee('Capital devuelto');
        $this->get(route('budgets.index', [$this->project, 'month' => '2026-01']))->assertOk()->assertSee('291,82 €');
    }

    public function test_duplicate_pauses_automatic_payments_and_invalid_amounts_roll_back(): void
    {
        $loan = $this->loan(['automatic' => true]);
        $this->post(route('movements.store', $this->project), ['type' => 'expense', 'concept' => 'Recibo', 'amount' => '281,82', 'occurred_on' => '2026-01-31',
            'category_id' => $loan->category_id, 'financial_account_id' => $loan->financial_account_id])->assertSessionHasNoErrors();
        $this->assertSame(0, app(GenerateDueLoans::class)->handle());
        $this->assertFalse($loan->refresh()->automatic);
        $this->assertStringContainsString('duplicado', $loan->attention);
        $this->get(route('projects.show', $this->project))->assertOk()->assertSee('Registro automático pausado');
        $this->pay($loan, ['kind' => 'extra', 'strategy' => 'term', 'amount' => '13000'])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('account_entries', 1);
        $this->assertSame(1200000, $loan->fresh()->remaining_cents);
    }
}
