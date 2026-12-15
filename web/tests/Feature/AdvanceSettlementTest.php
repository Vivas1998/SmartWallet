<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Advances\AdvanceBalances;
use App\Actions\Advances\SettleAdvance;
use App\Actions\Projects\CreateProject;
use App\Actions\Reports\BuildProjectMonthSummary;
use App\Models\Advance;
use App\Models\FinancialAccount;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdvanceSettlementTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private FinancialAccount $bank;

    private User $owner;

    private AdvanceBalances $balances;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-02-20 12:00', 'Europe/Madrid'));
        $this->owner = User::factory()->create();
        $this->project = $this->createProject('Personal');
        $this->bank = $this->project->financialAccounts()->sole();
        $this->balances = app(AdvanceBalances::class);
        $this->actingAs($this->owner);
    }

    private function createProject(string $name): Project
    {
        return app(CreateProject::class)->handle($this->owner, [
            'name' => $name, 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '2000', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $this->project->memberships()->create(['user_id' => $user->id, 'role' => $role, 'joined_at' => now(), 'added_by_user_id' => $this->owner->id]);

        return $user;
    }

    private function expense(string $amount, string $date = '2025-12-02', string $name = 'Supermercado', string $partyName = 'Cuenta común'): Advance
    {
        $party = $this->project->advanceParties()->firstOrCreate(['name' => $partyName], ['created_by_user_id' => $this->owner->id]);
        $this->post(route('movements.store', $this->project), [
            'type' => 'expense', 'concept' => $name, 'amount' => $amount, 'occurred_on' => $date,
            'category_id' => $this->project->categories()->where('type', 'expense')->whereNull('parent_id')->firstOrFail()->id,
            'financial_account_id' => $this->bank->id, 'allow_duplicate' => 1,
            'has_advance' => 1, 'advance_party_id' => $party->id, 'advance_amount' => $amount,
        ])->assertSessionHasNoErrors();

        return $party->advances()->latest('id')->firstOrFail();
    }

    private function url(Advance $advance, bool $assume = false): string
    {
        return route('advances.settle', [$this->project, $advance, $assume ? 'asumir' : 'aportacion']);
    }

    private function form(Advance $advance, bool $assume = false): array
    {
        return [
            'snapshot' => app(SettleAdvance::class)->proposal($this->project, $advance->id, $assume)['snapshot'],
            'request_id' => (string) Str::uuid(), 'amount' => '100', 'occurred_on' => '2026-01-10', 'concept' => 'Cuota de enero',
        ] + ($assume ? ['budget_month' => '2025-12', 'category_id' => $advance->movement->category_id] : ['distribution' => 'auto']);
    }

    private function payment(int $due = 2000): array
    {
        return [
            'request_id' => (string) Str::uuid(), 'due_cents' => $due, 'financial_account_id' => $this->bank->id,
            'amount' => '20', 'occurred_on' => '2026-02-01', 'concept' => 'Diferencia de enero', 'paid' => 1,
        ];
    }

    private function pending(string $date = '2026-02-20'): int
    {
        return $this->balances->outstanding($this->project, CarbonImmutable::parse($date));
    }

    public function test_a_member_offsets_four_advances_in_date_order_without_a_bank_entry(): void
    {
        $last = $this->expense('25', '2025-12-12', 'Farmacia');
        $first = $this->expense('35');
        $second = $this->expense('18', '2025-12-05', 'Limpieza');
        $third = $this->expense('42', '2025-12-09', 'Herramientas');
        $member = $this->member('member');
        $this->actingAs($member)->get(route('advances.collect', [$this->project, $last]))->assertOk()
            ->assertSee('Compensar una aportación pendiente')->assertSee('Asumir como gasto propio');
        $this->get($this->url($last))->assertOk()->assertSeeInOrder(['Supermercado', 'Limpieza', 'Herramientas', 'Farmacia'])
            ->assertSee('120,00 €')->assertSee('Consumir presupuesto')->assertDontSee('name="financial_account_id"', false);
        $this->post($this->url($last), $this->form($last))->assertSessionHasNoErrors();
        $op = $this->project->advanceOperations()->sole();
        self::assertSame([$first->id => 3500, $second->id => 1800, $third->id => 4200, $last->id => 500],
            $op->allocations()->orderBy('id')->pluck('amount_cents', 'advance_id')->all());
        self::assertSame(2000, $this->pending());
        self::assertSame(12000, $this->pending('2025-12-31'));
        self::assertSame(0, $op->budgetAmountCents());
        self::assertSame(0, $this->balances->amountDue($op));
        self::assertSame(188000, $this->bank->currentBalanceCents());
        self::assertSame(4, $this->bank->entries()->count());
        $this->assertDatabaseHas('audit_logs', ['subject_type' => 'advance_operation', 'subject_id' => $op->id, 'actor_user_id' => $member->id]);
        $this->get(route('advances.show', [$this->project, $last->party_id, 'contribution' => $op->id]))
            ->assertOk()->assertSee('Saldada')->assertSee('Ver reparto')->assertDontSee('Registrar el pago de la diferencia');
    }

    public function test_budgeted_contribution_and_later_partial_payments_are_counted_once(): void
    {
        $advance = $this->expense('80');
        $child = $this->project->categories()->where('type', 'expense')->whereNotNull('parent_id')->firstOrFail();
        $this->actingAs($this->member('administrator'))->post($this->url($advance), [
            'consume_budget' => 1, 'budget_month' => '2026-01', 'category_id' => $child->parent_id, 'subcategory_id' => $child->id,
        ] + $this->form($advance))->assertSessionHasNoErrors();
        $op = $this->project->advanceOperations()->sole();
        $url = route('advances.payment', [$this->project, $op]);
        $show = route('advances.show', [$this->project, $op->party_id]);
        self::assertSame(0, $this->pending());
        self::assertSame(2000, $this->balances->amountDue($op));
        self::assertSame(192000, $this->bank->currentBalanceCents());
        $this->get($show)->assertOk()->assertSee('Registrar el pago de la diferencia')->assertSee('Presupuesto de 01/2026')->assertSee($child->name);
        $this->get($url)->assertOk()->assertSee('20,00')->assertSee('Cuenta de origen');
        $old = $this->payment();
        $this->post($url, ['amount' => '7,50'] + $old)->assertSessionHasNoErrors();
        self::assertSame(1250, $this->balances->amountDue($op));
        $this->post($url, ['amount' => '7,50'] + $old)->assertSessionHasErrors('due_cents');
        $this->post($url, ['amount' => '12,50', 'request_id' => $old['request_id']] + $this->payment(1250))->assertSessionHasErrors('request_id');
        self::assertSame(2, $this->bank->entries()->count());
        $this->post($url, ['amount' => '12,50'] + $this->payment(1250))->assertSessionHasNoErrors();
        self::assertSame(0, $this->balances->amountDue($op));
        self::assertSame(190000, $this->bank->currentBalanceCents());
        self::assertSame(3, $this->bank->entries()->count());
        self::assertSame(10000, $this->balances->additionalBudgetExpense($this->project, CarbonImmutable::parse('2026-01-01')));
        self::assertSame(0, $this->balances->additionalBudgetExpense($this->project, CarbonImmutable::now()));
        self::assertSame(0, app(BuildProjectMonthSummary::class)->handle($this->project, CarbonImmutable::now())['expense_cents']);
        $this->get($show)->assertOk()->assertSee('Pago desde Banco')->assertSee('Saldada');
        $this->get(route('movements.index', [$this->project, 'month' => '2026-02']))->assertOk()->assertSee('Ver aportación')->assertDontSee('>Editar<', false);
        $this->delete(route('movements.destroy', [$this->project, $op->payments()->firstOrFail()->movement_id]))->assertSessionHasErrors('movement');
        $this->get($url)->assertRedirect()->assertSessionHasErrors('contribution');
    }

    public function test_manual_split_leaves_the_chosen_expense_open_and_can_be_assumed_in_a_previous_month(): void
    {
        $first = $this->expense('70');
        $second = $this->expense('50', '2025-12-03', 'Cine');
        $this->post($this->url($first), [
            'distribution' => 'manual', 'parts' => [$first->id => '50', $second->id => '50'],
        ] + $this->form($first))->assertSessionHasNoErrors();
        self::assertSame([$first->id => 2000], $this->balances->available($first->party, CarbonImmutable::now()));
        $url = $this->url($first, true);
        $this->get($url)->assertOk()->assertSee('Importe que asumes')->assertSee('20,00')->assertDontSee('name="distribution"', false);
        $data = $this->form($first, true);
        $this->post($url, $data)->assertSessionHasErrors('allocations');
        $this->post($url, ['amount' => '15,55'] + $data)->assertSessionHasNoErrors();
        self::assertSame(445, $this->pending());
        self::assertSame(1555, $this->balances->additionalBudgetExpense($this->project, CarbonImmutable::parse('2025-12-01')));
        self::assertSame(188000, $this->bank->currentBalanceCents());
        self::assertSame(2, $this->project->movements()->count());
        $this->get(route('advances.show', [$this->project, $first->party_id, 'focus' => $first->id]))
            ->assertOk()->assertSee('Presupuesto de 12/2025')->assertSee('15,55 €');
        $this->get(route('movements.index', [$this->project, 'month' => '2025-12']))
            ->assertOk()->assertSee('Asumido como gasto · 15,55 €')->assertSee('Aportación · 50,00 €');
    }

    public function test_equal_amounts_and_retroactive_order_do_not_use_payments_from_later_dates(): void
    {
        $first = $this->expense('100');
        $this->expense('20', '2026-01-03', 'Posterior');
        $this->post($this->url($first), ['occurred_on' => '2025-12-02'] + $this->form($first))->assertSessionHasNoErrors();
        $op = $this->project->advanceOperations()->sole();
        self::assertSame(0, $this->balances->amountDue($op));
        self::assertSame(0, $this->pending('2025-12-31'));
        self::assertSame(2000, $this->pending());
        self::assertSame(2, $this->bank->entries()->count());
        $this->get($this->url($first))->assertRedirect();
    }

    public function test_invalid_or_stale_allocations_and_dates_leave_every_pending_amount_intact(): void
    {
        $first = $this->expense('80');
        $old = $this->form($first);
        $second = $this->expense('40', '2026-01-08', 'Material');
        $other = $this->expense('30', '2025-12-05', 'Seguro', 'Familia');
        $url = $this->url($first);
        $this->post($url, $old)->assertSessionHasErrors('snapshot');
        $data = $this->form($first);
        foreach ([[$other->id => '5'], [$first->id => '80,01'], [$first->id => '80', $second->id => '21'], [$first->id => '0']] as $parts) {
            $this->post($url, ['distribution' => 'manual', 'parts' => $parts] + $data)->assertSessionHasErrors('allocations');
        }
        $this->post($url, ['distribution' => 'manual', 'parts' => [$second->id => '10'], 'occurred_on' => '2025-12-15'] + $data)->assertSessionHasErrors('allocations');
        $this->post($url, ['occurred_on' => '2026-02-21'] + $data)->assertSessionHasErrors('occurred_on');
        $this->post($url, ['amount' => '-5'] + $data)->assertSessionHasErrors('amount');
        $this->post($url, ['financial_account_id' => $this->bank->id] + $data)->assertSessionHasErrors('financial_account_id');
        $this->post($url, ['consume_budget' => 1] + $data)->assertSessionHasErrors(['category_id', 'budget_month']);
        $this->post($url, ['consume_budget' => 1, 'budget_month' => '2026-03', 'category_id' => $first->movement->category_id] + $data)->assertSessionHasErrors('budget_month');
        self::assertSame(15000, $this->pending());
        self::assertSame(0, $this->project->advanceOperations()->count());
    }

    public function test_payment_requires_confirmation_and_a_compatible_account_and_cannot_exceed_the_due_amount(): void
    {
        $advance = $this->expense('80');
        $this->post($this->url($advance), $this->form($advance))->assertSessionHasNoErrors();
        $contribution = $this->project->advanceOperations()->sole();
        $url = route('advances.payment', [$this->project, $contribution]);
        $other = $this->createProject('Ajeno');
        $this->post($url, ['paid' => 0] + $this->payment())->assertSessionHasErrors('paid');
        $this->post($url, ['amount' => '20,01'] + $this->payment())->assertSessionHasErrors('amount');
        $this->post($url, ['occurred_on' => '2025-12-31'] + $this->payment())->assertSessionHasErrors('occurred_on');
        $this->post($url, ['financial_account_id' => $other->financialAccounts()->sole()->id] + $this->payment())->assertSessionHasErrors('financial_account_id');
        $this->get(route('advances.payment', [$other, $contribution]))->assertNotFound();
        $this->bank->update(['archived_at' => now()]);
        $this->post($url, $this->payment())->assertSessionHasErrors('financial_account_id');
        $this->actingAs($this->member('reader'))->get($url)->assertForbidden();
        $this->post($url, $this->payment())->assertForbidden();
        self::assertSame(1, $this->bank->entries()->count());
        self::assertSame(2000, $this->balances->amountDue($contribution));
    }

    public function test_permissions_isolation_and_active_expense_categories_are_enforced(): void
    {
        $advance = $this->expense('100');
        $data = $this->form($advance, true);
        $url = $this->url($advance, true);
        $other = $this->createProject('Compartido');
        $category = $other->categories()->where('type', 'expense')->whereNull('parent_id')->firstOrFail();
        $this->post($url, ['category_id' => $category->id] + $data)->assertSessionHasErrors('category_id');
        $this->post($url, ['subcategory_id' => $category->id] + $data)->assertSessionHasErrors('category_id');
        $this->get(route('advances.settle', [$other, $advance, 'asumir']))->assertNotFound();
        $this->post(route('advances.settle', [$other, $advance, 'asumir']), $data)->assertNotFound();
        foreach ([$this->member('reader'), User::factory()->create()] as $user) {
            $this->actingAs($user)->get($url)->assertForbidden();
            $this->post($url, $data)->assertForbidden();
            $this->post($this->url($advance), $this->form($advance))->assertForbidden();
        }
        $this->actingAs($this->owner);
        $advance->movement->category->update(['archived_at' => now()]);
        $this->post($url, $data)->assertSessionHasErrors('category_id');
        $this->project->update(['archived_at' => now()]);
        $this->post($url, $data)->assertForbidden();
        $this->get($url)->assertForbidden();
        self::assertSame(10000, $this->pending());
    }
}
