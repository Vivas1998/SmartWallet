<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Advances\AdvanceBalances;
use App\Actions\Advances\AdvanceLedger;
use App\Actions\Advances\AdvancePosting;
use App\Actions\Movements\RebuildMovementEntries;
use App\Actions\Reports\BuildProjectMonthSummary;
use App\Enums\AdvanceOperationKind as Kind;
use App\Models\Advance;
use App\Models\AdvanceOperation;
use App\Models\AdvanceParty;
use App\Models\Category;
use App\Models\FinancialAccount;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class AdvanceLedgerTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    private AdvanceParty $party;

    private FinancialAccount $bank;

    private Category $category;

    private AdvanceLedger $ledger;

    private AdvanceBalances $balances;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-02-15 12:00', 'Europe/Madrid'));
        $this->owner = User::factory()->create();
        $this->project = Project::factory()->for($this->owner, 'creator')->create(['timezone' => 'Europe/Madrid']);
        $this->member('owner', $this->owner);
        $this->party = $this->project->advanceParties()->create(['name' => 'Cuenta común', 'created_by_user_id' => $this->owner->id]);
        $this->bank = $this->account('Banco', 200000);
        $this->category = $this->project->categories()->create([
            'name' => 'Compras', 'type' => 'expense', 'color' => '#147d68', 'icon' => 'dot',
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        $this->ledger = app(AdvanceLedger::class);
        $this->balances = app(AdvanceBalances::class);
    }

    private function member(string $role, ?User $user = null): User
    {
        $user ??= User::factory()->create();
        $this->project->memberships()->create([
            'user_id' => $user->id, 'role' => $role, 'joined_at' => now(), 'added_by_user_id' => $this->owner->id,
        ]);

        return $user;
    }

    private function account(string $name, int $balance): FinancialAccount
    {
        return $this->project->financialAccounts()->create([
            'name' => $name, 'type' => 'checking', 'initial_balance_cents' => $balance,
            'initial_balance_date' => '2025-01-01', 'created_by_user_id' => $this->owner->id,
        ]);
    }

    private function movement(int $amount, string $date, string $type = 'expense', ?FinancialAccount $account = null): Movement
    {
        $movement = $this->project->movements()->create([
            'type' => $type, 'amount_cents' => $amount, 'occurred_on' => $date, 'concept' => 'Compra',
            'financial_account_id' => ($account ?? $this->bank)->id, 'category_id' => $this->category->id,
            'paid_by_user_id' => $this->owner->id, 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        app(RebuildMovementEntries::class)->handle($movement);

        return $movement;
    }

    private function advance(int $amount, string $date = '2025-12-01', ?int $paid = null): Advance
    {
        $expense = $this->movement($paid ?? $amount, $date);

        return $this->ledger->register($this->project, $this->owner, $this->party->id, $expense->id, $amount);
    }

    private function record(Kind $kind, int $amount, string $date = '2026-01-10', ...$options): AdvanceOperation
    {
        $post = new AdvancePosting($kind, $amount, CarbonImmutable::parse($date), 'Compensación', (string) Str::uuid(), ...$options);

        return $this->ledger->post($this->project, $this->owner, $this->party->id, $post);
    }

    private function rejects(callable $action, string $error = ValidationException::class): void
    {
        try {
            $action();
            self::fail('Se aceptó una operación incompatible.');
        } catch (\Exception $exception) {
            self::assertInstanceOf($error, $exception, $exception->getMessage());
        }
    }

    private function pending(string $date = '2026-02-15'): int
    {
        return $this->balances->outstanding($this->project, CarbonImmutable::parse($date));
    }

    public function test_collecting_in_another_account_and_linking_part_of_an_income_preserves_bank_entries(): void
    {
        $this->advance(5500);
        $other = $this->account('Otra cuenta', 0);
        $first = $this->movement(3000, '2025-12-21', 'income', $other);
        $this->record(Kind::Reimbursement, 3000, '2025-12-21', movementId: $first->id);
        $income = $this->movement(4000, '2026-01-10', 'income');
        $this->record(Kind::LinkedIncome, 2500, movementId: $income->id);

        self::assertSame(5500, $this->pending('2025-12-20'));
        self::assertSame(2500, $this->pending('2025-12-31'));
        self::assertSame(0, $this->pending());
        self::assertSame(198500, $this->bank->currentBalanceCents());
        self::assertSame(3000, $other->currentBalanceCents());
        self::assertSame(1, $income->entries()->count());
        $report = app(BuildProjectMonthSummary::class);
        $december = $report->handle($this->project, CarbonImmutable::parse('2025-12-01'));
        self::assertSame(0, $december['expense_cents']);
        self::assertSame(0, $december['income_cents']);
        self::assertSame(1500, $report->handle($this->project, CarbonImmutable::parse('2026-01-01'))['income_cents']);
        $this->actingAs($this->owner)->delete(route('movements.destroy', [$this->project, $income]))->assertSessionHasErrors('movement');
        self::assertNull($income->fresh()->trashed_at);
    }

    public function test_automatic_allocation_is_chronological_and_a_manual_selection_can_target_a_newer_payment(): void
    {
        $last = $this->advance(2500, '2025-12-12');
        $first = $this->advance(3500, '2025-12-02');
        $second = $this->advance(1800, '2025-12-05');
        $third = $this->advance(4200, '2025-12-09');
        $operation = $this->record(Kind::Contribution, 10000);
        self::assertSame([$first->id => 3500, $second->id => 1800, $third->id => 4200, $last->id => 500],
            $operation->allocations()->orderBy('id')->pluck('amount_cents', 'advance_id')->all());
        self::assertSame(0, $this->balances->amountDue($operation));
        self::assertSame(0, $operation->budgetAmountCents());
        self::assertSame(2000, $this->pending());
        self::assertSame(188000, $this->bank->currentBalanceCents());
        self::assertSame(4, $this->project->movements()->count());

        $more = $this->advance(1000, '2026-01-11');
        $manual = $this->record(Kind::Contribution, 1000, '2026-01-12', allocations: [$more->id => 1000]);
        self::assertSame(0, $this->balances->amountDue($manual));
        self::assertSame([$last->id => 2000], $this->balances->available($this->party, CarbonImmutable::now()));
        $assumed = $this->record(Kind::AssumedExpense, 2000, '2026-01-13',
            budgetMonth: CarbonImmutable::parse('2025-12-19'), categoryId: $this->category->id);
        self::assertSame('2025-12-01', $assumed->budget_month->toDateString());
        self::assertSame(2000, $assumed->budgetAmountCents());
        self::assertSame(2000, $this->balances->additionalBudgetExpense($this->project, CarbonImmutable::parse('2025-12-01')));
        self::assertSame(0, $this->pending());
        self::assertSame(187000, $this->bank->currentBalanceCents());
    }

    public function test_only_real_payments_reduce_the_difference_and_the_budget_is_charged_once(): void
    {
        $this->advance(8000);
        $operation = $this->record(Kind::Contribution, 10000, budgetMonth: CarbonImmutable::parse('2026-01-01'), categoryId: $this->category->id);
        self::assertSame(2000, $this->balances->amountDue($operation));
        self::assertSame(0, $this->pending());
        self::assertSame(192000, $this->bank->currentBalanceCents());
        self::assertSame(10000, $operation->budgetAmountCents());
        foreach ([750, 1250] as $i => $amount) {
            $payment = $this->movement($amount, '2026-02-01');
            $part = $this->record(Kind::DifferencePayment, $amount, '2026-02-01', movementId: $payment->id, contributionId: $operation->id);
            self::assertSame(0, $part->budgetAmountCents());
            self::assertSame(0, $part->allocations()->count());
            self::assertSame(0, $payment->fresh()->budget_amount_cents);
            self::assertSame($i ? 0 : 1250, $this->balances->amountDue($operation));
            $this->rejects(fn () => $this->record(Kind::DifferencePayment, $amount, '2026-02-01', movementId: $payment->id, contributionId: $operation->id));
        }
        self::assertSame(190000, $this->bank->currentBalanceCents());
        self::assertSame(10000, $this->balances->additionalBudgetExpense($this->project, CarbonImmutable::parse('2026-01-31')));
        self::assertSame(0, $this->balances->additionalBudgetExpense($this->project, CarbonImmutable::now()));
        self::assertSame(3, $this->project->movements()->count());
    }

    public function test_equal_amounts_settle_without_a_payment_and_an_optional_receivable_never_counts_twice(): void
    {
        $this->advance(10000);
        $today = CarbonImmutable::now();
        $worth = fn () => $this->bank->currentBalanceCents() + $this->balances->netWorthAdjustment($this->project, $this->owner, $today);
        self::assertSame(190000, $worth());
        $this->balances->setNetWorthPreference($this->project, $this->owner, true);
        self::assertSame(200000, $worth());
        $operation = $this->record(Kind::Contribution, 10000);
        self::assertSame(0, $this->balances->amountDue($operation));
        self::assertSame(0, $this->pending());
        self::assertSame(190000, $worth());
        self::assertSame(1, $this->project->movements()->count());

        $this->advance(5500, '2026-01-18');
        self::assertSame(190000, $worth());
        $income = $this->movement(5500, '2026-02-01', 'income');
        $this->record(Kind::Reimbursement, 5500, '2026-02-01', movementId: $income->id);
        self::assertSame(190000, $worth());
        self::assertSame(0, $this->pending());
        self::assertSame(5500, $this->balances->netWorthAdjustment($this->project, $this->owner, CarbonImmutable::parse('2026-01-31')));
    }

    public function test_retries_overlapping_claims_and_backdated_overpayments_are_rejected_atomically(): void
    {
        $advance = $this->advance(5000, '2025-12-10', 6000);
        $income = $this->movement(3500, '2026-01-10', 'income');
        $request = new AdvancePosting(Kind::LinkedIncome, 3000, CarbonImmutable::parse('2026-01-10'), 'Cobro', (string) Str::uuid(), movementId: $income->id);
        $post = fn () => $this->ledger->post($this->project, $this->owner, $this->party->id, $request);
        $post();
        $this->rejects($post);
        $this->rejects(fn () => $this->record(Kind::LinkedIncome, 501, movementId: $income->id));
        $this->rejects(fn () => $this->record(Kind::Contribution, 2500, '2025-12-22', allocations: [$advance->id => 2001]));
        $this->rejects(fn () => $this->record(Kind::Contribution, 1, '2025-12-09'));
        $this->rejects(fn () => $this->record(Kind::Contribution, 0));
        $this->rejects(fn () => $this->record(Kind::Contribution, 100, '2026-02-16'));
        $this->rejects(fn () => $this->record(Kind::AssumedExpense, 500));
        $this->rejects(fn () => $this->record(Kind::Contribution, 200, movementId: $income->id));
        $this->rejects(fn () => $this->ledger->revise($this->project, $this->owner, $advance->id, 2999));
        $this->rejects(fn () => $this->ledger->revise($this->project, $this->owner, $advance->id, 6001));
        self::assertSame(500, $income->fresh()->budget_amount_cents);
        self::assertSame(1, $this->project->advanceOperations()->count());
        self::assertSame(2000, $this->pending());
        $this->ledger->revise($this->project, $this->owner, $advance->id, 4000);
        self::assertSame(1000, $this->pending());
        self::assertSame(4000, $this->pending('2025-12-31'));
        self::assertSame(2000, $advance->movement->budget_amount_cents);
        self::assertSame(197500, $this->bank->currentBalanceCents());
        self::assertDatabaseHas('audit_logs', ['subject_type' => 'advance', 'subject_id' => $advance->id, 'action' => 'updated']);
    }

    public function test_unsettled_expense_can_be_edited_trashed_and_restored_but_settlements_are_protected(): void
    {
        $advance = $this->advance(8000, paid: 10000);
        $url = route('movements.destroy', [$this->project, $advance->movement]);
        $this->actingAs($this->owner)->delete($url)->assertSessionHasNoErrors();
        self::assertSame(0, $this->pending());
        self::assertSame(200000, $this->bank->currentBalanceCents());
        $this->post(route('movements.restore', [$this->project, $advance->movement]))->assertSessionHasNoErrors();
        self::assertSame(8000, $this->pending());
        $data = ['concept' => 'Corrección', 'type' => 'expense', 'amount' => '90', 'occurred_on' => '2025-12-10',
            'financial_account_id' => $this->bank->id, 'category_id' => $this->category->id];
        $this->patch($url, $data)->assertSessionHasNoErrors();
        self::assertSame(1000, $advance->movement->fresh()->budget_amount_cents);
        $this->patch($url, ['amount' => '79'] + $data)->assertSessionHasErrors('advance');
        $this->record(Kind::Contribution, 1000);
        $this->patch($url, ['occurred_on' => '2026-01-11'] + $data)->assertSessionHasErrors('occurred_on');
        $this->delete($url)->assertSessionHasErrors('movement');
        self::assertSame(7000, $this->pending());
        self::assertSame(191000, $this->bank->currentBalanceCents());
    }

    public function test_merchant_refunds_cannot_spend_the_advance_twice_even_after_restoration(): void
    {
        $advance = $this->advance(8000, paid: 10000);
        $url = route('movements.refund.store', [$this->project, $advance->movement]);
        $data = ['amount' => '20', 'concept' => 'Devolución', 'occurred_on' => '2025-12-12'];
        $this->actingAs($this->owner)->post($url, ['amount' => '21'] + $data)->assertSessionHasErrors('amount');
        $this->post($url, $data)->assertSessionHasNoErrors();
        $refund = $advance->movement->refunds()->sole();
        $this->rejects(fn () => $this->ledger->revise($this->project, $this->owner, $advance->id, 8001));
        $this->delete(route('movements.destroy', [$this->project, $refund]))->assertSessionHasNoErrors();
        $this->ledger->revise($this->project, $this->owner, $advance->id, 9000);
        $this->post(route('movements.restore', [$this->project, $refund]))->assertSessionHasErrors('amount');
        self::assertNotNull($refund->fresh()->trashed_at);
        self::assertSame(9000, $this->pending());
    }

    public function test_permissions_and_personal_net_worth_preferences_are_scoped_to_active_memberships(): void
    {
        $reader = $this->member('reader');
        $member = $this->member('member');
        $admin = $this->member('administrator');
        $outsider = User::factory()->create();
        self::assertTrue($this->owner->can('manageAdvanceParties', $this->project));
        self::assertTrue($admin->can('manageAdvanceParties', $this->project));
        self::assertFalse($member->can('manageAdvanceParties', $this->project));
        self::assertFalse($reader->can('recordMovements', $this->project));
        self::assertFalse($this->balances->includedInNetWorth($this->project, $member));
        $this->balances->setNetWorthPreference($this->project, $member, true);
        self::assertTrue($this->balances->includedInNetWorth($this->project, $member));
        self::assertFalse($this->balances->includedInNetWorth($this->project, $this->owner));
        $this->rejects(fn () => $this->balances->setNetWorthPreference($this->project, $outsider, true), AuthorizationException::class);
        $payment = $this->movement(1000, '2025-12-01');
        $register = fn ($user) => $this->ledger->register($this->project, $user, $this->party->id, $payment->id, 500);
        $this->rejects(fn () => $register($reader), AuthorizationException::class);
        $this->rejects(fn () => $register($outsider), AuthorizationException::class);
        $register($member);
        self::assertSame(500, $this->pending());
        $this->project->fresh()->update(['archived_at' => now()]);
        $this->rejects(fn () => $register($this->owner), AuthorizationException::class);
        $this->rejects(fn () => $this->balances->setNetWorthPreference($this->project, $member, false));
        self::assertTrue($this->balances->includedInNetWorth($this->project, $member));
    }

    public function test_no_cross_project_or_cross_party_allocations_or_income_links(): void
    {
        $another = Project::factory()->for($this->owner, 'creator')->create();
        $foreign = $another->advanceParties()->create(['name' => 'Cuenta común', 'created_by_user_id' => $this->owner->id]);
        $foreignIncome = $another->movements()->create(['type' => 'income', 'amount_cents' => 100, 'occurred_on' => '2026-01-10',
            'concept' => 'Ingreso', 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id]);
        $advance = $this->advance(5000);
        $this->rejects(fn () => $this->ledger->register($this->project, $this->owner, $foreign->id, $advance->movement_id, 200), ModelNotFoundException::class);
        $this->rejects(fn () => $this->record(Kind::LinkedIncome, 100, movementId: $foreignIncome->id), ModelNotFoundException::class);
        $other = $this->project->advanceParties()->create(['name' => 'Otro', 'created_by_user_id' => $this->owner->id]);
        $post = new AdvancePosting(Kind::Contribution, 200, CarbonImmutable::now(), 'Prueba', (string) Str::uuid(), [$advance->id => 200]);
        $this->rejects(fn () => $this->ledger->post($this->project, $this->owner, $other->id, $post));
        self::assertSame(0, $this->balances->outstanding($another, CarbonImmutable::now()));
        self::assertSame(5000, $this->pending());
        self::assertSame(0, $this->project->advanceOperations()->count());
    }

    public function test_migration_refuses_to_drop_even_one_table_when_there_are_data(): void
    {
        $migration = require database_path('migrations/2026_12_14_000100_create_advance_tables.php');
        $this->rejects(fn () => $migration->down(), RuntimeException::class);
        foreach (['advance_parties', 'advances', 'advance_operations', 'advance_allocations', 'advance_preferences'] as $table) {
            self::assertTrue(Schema::hasTable($table));
        }
        self::assertDatabaseHas('advance_parties', ['id' => $this->party->id, 'name' => 'Cuenta común']);
    }
}
