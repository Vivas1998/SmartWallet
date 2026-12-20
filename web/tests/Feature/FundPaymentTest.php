<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\AdvancedBudgetBalances;
use App\Actions\Budgets\BudgetFundLedger;
use App\Actions\Budgets\MonthlySpending;
use App\Actions\Projects\CreateProject;
use App\Enums\FundEntryKind;
use App\Models\BudgetFundCycle;
use App\Models\Movement;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class FundPaymentTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function cycle(int $opening = 48000, array $attributes = []): BudgetFundCycle
    {
        $fund = $this->project->budgetFunds()->create($attributes + [
            'name' => 'Seguro anual', 'icon' => 'shield', 'color' => '#147d68', 'auto_renew' => false,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);

        return $fund->cycles()->create([
            'project_id' => $this->project->id, 'start_month' => '2026-01-01', 'due_on' => '2026-12-31',
            'target_cents' => 48000, 'opening_cents' => $opening,
        ]);
    }

    private function data(?BudgetFundCycle $cycle, string $amount, array $changes = []): array
    {
        return $changes + [
            'type' => 'expense', 'amount' => $amount, 'occurred_on' => '2026-01-15', 'concept' => 'Póliza',
            'financial_account_id' => $this->bank->id, 'category_id' => $this->category->id, 'fund_cycle_id' => $cycle?->id,
        ];
    }

    private function pay(BudgetFundCycle $cycle, string $amount, array $changes = []): Movement
    {
        $this->post(route('movements.store', $this->project), $this->data($cycle, $amount, $changes))
            ->assertSessionHasNoErrors()->assertRedirect();

        return $this->project->movements()->latest('id')->firstOrFail();
    }

    private function refund(Movement $expense, string $amount, string $date = '2026-02-01'): Movement
    {
        $this->post(route('movements.refund.store', [$this->project, $expense]), [
            'amount' => $amount, 'occurred_on' => $date, 'concept' => 'Reintegro',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return $expense->refunds()->latest('id')->firstOrFail();
    }

    private function available(BudgetFundCycle $cycle): int
    {
        return app(AdvancedBudgetBalances::class)->cycle($cycle)['available_cents'];
    }

    private function usage(string $month = '2026-01'): array
    {
        return app(MonthlySpending::class)->handle($this->project, CarbonImmutable::parse($month.'-01'));
    }

    public function test_only_excess_and_this_months_reservation_consume_budget_but_full_payment_hits_account(): void
    {
        $cycle = $this->cycle(44000, ['category_id' => $this->category->id]);
        app(BudgetFundLedger::class)->post($this->project, $this->owner, $cycle->id, FundEntryKind::Manual,
            CarbonImmutable::parse('2026-01-01'), 4000, (string) Str::uuid());
        $this->actingAs($member = $this->member('member'));
        $expense = $this->pay($cycle, '520');
        self::assertSame(48000, $expense->budgetLink->covered_cents);
        self::assertSame($member->id, $expense->budgetLink->created_by_user_id);
        self::assertSame(0, $this->available($cycle));
        self::assertSame(148000, $this->bank->currentBalanceCents());
        self::assertSame(8000, $this->usage()['spentByCategory'][$this->category->id]);
        self::assertSame(8000, $this->usage()['spentWithoutSubcategory'][$this->category->id]);
        $this->get(route('budgets.index', [$this->project, 'month' => '2026-01']))
            ->assertOk()->assertViewHas('spentCents', 8000)->assertViewHas('remainingCents', 92000);
        $audit = $this->project->auditLogs()->where('subject_type', 'movement')->latest('id')->firstOrFail();
        self::assertSame(48000, $audit->after_values['covered_cents']);
        self::assertSame($cycle->id, $audit->after_values['fund_cycle_id']);
        self::assertFalse(Movement::query()->ordinaryManual()->whereKey($expense)->exists());
    }

    public function test_split_refunds_keep_prior_month_intact_and_replenish_only_after_excess(): void
    {
        $cycle = $this->cycle();
        $expense = $this->pay($cycle, '520');
        $this->refund($expense, '25', '2026-01-16');
        $partial = $this->refund($expense, '20');
        $this->refund($expense, '5');
        self::assertSame(1500, $this->usage()['spentCents']);
        $february = $this->usage('2026-02');
        self::assertSame(-1500, $february['spentCents']);
        self::assertSame(-1500, $february['spentByCategory'][$this->category->id]);
        self::assertSame(1000, $february['funds']['replenished_cents']);
        self::assertSame(1000, $this->available($cycle));
        $this->patch(route('movements.update', [$this->project, $partial]), [
            'amount' => '12', 'occurred_on' => '2026-02-10', 'concept' => 'Rectificación',
        ])->assertSessionHasNoErrors();
        self::assertSame(200, $this->available($cycle));
        self::assertSame(152200, $this->bank->currentBalanceCents());
    }

    public function test_edit_keeps_old_coverage_then_allows_a_different_fund_or_an_ordinary_expense(): void
    {
        $a = $this->cycle(3000);
        $b = $this->cycle(4500);
        $expense = $this->pay($a, '50');
        $url = route('movements.update', [$this->project, $expense]);
        app(BudgetFundLedger::class)->post($this->project, $this->owner, $a->id, FundEntryKind::Manual,
            CarbonImmutable::parse('2026-01-01'), 4000, (string) Str::uuid());
        $this->patch($url, $this->data($a, '50', ['concept' => 'Cambio de nombre']))->assertSessionHasNoErrors();
        self::assertSame(3000, $expense->refresh()->budgetLink->covered_cents);
        $this->patch($url, $this->data($b, '60'))->assertSessionHasNoErrors();
        self::assertSame(7000, $this->available($a));
        self::assertSame(0, $this->available($b));
        self::assertSame(5500, $this->usage()['spentCents']);
        $this->patch($url, $this->data($a, '80', ['fund_original' => (string) $a->id]))->assertSessionHasErrors('fund_cycle_id');
        $this->patch($url, $this->data(null, '60'))->assertSessionHasNoErrors();
        self::assertNull($expense->refresh()->budgetLink);
        self::assertSame(4500, $this->available($b));
        self::assertSame(10000, $this->usage()['spentCents']);
        self::assertSame(194000, $this->bank->currentBalanceCents());
    }

    public function test_only_personal_amount_can_be_covered_in_an_advance(): void
    {
        $cycle = $this->cycle();
        $options = ['has_advance' => 1, 'advance_party_id' => $this->party->id, 'advance_amount' => '80'];
        $expense = $this->pay($cycle, '100', $options);
        self::assertSame(2000, $expense->budgetLink->covered_cents);
        self::assertSame(0, $this->usage()['spentCents']);
        $this->patch(route('movements.update', [$this->project, $expense]), $this->data($cycle, '100', ['advance_amount' => '60'] + $options))
            ->assertSessionHasNoErrors();
        self::assertSame(4000, $expense->refresh()->budgetLink->covered_cents);
        $this->refund($expense, '30');
        self::assertSame(47000, $this->available($cycle));
        self::assertSame(0, $this->usage('2026-02')['spentCents']);
        self::assertSame(193000, $this->bank->currentBalanceCents());
    }

    public function test_backdated_payment_cannot_use_future_reservations_or_reuse_an_intermediate_balance(): void
    {
        $cycle = $this->cycle(10000);
        app(BudgetFundLedger::class)->post($this->project, $this->owner, $cycle->id, FundEntryKind::Manual,
            CarbonImmutable::parse('2026-02-01'), 8000, (string) Str::uuid());
        $this->pay($cycle, '120', ['occurred_on' => '2026-02-10']);
        $old = $this->pay($cycle, '150');
        self::assertSame(6000, $old->budgetLink->covered_cents);
        self::assertSame(9000, $this->usage()['spentCents']);
        self::assertSame(0, $this->available($cycle));
        $this->patch(route('movements.update', [$this->project, $old]), $this->data($cycle, '40'))->assertSessionHasNoErrors();
        self::assertSame(2000, $this->available($cycle));
    }

    public function test_trash_restores_coverage_and_never_uses_the_same_money_twice(): void
    {
        $cycle = $this->cycle(6000);
        $expense = $this->pay($cycle, '60');
        $params = [$this->project, $expense];
        $this->delete(route('movements.destroy', $params))->assertSessionHasNoErrors();
        self::assertSame(6000, $this->available($cycle));
        $other = $this->pay($cycle, '30');
        $this->post(route('movements.restore', $params))->assertSessionHasErrors('movement');
        self::assertNotNull($expense->refresh()->trashed_at);
        self::assertSame(197000, $this->bank->currentBalanceCents());
        $this->delete(route('movements.destroy', [$this->project, $other]))->assertSessionHasNoErrors();
        $this->post(route('movements.restore', $params))->assertSessionHasNoErrors();
        self::assertSame(0, $this->available($cycle));
        $refund = $this->refund($expense, '20');
        $this->pay($cycle, '20', ['occurred_on' => '2026-02-12']);
        $this->delete(route('movements.destroy', [$this->project, $refund]))->assertSessionHasErrors('movement');
        $this->patch(route('movements.update', [$this->project, $refund]), [
            'amount' => '10', 'occurred_on' => '2026-02-10', 'concept' => 'Corrección',
        ])->assertSessionHasErrors('movement');
        self::assertNull($refund->refresh()->trashed_at);
        self::assertSame(2000, $refund->amount_cents);
        self::assertSame(194000, $this->bank->currentBalanceCents());
    }

    public function test_manual_entries_are_idempotent_limited_to_managers_and_never_change_accounts(): void
    {
        $cycle = $this->cycle(0);
        $url = route('budgets.funds.entry', [$this->project, $cycle->fund]);
        $data = ['cycle_id' => $cycle->id, 'kind' => 'manual', 'amount' => '60', 'budget_month' => '2026-01', 'request_id' => (string) Str::uuid()];
        $this->actingAs($this->member('member'))->post($url, $data)->assertForbidden();
        $this->actingAs($this->member('administrator'));
        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $data)->assertSessionHasNoErrors();
        self::assertSame(1, $cycle->entries()->count());
        $this->post($url, ['amount' => '61'] + $data)->assertSessionHasErrors('request_id');
        $this->post($url, ['kind' => 'scheduled'] + $data)->assertSessionHasErrors('kind');
        $this->post($url, ['cycle_id' => $this->cycle()->id] + $data)->assertNotFound();
        $release = ['kind' => 'release', 'request_id' => (string) Str::uuid(), 'budget_month' => '2026-02', 'amount' => '25'] + $data;
        $this->post($url, ['amount' => '60,01'] + $release)->assertSessionHasErrors('amount');
        $cycle->update(['closed_at' => now(), 'due_on' => '2026-01-31']);
        $this->post($url, ['request_id' => (string) Str::uuid()] + $data)->assertSessionHasErrors('month');
        $this->post($url, $release)->assertSessionHasNoErrors();
        self::assertSame(3500, $this->available($cycle));
        self::assertSame(6000, $this->usage()['spentCents']);
        self::assertSame(-2500, $this->usage('2026-02')['spentCents']);
        $this->assertDatabaseCount('movements', 0);
        $this->assertDatabaseCount('account_entries', 0);
    }

    public function test_project_views_show_payment_and_net_fund_amount_including_refund(): void
    {
        $cycle = $this->cycle();
        $this->get(route('movements.create', $this->project))->assertOk()->assertSeeText('Pagar con un fondo');
        $payment = $this->pay($cycle, '500');
        $this->get(route('movements.edit', [$this->project, $payment]))->assertOk()->assertSeeText('Seguro anual');
        $this->get(route('movements.refund.create', [$this->project, $payment]))->assertOk()->assertSeeText('Seguro anual');
        $refund = $this->refund($payment, '50');
        $this->get(route('budgets.funds.history', [$this->project, $cycle->fund]))
            ->assertOk()->assertSeeText('Pagos del ciclo')->assertSeeText('450,00 € cubiertos')->assertSeeText('Póliza');
        $this->get(route('movements.index', [$this->project, 'month' => '2026-01']))->assertOk()
            ->assertSeeText('Fondo · Seguro anual')->assertSeeText('20,00 € de presupuesto');
        $this->get(route('budgets.index', [$this->project, 'month' => '2026-02']))->assertOk()
            ->assertSeeText('Devuelto al fondo')->assertSeeText('+30,00 €')->assertViewHas('spentCents', -2000);
        $this->delete(route('movements.destroy', [$this->project, $refund]))->assertSessionHasNoErrors();
        $this->get(route('movements.trash', $this->project))->assertOk()->assertSeeText('Fondo · Seguro anual');
        self::assertSame(0, $this->available($cycle));
        $this->post(route('movements.restore', [$this->project, $refund]))->assertSessionHasNoErrors();
        self::assertSame(3000, $this->available($cycle));
    }

    public function test_a_draft_waits_for_confirmation_and_rechecks_whether_the_fund_is_active(): void
    {
        $cycle = $this->cycle();
        $data = $this->data($cycle, '95');
        $this->post(route('movements.drafts.store', $this->project), $data)->assertSessionHasNoErrors();
        $draft = $this->get(route('movements.drafts.index', $this->project))->assertOk()->viewData('drafts')->sole();
        self::assertSame($cycle->id, (int) $draft->payload['fund_cycle_id']);
        $params = [$this->project, $draft->id];
        $this->get(route('movements.drafts.edit', $params))->assertOk()->assertSeeText('Seguro anual');
        $cycle->fund->update(['archived_at' => now()]);
        $this->get(route('movements.drafts.edit', $params))->assertOk()->assertSeeText('Revisa el borrador');
        $this->post(route('movements.drafts.confirm', $params), $data + ['revision' => $draft->revision])->assertSessionHasErrors('fund_cycle_id');
        $this->assertDatabaseCount('movements', 0);
        $cycle->fund->update(['archived_at' => null]);
        $this->post(route('movements.drafts.confirm', $params), $data + ['revision' => $draft->revision])->assertSessionHasNoErrors();
        self::assertSame(38500, $this->available($cycle));
    }

    public function test_historical_cycle_and_subcategory_do_not_consume_a_later_month_or_another_category(): void
    {
        $sub = $this->category->children()->firstOrFail();
        $cycle = $this->cycle(1000, ['category_id' => $this->category->id, 'subcategory_id' => $sub->id]);
        $cycle->update(['closed_at' => now(), 'due_on' => '2026-01-31']);
        $this->post(route('movements.store', $this->project), $this->data($cycle, '20', ['occurred_on' => '2026-02-10']))
            ->assertSessionHasErrors('fund_cycle_id');
        $payment = $this->pay($cycle, '15', ['subcategory_id' => $sub->id]);
        $this->refund($payment, '7', '2026-01-25');
        $usage = $this->usage();
        self::assertSame(0, $usage['spentByCategory'][$this->category->id]);
        self::assertSame(0, $usage['spentBySubcategory'][$sub->id]);
        self::assertSame(200, $this->available($cycle));
        self::assertSame(0, $this->usage('2026-02')['spentCents']);
    }

    public function test_renewal_cannot_leave_a_payment_in_a_different_cycle_even_while_in_trash(): void
    {
        $cycle = $this->cycle(48000, ['interval_months' => 12, 'auto_renew' => true]);
        $payment = $this->pay($cycle, '15', ['occurred_on' => '2026-02-02']);
        $this->delete(route('movements.destroy', [$this->project, $payment]))->assertSessionHasNoErrors();
        $params = [$this->project, $cycle->fund];
        $data = [
            'cycle_id' => $cycle->id, 'name' => 'Seguro anual', 'color' => '#147d68', 'icon' => 'shield', 'opening' => '480',
            'start_month' => '2026-01', 'due_on' => '2026-01-31', 'target' => '480', 'frequency' => '12', 'auto_renew' => 1,
        ];
        $this->patch(route('budgets.funds.update', $params), $data)->assertSessionHasErrors('due_on');
        $this->post(route('movements.restore', [$this->project, $payment]))->assertSessionHasNoErrors();
        self::assertSame(46500, $this->available($cycle));
        self::assertSame('2026-12', $cycle->refresh()->lastPaymentMonth());
    }

    public function test_a_payment_can_be_registered_with_an_empty_fund_and_does_not_consume_later_reserves(): void
    {
        $cycle = $this->cycle(0);
        $data = $this->data($cycle, '20');
        $this->post(route('movements.store', $this->project), $data)->assertSessionHasNoErrors()->assertSessionHas('fund_warning');
        $payment = $this->project->movements()->sole();
        self::assertSame(0, $payment->budgetLink->covered_cents);
        self::assertSame(2000, $this->usage()['spentCents']);
        app(BudgetFundLedger::class)->post($this->project, $this->owner, $cycle->id, FundEntryKind::Manual,
            CarbonImmutable::parse('2026-02-01'), 10000, (string) Str::uuid());
        $this->patch(route('movements.update', [$this->project, $payment]), ['amount' => '60'] + $data)
            ->assertSessionHasNoErrors();
        self::assertSame(0, $payment->refresh()->budgetLink->covered_cents);
        self::assertSame(6000, $this->usage()['spentCents']);
        self::assertSame(10000, $this->available($cycle));
    }

    public function test_archived_foreign_future_and_read_only_links_cannot_be_submitted(): void
    {
        $cycle = $this->cycle();
        $url = route('movements.store', $this->project);
        $this->actingAs($this->member('reader'))->post($url, $this->data($cycle, '25'))->assertForbidden();
        $this->actingAs($this->owner);
        $this->post($url, $this->data($cycle, '25', ['occurred_on' => '2025-12-12']))->assertSessionHasErrors('fund_cycle_id');
        $cycle->fund->update(['archived_at' => now()]);
        $this->post($url, $this->data($cycle, '25'))->assertSessionHasErrors('fund_cycle_id');
        $foreign = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Otro', 'color' => '#147d68', 'icon' => 'home', 'account_name' => 'Otro banco', 'account_type' => 'checking',
            'initial_balance' => '0', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $cycle->fund->update(['archived_at' => null]);
        $this->post(route('movements.store', $foreign), $this->data($cycle, '25', [
            'financial_account_id' => $foreign->financialAccounts()->first()->id,
            'category_id' => $foreign->categories()->where('type', 'expense')->whereNull('parent_id')->first()->id,
        ]))->assertSessionHasErrors('fund_cycle_id');
        $this->post($url, $this->data($cycle, '25', [
            'type' => 'income', 'category_id' => $this->project->categories()->where('type', 'income')->whereNull('parent_id')->first()->id,
        ]))->assertSessionHasErrors('fund_cycle_id');
        $this->assertDatabaseCount('movements', 0);
        $this->assertDatabaseCount('budget_movement_links', 0);
        $this->assertDatabaseCount('account_entries', 0);
    }
}
