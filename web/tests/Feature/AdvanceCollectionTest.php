<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Advances\AdvanceBalances;
use App\Actions\Advances\CollectAdvance;
use App\Actions\Movements\RebuildMovementEntries;
use App\Actions\Projects\CreateProject;
use App\Actions\Reports\BuildProjectMonthSummary;
use App\Enums\AdvanceOperationKind;
use App\Models\Advance;
use App\Models\FinancialAccount;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdvanceCollectionTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private FinancialAccount $bank;

    private User $owner;

    private Advance $advance;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-02-20 12:00', 'Europe/Madrid'));
        $this->owner = User::factory()->create();
        $this->project = $this->createProject('Personal');
        $this->bank = $this->project->financialAccounts()->sole();
        $this->actingAs($this->owner);
        $this->advance = $this->expense('Antivirus');
        $this->url = route('advances.collect', [$this->project, $this->advance]);
    }

    private function createProject(string $name): Project
    {
        return app(CreateProject::class)->handle($this->owner, [
            'name' => $name, 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '2000', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
    }

    private function expense(string $concept): Advance
    {
        $party = $this->project->advanceParties()->firstOrCreate(['name' => 'Juan'], ['created_by_user_id' => $this->owner->id]);
        $this->post(route('movements.store', $this->project), [
            'type' => 'expense', 'concept' => $concept, 'amount' => '55', 'occurred_on' => '2025-12-10',
            'category_id' => $this->project->categories()->where('type', 'expense')->whereNull('parent_id')->firstOrFail()->id,
            'financial_account_id' => $this->bank->id, 'allow_duplicate' => 1,
            'has_advance' => 1, 'advance_party_id' => $party->id, 'advance_amount' => '55',
        ])->assertSessionHasNoErrors();

        return $party->advances()->latest('id')->firstOrFail();
    }

    private function income(array $changes = [], ?Project $project = null): Movement
    {
        $project ??= $this->project;
        $income = $project->movements()->create($changes + [
            'type' => 'income', 'concept' => 'Bizum de Juan', 'amount_cents' => 7000, 'occurred_on' => '2026-01-08',
            'category_id' => $project->categories()->where('type', 'income')->whereNull('parent_id')->firstOrFail()->id,
            'financial_account_id' => $project->financialAccounts()->firstOrFail()->id,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        app(RebuildMovementEntries::class)->handle($income);

        return $income->refresh();
    }

    private function form(string $amount, ?Movement $income = null, ?Advance $advance = null): array
    {
        $target = app(CollectAdvance::class)->target($this->project, ($advance ?? $this->advance)->id);

        return [
            'request_id' => (string) Str::uuid(), 'advance_key' => CollectAdvance::targetKey($target),
            'method' => $income ? 'link' : 'receive', 'amount' => $amount,
        ] + ($income ? ['income_id' => $income->id, 'income_keys' => [$income->id => CollectAdvance::movementKey($income)]] : [
            'occurred_on' => '2025-12-22', 'concept' => 'Pago recibido', 'financial_account_id' => $this->bank->id,
        ]);
    }

    private function pending(string $date = '2026-02-20'): int
    {
        return app(AdvanceBalances::class)->outstanding($this->project, CarbonImmutable::parse($date));
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $this->project->memberships()->create(['user_id' => $user->id, 'role' => $role, 'joined_at' => now(), 'added_by_user_id' => $this->owner->id]);

        return $user;
    }

    public function test_member_collects_partial_amounts_across_years_in_different_accounts(): void
    {
        $savings = $this->bank->replicate()->fill(['name' => 'Ahorros', 'type' => 'savings', 'initial_balance_cents' => 0]);
        $savings->save();
        $actor = $this->member('member');
        $party = route('advances.show', [$this->project, $this->advance->party_id]);
        $this->actingAs($actor)->get($party)->assertOk()->assertSee($this->url);
        $this->get($this->url)->assertOk()->assertSee('Registrar reembolso')->assertSee('Ahorros')->assertSee('55,00');
        $this->post($this->url, $this->form('30,00'))->assertSessionHasNoErrors()->assertRedirect($party.'?focus='.$this->advance->id);
        $operation = $this->project->advanceOperations()->sole();
        self::assertSame(AdvanceOperationKind::Reimbursement, $operation->kind);
        self::assertSame(0, $operation->movement->budget_amount_cents);
        self::assertSame('Reembolso de adelanto', $operation->movement->typeLabel());
        self::assertSame(3000, $operation->movement->entries()->sole()->signed_amount_cents);
        self::assertSame(197500, $this->bank->currentBalanceCents());
        self::assertSame(2500, $this->pending());
        $this->assertDatabaseHas('audit_logs', ['subject_type' => 'movement', 'subject_id' => $operation->movement_id, 'actor_user_id' => $actor->id, 'action' => 'created']);
        $this->post($this->url, ['occurred_on' => '2026-01-10', 'financial_account_id' => $savings->id] + $this->form('25'))->assertSessionHasNoErrors();
        self::assertSame(2500, $this->pending('2025-12-31'));
        self::assertSame(0, $this->pending());
        self::assertSame(2500, $savings->currentBalanceCents());
        self::assertSame(197500, $this->bank->currentBalanceCents());
        foreach (['2025-12-01', '2026-01-01'] as $date) {
            $summary = app(BuildProjectMonthSummary::class)->handle($this->project, CarbonImmutable::parse($date));
            self::assertSame(0, $summary['expense_cents']);
            self::assertSame(0, $summary['income_cents']);
        }
        $this->get($party.'?focus='.$this->advance->id)->assertOk()->assertSee('Ver cobro en Ahorros')->assertDontSee('>Compensar<', false);
        $this->get($this->url)->assertRedirect()->assertSessionHasErrors('advance');
    }

    public function test_existing_income_can_cover_two_expenses_without_adding_or_rebuilding_a_bank_entry(): void
    {
        $other = $this->expense('Farmacia');
        $income = $this->income();
        $entry = $income->entries()->sole();
        $original = $income->only('financial_account_id', 'amount_cents', 'category_id', 'concept');
        $this->actingAs($this->member('administrator'))->get($this->url.'?method=link')->assertOk()->assertSee('Bizum de Juan')->assertSee('70,00 €');
        $this->post($this->url, $this->form('54.99', $income))->assertSessionHasNoErrors();
        self::assertSame(1501, $income->refresh()->budget_amount_cents);
        self::assertSame('Ingreso con reembolso', $income->typeLabel());
        self::assertSame(5501, $this->pending());
        $this->get($this->url.'?method=link')->assertOk()->assertSee('Disponible de 70,00 €')->assertSee('15,01 €');
        $next = route('advances.collect', [$this->project, $other]);
        $this->post($next, $this->form('15,02', $income, $other))->assertSessionHasErrors('amount');
        $this->post($next, $this->form('15,01', $income, $other))->assertSessionHasNoErrors();
        self::assertSame(0, $income->refresh()->budget_amount_cents);
        self::assertSame($original, $income->only('financial_account_id', 'amount_cents', 'category_id', 'concept'));
        self::assertSame('2026-01-08', $income->occurred_on->toDateString());
        self::assertSame($entry->id, $income->entries()->sole()->id);
        self::assertSame(196000, $this->bank->currentBalanceCents());
        self::assertSame(3, $this->project->movements()->count());
        self::assertSame(4000, $this->pending());
        $this->get($next.'?method=link')->assertDontSee('Bizum de Juan');
        $this->get(route('movements.index', [$this->project, 'month' => '2026-01', 'movement' => $income->id]))
            ->assertOk()->assertSee('Ingreso ordinario 0,00 €')->assertSee('Antivirus')->assertSee('Farmacia')->assertDontSee('>Editar<', false);
        $this->get(route('movements.index', [$this->project, 'month' => '2025-12', 'movement' => $other->movement_id]))
            ->assertOk()->assertSee('Ingreso vinculado · 15,01 € · Bizum de Juan')->assertDontSee('Antivirus');
        $this->get(route('movements.edit', [$this->project, $income]))->assertRedirect()->assertSessionHasErrors('movement');
        $this->delete(route('movements.destroy', [$this->project, $income]))->assertSessionHasErrors('movement');
        $this->delete(route('movements.destroy', [$this->project, $other->movement]))->assertSessionHasErrors('movement');
    }

    public function test_duplicate_submissions_stale_forms_and_failed_posts_leave_no_extra_entries(): void
    {
        $request = $this->form('10');
        $this->post($this->url, $request)->assertSessionHasNoErrors();
        $this->post($this->url, $request)->assertSessionHasErrors('advance');
        $this->post($this->url, ['request_id' => $request['request_id']] + $this->form('5'))->assertSessionHasErrors('request_id');
        self::assertSame(1, $this->project->advanceOperations()->count());
        self::assertSame(2, $this->bank->entries()->count());
        self::assertSame(2, $this->project->movements()->count());
        $income = $this->income();
        $stale = $this->form('15', $income);
        $income->update(['concept' => 'Otro cobro']);
        $this->post($this->url, $stale)->assertSessionHasErrors('income_id');
        self::assertNull($income->refresh()->budget_amount_cents);
        self::assertSame(4500, $this->pending());
    }

    public function test_rejects_bad_dates_ineligible_accounts_and_excesses_without_writing(): void
    {
        foreach (['-3', '0', '55,01', '10,111'] as $invalid) {
            $this->post($this->url, $this->form($invalid))->assertSessionHasErrors('amount');
        }
        foreach (['2025-12-09', '2026-02-21', '2026-02-30'] as $invalid) {
            $this->post($this->url, ['occurred_on' => $invalid] + $this->form('10'))->assertSessionHasErrors('occurred_on');
        }
        $other = $this->createProject('Compartido');
        $this->post($this->url, ['financial_account_id' => $other->financialAccounts()->sole()->id] + $this->form('10'))->assertSessionHasErrors('financial_account_id');
        $this->bank->update(['initial_balance_date' => '2026-01-01']);
        $this->post($this->url, $this->form('10'))->assertSessionHasErrors('occurred_on');
        foreach ([['type' => 'credit_card'], ['type' => 'external_investment'], ['type' => 'checking', 'archived_at' => now()]] as $changes) {
            $this->bank->update($changes);
            $this->post($this->url, $this->form('10'))->assertSessionHasErrors('financial_account_id');
            $this->get($this->url)->assertOk()->assertDontSee('Registrar reembolso');
        }
        self::assertSame(5500, $this->pending());
        self::assertSame(1, $this->bank->entries()->count());
    }

    public function test_picker_and_submission_exclude_ineligible_incomes_and_keep_the_unused_amount_ordinary(): void
    {
        $invalid = [
            $this->income(['occurred_on' => '2025-12-09']),
            $this->income(['occurred_on' => '2026-02-21']),
            $this->income(['trashed_at' => now()]),
            $this->income([], $this->createProject('Otro proyecto')),
            $this->advance->movement,
        ];
        foreach ($invalid as $source) {
            $this->post($this->url, $this->form('10', $source))->assertSessionHasErrors('income_id');
        }
        $this->get($this->url.'?method=link')->assertOk()->assertDontSee('Bizum de Juan');
        $income = $this->income(['concept' => 'Cobro mixto']);
        $this->post($this->url, ['financial_account_id' => $this->bank->id] + $this->form('25', $income))->assertSessionHasErrors('financial_account_id');
        $this->post($this->url, $this->form('25', $income))->assertSessionHasNoErrors();
        self::assertSame(4500, app(BuildProjectMonthSummary::class)->handle($this->project, CarbonImmutable::parse('2026-01-01'))['income_cents']);
        self::assertSame(3000, $this->pending());
        $this->assertDatabaseHas('audit_logs', ['subject_type' => 'movement', 'subject_id' => $income->id, 'action' => 'updated']);
    }

    public function test_project_and_party_boundaries_apply_to_both_methods(): void
    {
        $income = $this->income();
        $data = $this->form('10');
        $link = $this->form('20', $income);
        $party = route('advances.show', [$this->project, $this->advance->party_id]);
        $other = $this->createProject('Otro');
        $otherUrl = route('advances.collect', [$other, $this->advance]);
        $this->get($otherUrl)->assertNotFound();
        $this->post($otherUrl, $link)->assertNotFound();
        $this->actingAs($this->member('reader'))->get($party)->assertOk()->assertDontSee('>Compensar<', false);
        foreach ([User::factory()->create(), $this->member('reader')] as $user) {
            $this->actingAs($user)->get($this->url)->assertForbidden();
            $this->post($this->url, $data)->assertForbidden();
            $this->post($this->url, $link)->assertForbidden();
        }
        $this->actingAs($this->owner);
        $this->advance->party->update(['archived_at' => now()]);
        $this->post($this->url, $link)->assertSessionHasErrors('advance');
        $this->project->update(['archived_at' => now()]);
        $this->get($this->url)->assertForbidden();
        $this->post($this->url, $data)->assertForbidden();
        self::assertSame(5500, $this->pending());
    }

    public function test_search_and_deep_links_reach_older_records_beyond_the_first_page(): void
    {
        $income = $this->income(['concept' => 'Primero']);
        for ($i = 1; $i <= 6; $i++) {
            $this->income(['concept' => 'Otro '.$i]);
        }
        $this->get($this->url.'?method=link')->assertSee('Siguiente')->assertDontSee('Primero');
        $this->get($this->url.'?method=link&page=2')->assertSee('Primero');
        $this->get($this->url.'?method=link&q=Primero')->assertSee('Primero')->assertDontSee('Otro 1');
        for ($i = 1; $i <= 20; $i++) {
            $this->expense('Gasto '.$i);
        }
        $this->post($this->url, $this->form('20', $income))->assertSessionHasNoErrors();
        $this->get(route('advances.show', [$this->project, $this->advance->party_id, 'focus' => $this->advance->id]))
            ->assertOk()->assertSee('Página 2 de 2')->assertSee('Antivirus')->assertSee('Ingreso vinculado')->assertDontSee('Gasto 20');
    }
}
