<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Advances\AdvanceBalances;
use App\Actions\Advances\AdvanceLedger;
use App\Actions\Advances\AdvancePosting;
use App\Actions\Projects\CreateProject;
use App\Actions\Reports\BuildProjectMonthSummary;
use App\Enums\AdvanceOperationKind;
use App\Models\AdvanceParty;
use App\Models\FinancialAccount;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExpenseAdvanceTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    private FinancialAccount $bank;

    private string $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-02-20 12:00', 'Europe/Madrid'));
        $this->owner = User::factory()->create();
        $this->project = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Personal', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '2000', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $this->bank = $this->project->financialAccounts()->sole();
        $this->store = route('movements.store', $this->project);
        $this->actingAs($this->owner);
    }

    private function participant(string $role): User
    {
        $user = User::factory()->create();
        $this->project->memberships()->create(['user_id' => $user->id, 'role' => $role, 'joined_at' => now(), 'added_by_user_id' => $this->owner->id]);

        return $user;
    }

    private function party(string $name = 'Juan'): AdvanceParty
    {
        return $this->project->advanceParties()->create(['name' => $name, 'created_by_user_id' => $this->owner->id]);
    }

    private function expense(array $data = []): array
    {
        return $data + [
            'type' => 'expense', 'concept' => 'Antivirus', 'amount' => '55,00', 'occurred_on' => '2025-12-10',
            'category_id' => $this->project->categories()->where('type', 'expense')->whereNull('parent_id')->firstOrFail()->id,
            'financial_account_id' => $this->bank->id, 'show_in_calendar' => 1,
        ];
    }

    private function withAdvance(AdvanceParty $party, string $amount, array $extra = []): array
    {
        return $this->expense($extra + ['has_advance' => 1, 'advance_party_id' => $party->id, 'advance_amount' => $amount]);
    }

    private function checkAmounts(int $bank, int $expense, int $pending): void
    {
        self::assertSame($bank, $this->bank->currentBalanceCents());
        $report = app(BuildProjectMonthSummary::class)->handle($this->project, CarbonImmutable::parse('2025-12-01'));
        self::assertSame($expense, $report['expense_cents']);
        self::assertSame($pending, app(AdvanceBalances::class)->outstanding($this->project, CarbonImmutable::now()));
    }

    public function test_a_member_can_create_a_party_and_a_full_advance_in_one_payment(): void
    {
        $member = $this->participant('member');
        $this->actingAs($member)->get(route('movements.create', $this->project))->assertOk()
            ->assertSee('He adelantado dinero')->assertSee('Nueva persona o entidad')->assertSee('Consume presupuesto');
        $this->post($this->store, $this->expense(['has_advance' => 1, 'advance_party_id' => 'new',
            'advance_party_name' => '  Cuenta    común ', 'advance_amount' => '55,00']))->assertSessionHasNoErrors();
        $party = $this->project->advanceParties()->sole();
        self::assertSame('Cuenta común', $party->name);
        self::assertSame($member->id, $party->created_by_user_id);
        $payment = $this->project->movements()->sole();
        self::assertSame(-5500, $payment->entries()->sole()->signed_amount_cents);
        self::assertTrue($payment->show_in_calendar);
        self::assertSame(0, $payment->budget_amount_cents);
        self::assertSame($party->id, $payment->advance->party_id);
        $this->checkAmounts(194500, 0, 5500);
        $this->get(route('movements.index', [$this->project, 'month' => '2025-12']))->assertOk()
            ->assertSee('Adelanto · Cuenta común')->assertSee('Por recuperar 55,00 €')->assertDontSee('>Devolver<', false)
            ->assertSeeText('Saldo 1.945,00 €');
        $this->get(route('advances.show', [$this->project, $party]))->assertOk()->assertSee('Antivirus');
        $this->assertDatabaseHas('audit_logs', ['subject_type' => 'advance', 'subject_id' => $payment->advance->id, 'actor_user_id' => $member->id]);
    }

    public function test_a_previous_payment_can_be_reclassified_resized_reassigned_and_unlinked(): void
    {
        $juan = $this->party();
        $family = $this->party('Familia');
        $this->post($this->store, $this->expense())->assertSessionHasNoErrors();
        $payment = $this->project->movements()->sole();
        $url = route('movements.update', [$this->project, $payment]);
        $entryId = $payment->entries()->sole()->id;
        $this->checkAmounts(194500, 5500, 0);
        $this->patch($url, $this->withAdvance($juan, '30', ['advance_original' => 'none']))->assertSessionHasNoErrors();
        self::assertSame($entryId, $payment->entries()->sole()->id);
        $this->checkAmounts(194500, 2500, 3000);
        $this->get(route('movements.edit', [$this->project, $payment]))->assertOk()->assertSee('value="30,00"', false);
        $key = $payment->advance->editKey();
        $this->patch($url, $this->withAdvance($juan, '14.99', ['amount' => '20,01', 'advance_original' => $key]))->assertSessionHasNoErrors();
        $this->checkAmounts(197999, 502, 1499);
        $this->patch($url, $this->expense(['advance_original' => $key, 'has_advance' => 0]))->assertSessionHasErrors('advance');
        $this->checkAmounts(197999, 502, 1499);
        $this->patch($url, $this->withAdvance($family, '12,45'))->assertSessionHasNoErrors();
        self::assertSame($family->id, $payment->fresh()->advance->party_id);
        self::assertSame(0, $juan->advances()->count());
        $this->checkAmounts(194500, 4255, 1245);
        $revisedEntryId = $payment->entries()->sole()->id;
        $this->patch($url, $this->expense(['has_advance' => 0]))->assertSessionHasNoErrors();
        self::assertSame($revisedEntryId, $payment->entries()->sole()->id);
        self::assertNull($payment->fresh()->advance);
        self::assertNull($payment->fresh()->budget_amount_cents);
        self::assertSame(-5500, $payment->entries()->sole()->signed_amount_cents);
        $this->assertDatabaseHas('audit_logs', ['subject_type' => 'advance', 'action' => 'unlinked']);
        $this->checkAmounts(194500, 5500, 0);
    }

    public function test_partial_refunds_limit_both_the_advance_and_the_commercial_refund(): void
    {
        $juan = $this->party();
        $this->post($this->store, $this->withAdvance($juan, '30'))->assertSessionHasNoErrors();
        $payment = $this->project->movements()->sole();
        $params = [$this->project, $payment];
        $this->get(route('movements.refund.create', $params))->assertOk()->assertSee('25,00 €');
        $refund = ['concept' => 'Comercio', 'occurred_on' => '2025-12-11', 'amount' => '25'];
        $this->post(route('movements.refund.store', $params), ['amount' => '25,01'] + $refund)->assertSessionHasErrors('amount');
        $this->post(route('movements.refund.store', $params), $refund)->assertSessionHasNoErrors();
        $this->patch(route('movements.update', $params), $this->withAdvance($juan, '30,01'))->assertSessionHasErrors('advance');
        $this->patch(route('movements.update', $params), $this->expense(['has_advance' => 1,
            'advance_amount' => '55', 'advance_party_id' => 'new', 'advance_party_name' => 'Inválida']))->assertSessionHasErrors('advance');
        self::assertSame(1, $this->project->advanceParties()->count());
        self::assertSame($juan->id, $payment->fresh()->advance->party_id);
        $this->checkAmounts(197000, 0, 3000);
    }

    public function test_compensated_parts_protect_the_party_and_set_the_minimum_even_with_a_modified_request(): void
    {
        $juan = $this->party();
        $this->post($this->store, $this->withAdvance($juan, '55'))->assertSessionHasNoErrors();
        $payment = $this->project->movements()->sole();
        app(AdvanceLedger::class)->post($this->project, $this->owner, $juan->id,
            new AdvancePosting(AdvanceOperationKind::Contribution, 3000, CarbonImmutable::parse('2026-01-10'), 'Compensación', (string) Str::uuid()));
        $url = route('movements.update', [$this->project, $payment]);
        $this->get(route('movements.edit', [$this->project, $payment]))->assertOk()->assertSee('Ya se han aplicado 30,00 €');
        $this->patch($url, $this->expense(['has_advance' => 0]))->assertSessionHasErrors('advance');
        $this->patch($url, $this->withAdvance($this->party('Otra'), '55'))->assertSessionHasErrors('advance');
        $this->patch($url, $this->withAdvance($juan, '29,99'))->assertSessionHasErrors('advance');
        $this->patch($url, $this->withAdvance($juan, '40', ['occurred_on' => '2026-01-11']))->assertSessionHasErrors('occurred_on');
        $this->checkAmounts(194500, 0, 2500);
        $this->patch($url, $this->withAdvance($juan, '40'))->assertSessionHasNoErrors();
        $this->checkAmounts(194500, 1500, 1000);
        self::assertSame(1, $payment->fresh()->advance->activeAllocations()->count());
    }

    public function test_invalid_incomes_parties_and_amounts_never_create_partial_records(): void
    {
        $juan = $this->party();
        $archived = $this->party('Archivada');
        $archived->update(['archived_at' => now()]);
        $other = Project::factory()->for($this->owner, 'creator')->create();
        $foreign = $other->advanceParties()->create(['name' => 'Ajena', 'created_by_user_id' => $this->owner->id]);
        $this->get(route('movements.create', $this->project))->assertOk()->assertDontSee('>Archivada<', false)->assertDontSee('>Ajena<', false);
        $this->post($this->store, $this->withAdvance($foreign, '55'))->assertSessionHasErrors('advance_party_id');
        $this->post($this->store, $this->withAdvance($archived, '55'))->assertSessionHasErrors('advance_party_id');
        $this->post($this->store, $this->withAdvance($juan, '55', ['type' => 'income',
            'category_id' => $this->project->categories()->where('type', 'income')->whereNull('parent_id')->firstOrFail()->id]))
            ->assertSessionHasErrors('advance');
        $this->post($this->store, $this->expense(['has_advance' => 1, 'advance_amount' => '55',
            'advance_party_id' => 'new', 'advance_party_name' => 'JUAN']))->assertSessionHasErrors('advance_party_name');
        foreach (['0', '-0,01', '55,01', '', '1,234', 'NaN', '1e2'] as $amount) {
            $this->post($this->store, $this->withAdvance($juan, $amount))->assertSessionHasErrors('advance_amount');
        }
        $this->actingAs($this->participant('reader'))->post($this->store, $this->withAdvance($juan, '55'))->assertForbidden();
        $this->project->update(['archived_at' => now()]);
        $this->actingAs($this->owner)->post($this->store, $this->withAdvance($juan, '55'))->assertForbidden();
        self::assertSame(0, $this->project->movements()->count());
        self::assertSame(0, $this->project->advances()->count());
        self::assertSame(2, $this->project->advanceParties()->count());
        $this->checkAmounts(200000, 0, 0);
    }

    public function test_duplicate_warning_preserves_the_advance_without_creating_a_party_until_accepted(): void
    {
        $this->post($this->store, $this->expense())->assertSessionHasNoErrors();
        $data = $this->expense(['has_advance' => 1, 'advance_party_id' => 'new', 'advance_party_name' => 'Familia', 'advance_amount' => '12,34']);
        $this->from(route('movements.create', $this->project))->post($this->store, $data)
            ->assertSessionHas('possible_duplicate')->assertSessionHasInput('advance_amount', '12,34');
        self::assertSame(0, $this->project->advanceParties()->count());
        $this->get(route('movements.create', $this->project))->assertOk()->assertSee('Guardar igualmente')
            ->assertSee('value="Familia"', false)->assertSee('value="12,34"', false);
        $this->post($this->store, ['allow_duplicate' => 1] + $data)->assertSessionHasNoErrors();
        $this->checkAmounts(189000, 9766, 1234);
        self::assertSame(1, $this->project->advanceParties()->count());
    }
}
