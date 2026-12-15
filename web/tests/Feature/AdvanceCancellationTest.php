<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Advances\AdvanceBalances;
use App\Actions\Reports\BuildNetWorth;
use App\Enums\AdvanceOperationKind as Kind;
use App\Models\AdvanceOperation;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAdvanceScenario;
use Tests\TestCase;

class AdvanceCancellationTest extends TestCase
{
    use CreatesAdvanceScenario;
    use RefreshDatabase;

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $this->project->memberships()->create(['user_id' => $user->id, 'role' => $role, 'joined_at' => now(), 'added_by_user_id' => $this->owner->id]);

        return $user;
    }

    private function review(AdvanceOperation $operation): string
    {
        return route('advances.review', [$this->project, $operation]);
    }

    private function cancel(AdvanceOperation $operation): void
    {
        $form = $this->get($this->review($operation))->assertOk()->assertSee('Qué cambiará al confirmar');
        $this->post(route('advances.cancel', [$this->project, $operation]), ['snapshot' => $form->viewData('snapshot')])
            ->assertSessionHasNoErrors()->assertRedirect(route('advances.show', [$this->project, $operation->party_id]));
        self::assertNotNull($operation->fresh()->voided_at);
    }

    private function pending(): int
    {
        return app(AdvanceBalances::class)->outstanding($this->project, CarbonImmutable::today());
    }

    public function test_reversing_a_new_receipt_reopens_the_balance_once_and_keeps_a_private_trace_after_purge(): void
    {
        $advance = $this->advance(5500);
        $receipt = $this->movement(3000, '2026-01-10', 'income');
        $op = $this->record(Kind::Reimbursement, 3000, movementId: $receipt->id);
        $member = $this->member('member');
        $history = route('advances.history', [$this->project, 'party' => $this->party->id, 'state' => 'cancelled']);
        $this->actingAs($member)->get($this->review($op))->assertOk()->assertSee('−30,00 €')->assertSee('25,00 €')->assertSee('55,00 €');
        $this->cancel($op);
        self::assertSame($member->id, $op->fresh()->voided_by_user_id);
        self::assertSame(5500, $this->pending());
        self::assertSame(194500, $this->bank->currentBalanceCents());
        self::assertSame(0, $receipt->entries()->count());
        self::assertTrue($receipt->fresh()->purge_at->equalTo(now()->addDays(30)));
        $this->get($history)->assertOk()->assertSee('Anulada por')->assertSee($member->name)->assertSee('Movimiento en la papelera');
        $this->post($this->review($op), ['snapshot' => str_repeat('0', 64)])->assertSessionHasErrors('operation');
        $this->get(route('movements.trash', $this->project))->assertOk()->assertSee('Operación anulada');
        $this->post(route('movements.restore', [$this->project, $receipt]))->assertSessionHasErrors('movement');
        $this->delete(route('movements.destroy', [$this->project, $advance->movement]))->assertSessionHasNoErrors();
        self::assertSame(0, $this->pending());
        $this->travel(31)->days();
        $this->artisan('smartwallet:purge-trash')->assertSuccessful();
        $this->assertDatabaseMissing('movements', ['id' => $receipt->id]);
        $this->assertDatabaseMissing('advances', ['id' => $advance->id]);
        $this->get($history)->assertOk()->assertSee('Movimiento eliminado')->assertSee('Adelanto #'.$advance->id)->assertSee('30,00 €');
        self::assertSame(1, $this->project->auditLogs()->where('subject_type', 'advance_operation')->where('action', 'cancelled')->count());
    }

    public function test_unlinking_part_of_a_shared_income_never_removes_the_bank_entry_or_other_links(): void
    {
        $this->advance(5500);
        $income = $this->movement(9000, '2026-01-10', 'income');
        $first = $this->record(Kind::LinkedIncome, 2500, movementId: $income->id);
        $this->party = $this->project->advanceParties()->create(['name' => 'Otra ficha', 'created_by_user_id' => $this->owner->id]);
        $this->advance(4000);
        $second = $this->record(Kind::LinkedIncome, 4000, movementId: $income->id);
        $before = $this->bank->currentBalanceCents();
        $id = $income->entries()->sole()->id;
        $url = route('movements.destroy', [$this->project, $income]);
        $this->get($this->review($first))->assertOk()->assertSee('Confirmar desvinculación')->assertSee('40,00 €');
        $this->cancel($first);
        self::assertSame(5000, $income->fresh()->budget_amount_cents);
        self::assertSame(5000, $this->reports->year($this->project, 2026)['income_cents']);
        $this->delete($url)->assertSessionHasErrors('movement');
        $this->cancel($second);
        self::assertSame($before, $this->bank->currentBalanceCents());
        self::assertSame($id, $income->entries()->sole()->id);
        self::assertNull($income->fresh()->budget_amount_cents);
        self::assertSame(9500, $this->pending());
        $this->delete($url)->assertSessionHasNoErrors();
        $this->post(route('movements.restore', [$this->project, $income]))->assertSessionHasNoErrors();
        self::assertSame($before, $this->bank->currentBalanceCents());
    }

    public function test_cancelling_a_contribution_returns_each_allocation_and_preserves_real_payments(): void
    {
        $first = $this->advance(3000);
        $second = $this->advance(5000);
        $op = $this->record(Kind::Contribution, 10000, budgetMonth: CarbonImmutable::parse('2025-12-01'), categoryId: $this->category->id);
        $snapshot = $this->get($this->review($op))->assertOk()->viewData('snapshot');
        $payment = $this->movement(750, '2026-01-12');
        $part = $this->record(Kind::DifferencePayment, 750, '2026-01-12', movementId: $payment->id, contributionId: $op->id);
        $this->post($this->review($op), ['snapshot' => $snapshot])->assertSessionHasErrors('operation');
        self::assertNull($op->fresh()->voided_at);
        self::assertSame(10000, $this->reports->year($this->project, 2025)['expense_cents']);
        $this->get($this->review($op))->assertOk()->assertSee('Se conservan 7,50 €')->assertSee('+100,00 €');
        $this->cancel($op);
        self::assertSame([$first->id => 3000, $second->id => 5000], app(AdvanceBalances::class)->available($this->party, CarbonImmutable::today()));
        self::assertSame(0, $this->reports->year($this->project, 2025)['expense_cents']);
        self::assertSame(191250, $this->bank->currentBalanceCents());
        self::assertNull($payment->fresh()->trashed_at);
        $this->get(route('advances.show', [$this->project, $this->party, 'contribution' => $op->id]))
            ->assertOk()->assertSee('Pagos conservados')->assertSee($this->review($part))
            ->assertViewHas('summary', fn ($summary) => $summary['due'] === 0);
        $this->cancel($part);
        self::assertSame(192000, $this->bank->currentBalanceCents());
        self::assertSame(8000, $this->pending());
    }

    public function test_reversing_one_difference_payment_restores_only_that_amount_due(): void
    {
        $this->advance(8000);
        $op = $this->record(Kind::Contribution, 10000, budgetMonth: CarbonImmutable::parse('2026-01-01'), categoryId: $this->category->id);
        foreach ([750, 1250] as $amount) {
            $payment = $this->movement($amount, '2026-01-10');
            $part = $this->record(Kind::DifferencePayment, $amount, movementId: $payment->id, contributionId: $op->id);
        }
        $this->actingAs($this->member('administrator'))->delete(route('movements.destroy', [$this->project, $payment]))->assertSessionHasErrors('movement');
        $this->cancel($part);
        self::assertSame(1250, app(AdvanceBalances::class)->amountDue($op));
        self::assertSame(191250, $this->bank->currentBalanceCents());
        self::assertSame(0, $this->pending());
        self::assertSame(10000, $this->reports->year($this->project, 2026)['expense_cents']);
        $this->post(route('movements.restore', [$this->project, $payment]))->assertSessionHasErrors('movement');
    }

    public function test_a_cancelled_assumption_updates_worth_and_unlocks_edit_trash_and_restore(): void
    {
        $advance = $this->advance(5500);
        $op = $this->record(Kind::AssumedExpense, 2500, allocations: [$advance->id => 2500],
            budgetMonth: CarbonImmutable::parse('2025-12-01'), categoryId: $this->category->id);
        $url = route('movements.destroy', [$this->project, $advance->movement]);
        $data = ['concept' => 'Anual', 'type' => 'expense', 'amount' => '60', 'occurred_on' => '2026-01-11',
            'financial_account_id' => $this->bank->id, 'category_id' => $this->category->id];
        $this->delete($url)->assertSessionHasErrors('movement');
        $this->patch($url, $data)->assertSessionHasErrors('occurred_on');
        app(AdvanceBalances::class)->setNetWorthPreference($this->project, $this->owner, true);
        $worth = app(BuildNetWorth::class);
        self::assertSame(197500, $worth->handle($this->project, viewer: $this->owner)['net_cents']);
        $this->cancel($op);
        self::assertSame(200000, $worth->handle($this->project, viewer: $this->owner)['net_cents']);
        self::assertSame(194500, $this->bank->currentBalanceCents());
        self::assertSame(0, $this->reports->year($this->project, 2025)['expense_cents']);
        $this->patch($url, $data)->assertSessionHasNoErrors();
        $this->delete($url)->assertSessionHasNoErrors();
        self::assertSame(0, $this->pending());
        $restore = route('movements.restore', [$this->project, $advance->movement]);
        $this->party->update(['archived_at' => now()]);
        $this->get(route('movements.trash', $this->project))->assertOk()->assertSee('La ficha seguirá archivada');
        $this->post($restore)->assertSessionHasNoErrors();
        self::assertNotNull($this->party->fresh()->archived_at);
        $this->party->update(['archived_at' => null]);
        $this->post($restore)->assertSessionHasNoErrors();
        self::assertSame(5500, $this->pending());
        self::assertSame(194000, $this->bank->currentBalanceCents());
        self::assertSame(1, $advance->movement->entries()->count());
        self::assertSame(1, $this->project->auditLogs()->where('action', 'restored')->count());
        self::assertSame(500, $this->reports->year($this->project, 2026)['expense_cents']);
    }

    public function test_expense_states_and_party_filter_match_the_csv_and_ignore_cancelled_allocations(): void
    {
        $ordinary = $this->movement(900, '2025-12-01');
        $pending = $this->advance(700);
        $partial = $this->advance(5500);
        $partial->movement->update(['concept' => 'Antivirus']);
        $settled = $this->advance(2500);
        $this->record(Kind::Contribution, 3000, allocations: [$partial->id => 3000]);
        $last = $this->record(Kind::Contribution, 2500, allocations: [$settled->id => 2500]);
        $params = [$this->project, 'month' => '2025-12'];
        foreach (['ordinary' => $ordinary, 'pending' => $pending->movement, 'partial' => $partial->movement, 'settled' => $settled->movement] as $state => $expected) {
            $this->get(route('movements.index', $params + ['advance_state' => $state]))->assertOk()
                ->assertViewHas('movements', fn ($list) => $list->count() === 1 && $list->first()->id === $expected->id);
        }
        $filters = $params + ['advance_state' => 'partial', 'advance_party' => $this->party->id];
        $csv = $this->get(route('movements.export', $filters + ['scope' => 'filtered']))->assertOk()->streamedContent();
        self::assertStringContainsString('Antivirus', $csv);
        self::assertStringNotContainsString('Compra', $csv);
        $this->cancel($last);
        $this->get(route('movements.index', $params + ['advance_state' => 'pending']))->assertOk()->assertViewHas('movements', fn ($list) => $list->count() === 2);
        $this->get(route('advances.history', [$this->project, 'method' => 'contribution', 'state' => 'active']))->assertOk()
            ->assertViewHas('operations', fn ($list) => $list->count() === 1);
    }

    public function test_reclassifying_an_expense_after_undo_preserves_the_original_allocation_and_refund_account(): void
    {
        $advance = $this->advance(3000, paid: 5500);
        $url = route('movements.update', [$this->project, $advance->movement]);
        $this->post(route('movements.refund.store', [$this->project, $advance->movement]), [
            'amount' => '15', 'concept' => 'Devolución del comercio', 'occurred_on' => '2025-12-10',
        ])->assertSessionHasNoErrors();
        $refund = $advance->movement->refunds()->sole();
        $this->delete(route('movements.destroy', [$this->project, $refund]))->assertSessionHasNoErrors();
        $op = $this->record(Kind::Contribution, 3000);
        $other = $this->bank->replicate()->fill(['name' => 'Otra cuenta', 'initial_balance_cents' => 10000]);
        $other->save();
        $data = ['concept' => 'Compra revisada', 'type' => 'expense', 'amount' => '55', 'occurred_on' => '2025-12-01',
            'financial_account_id' => $other->id, 'category_id' => $this->category->id, 'has_advance' => 0];
        $this->patch($url, $data)->assertSessionHasErrors('advance');
        $this->party->update(['archived_at' => now()]);
        $this->patch($url, ['has_advance' => 1, 'advance_party_id' => $this->party->id, 'advance_amount' => '40'] + $data)
            ->assertSessionHasErrors('advance');
        $this->party->update(['archived_at' => null]);
        $this->cancel($op);
        $this->patch($url, $data)->assertSessionHasNoErrors();
        self::assertNull($advance->fresh());
        $this->post(route('movements.restore', [$this->project, $refund]))->assertSessionHasNoErrors();
        self::assertSame($other->id, $refund->fresh()->financial_account_id);
        self::assertSame(200000, $this->bank->currentBalanceCents());
        self::assertSame(6000, $other->currentBalanceCents());
        self::assertSame(4000, $this->reports->year($this->project, 2025)['expense_cents']);
        $this->get(route('advances.history', $this->project))->assertOk()->assertSee('Desvinculado o eliminado')->assertSee('30,00 €');
    }

    public function test_history_and_confirmation_check_access_project_archive_and_the_reviewed_state(): void
    {
        $this->advance(5500);
        $op = $this->record(Kind::Contribution, 5500);
        $history = route('advances.history', $this->project);
        $url = $this->review($op);
        $data = ['snapshot' => $this->get($url)->assertOk()->viewData('snapshot')];
        $this->post($url, [])->assertSessionHasErrors('snapshot');
        $this->post($url, ['snapshot' => str_repeat('a', 64)])->assertSessionHasErrors('operation');
        $foreign = Project::factory()->for($this->owner, 'creator')->create();
        $foreign->memberships()->create(['user_id' => $this->owner->id, 'role' => 'owner', 'joined_at' => now(), 'added_by_user_id' => $this->owner->id]);
        $this->get(route('advances.review', [$foreign, $op]))->assertNotFound();
        $this->post(route('advances.cancel', [$foreign, $op]), $data)->assertNotFound();
        $this->get(route('movements.index', [$foreign, 'advance_party' => $this->party->id]))->assertSessionHasErrors('advance_party');
        $this->actingAs($this->member('reader'))->get($history)->assertForbidden();
        $this->get(route('advances.show', [$this->project, $this->party]))->assertOk()->assertDontSee($url)->assertDontSee('Ver historial de esta ficha');
        $this->get($url)->assertForbidden();
        $this->post($url, $data)->assertForbidden();
        $this->actingAs(User::factory()->create())->get($history)->assertForbidden();
        $this->post($url, $data)->assertForbidden();
        $this->actingAs($this->owner);
        $this->party->update(['archived_at' => now()]);
        $this->post($url, $data)->assertSessionHasErrors('operation');
        $this->party->update(['archived_at' => null]);
        $this->project->update(['archived_at' => now()]);
        $this->get($history)->assertOk()->assertDontSee('Anular operación');
        $this->post($url, $data)->assertForbidden();
        self::assertNull($op->fresh()->voided_at);
        self::assertSame(0, $this->pending());
    }
}
