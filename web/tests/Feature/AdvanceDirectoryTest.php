<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Advances\AdvanceLedger;
use App\Actions\Advances\AdvancePosting;
use App\Actions\Projects\CreateProject;
use App\Enums\AdvanceOperationKind;
use App\Models\AdvanceParty;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdvanceDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-02-20 12:00', 'Europe/Madrid'));
        $this->owner = User::factory()->create();
        $this->project = $this->project($this->owner);
    }

    private function project(User $owner): Project
    {
        return app(CreateProject::class)->handle($owner, [
            'name' => 'Casa', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '2000', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
    }

    private function participant(string $role): User
    {
        $user = User::factory()->create();
        $this->project->memberships()->create(['user_id' => $user->id, 'role' => $role,
            'joined_at' => now(), 'added_by_user_id' => $this->owner->id]);

        return $user;
    }

    private function party(string $name, ?Project $project = null): AdvanceParty
    {
        $project ??= $this->project;

        return $project->advanceParties()->create(['name' => $name, 'created_by_user_id' => $project->creator_user_id]);
    }

    private function payment(int $cents, string $concept, string $type = 'expense', string $date = '2025-12-01'): Movement
    {
        return $this->project->movements()->create([
            'concept' => $concept, 'type' => $type, 'amount_cents' => $cents, 'occurred_on' => $date,
            'financial_account_id' => $this->project->financialAccounts()->firstOrFail()->id,
            'category_id' => $this->project->categories()->where('type', $type)->firstOrFail()->id,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
    }

    public function test_navigation_and_creating_a_party_do_not_add_users_accounts_or_movements(): void
    {
        $member = $this->participant('member');
        $url = route('advances.index', $this->project);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($member)->get($url)->assertOk()->assertSee('aria-current="page"', false)
            ->assertSeeInOrder(['Finanzas', 'Créditos', 'Adelantos', 'Patrimonio'])
            ->assertSee('Añadir persona o entidad')->assertSee('Todavía no hay personas');
        $this->post(route('advances.store', $this->project), ['name' => '   Cuenta    común   '])
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $party = $this->project->advanceParties()->sole();
        self::assertSame('Cuenta común', $party->name);
        self::assertSame($member->id, $party->created_by_user_id);
        $this->get($url)->assertOk()->assertSee('Cuenta común')->assertSee('Sin adelantos');
        $this->get(route('advances.show', [$this->project, $party]))->assertOk()->assertDontSee('Cambiar nombre')->assertDontSee('>Archivar<', false);
        self::assertSame(2, User::count());
        self::assertSame(2, $this->project->memberships()->count());
        self::assertSame(1, $this->project->financialAccounts()->count());
        self::assertSame(0, $this->project->movements()->count());
    }

    public function test_renaming_archiving_and_restoring_keep_the_history_and_project_unique_names(): void
    {
        $admin = $this->participant('administrator');
        $party = $this->party('Pablo');
        $other = $this->party('María');
        $params = [$this->project, $party];
        $store = route('advances.store', $this->project);
        $this->actingAs($admin);
        foreach ([' ', str_repeat('x', 121), ['123'], '  pABLO  '] as $invalid) {
            $this->post($store, ['name' => $invalid])->assertSessionHasErrors('name');
        }
        $this->patch(route('advances.update', $params), ['name' => $other->name])->assertSessionHasErrors('name');
        $this->patch(route('advances.update', $params), ['name' => 'Casa <em>nueva</em>'])->assertSessionHasNoErrors();
        $this->get(route('advances.show', $params))->assertOk()->assertSee('Casa <em>nueva</em>')->assertDontSee('<em>nueva</em>', false)
            ->assertSee('data-confirm-label="Archivar"', false);
        $this->post(route('advances.archive', $params))->assertSessionHasNoErrors();
        $this->post(route('advances.archive', $params))->assertSessionHasNoErrors();
        $this->get(route('advances.index', $this->project))->assertSee('Personas y entidades archivadas (1)');
        $this->patch(route('advances.update', $params), ['name' => 'Z'])->assertSessionHasErrors('name');
        $this->post($store, ['name' => 'Casa <em>nueva</em>'])->assertSessionHasErrors('name');
        $this->actingAs($this->owner)->post(route('advances.restore', $params))->assertSessionHasNoErrors();
        self::assertNull($party->fresh()->archived_at);
        $history = $this->project->auditLogs()->where('subject_type', 'advance_party')->orderBy('id')->get();
        self::assertSame(['updated', 'archived', 'reactivated'], $history->pluck('action')->all());
        self::assertSame('Pablo', $history[0]->before_values['name']);
        self::assertSame('Casa <em>nueva</em>', $history[0]->after_values['name']);
        $this->get(route('audit-logs.index', ['project' => $this->project, 'type' => 'advance_party']))->assertOk()->assertSee('Persona o entidad de adelantos');
    }

    public function test_reader_member_outsider_and_archived_projects_have_server_side_restrictions(): void
    {
        $reader = $this->participant('reader');
        $member = $this->participant('member');
        $party = $this->party('Familia');
        $params = [$this->project, $party];
        $index = route('advances.index', $this->project);
        $show = route('advances.show', $params);
        $this->actingAs(User::factory()->create())->get($index)->assertForbidden();
        $this->get($show)->assertForbidden();
        $this->actingAs($reader)->get($index)->assertOk()->assertSee('Familia')->assertDontSee('Añadir persona o entidad');
        $this->get($show)->assertOk()->assertDontSee('Cambiar nombre')->assertDontSee('data-confirm-label="Archivar"', false);
        $this->post(route('advances.store', $this->project), ['name' => 'X'])->assertForbidden();
        foreach ([$reader, $member] as $user) {
            $this->actingAs($user)->patch(route('advances.update', $params), ['name' => 'X'])->assertForbidden();
            $this->post(route('advances.archive', $params))->assertForbidden();
            $this->post(route('advances.restore', $params))->assertForbidden();
        }
        $this->project->update(['archived_at' => now()]);
        $this->actingAs($this->owner)->get($index)->assertOk()->assertSee('solo lectura')->assertDontSee('Añadir persona o entidad');
        $this->get($show)->assertOk()->assertDontSee('Cambiar nombre');
        $this->post(route('advances.store', $this->project), ['name' => 'X'])->assertForbidden();
        $this->patch(route('advances.update', $params), ['name' => 'X'])->assertForbidden();
        $this->post(route('advances.archive', $params))->assertForbidden();
        $this->post(route('advances.restore', $params))->assertForbidden();
        self::assertSame('Familia', $this->project->advanceParties()->sole()->name);
    }

    public function test_a_party_from_another_project_cannot_be_read_or_modified_by_substituting_its_id(): void
    {
        $other = $this->project(User::factory()->create());
        $party = $this->party('Otra familia', $other);
        $params = [$this->project, $party];
        $this->actingAs($this->owner)->get(route('advances.index', $this->project))->assertDontSee('Otra familia');
        $this->get(route('advances.show', $params))->assertNotFound();
        $this->patch(route('advances.update', $params), ['name' => 'X'])->assertNotFound();
        $this->post(route('advances.archive', $params))->assertNotFound();
        $this->post(route('advances.restore', $params))->assertNotFound();
        $this->post(route('advances.store', $this->project), ['name' => 'Otra familia'])->assertSessionHasNoErrors();
        self::assertSame('Otra familia', $party->fresh()->name);
    }

    public function test_detail_pagination_keeps_the_total_and_includes_restored_older_payments(): void
    {
        $party = $this->party('Casa');
        $ledger = app(AdvanceLedger::class);
        $original = $this->payment(2500, 'Primer pago');
        $ledger->register($this->project, $this->owner, $party->id, $original->id, 2500);
        $this->actingAs($this->owner)->delete(route('movements.destroy', [$this->project, $original]))->assertSessionHasNoErrors();
        $this->post(route('advances.archive', [$this->project, $party]))->assertSessionHasNoErrors();
        $this->post(route('movements.restore', [$this->project, $original]))->assertSessionHasNoErrors();
        $this->get(route('advances.index', $this->project))->assertOk()->assertSee('25,00 €')
            ->assertSeeInOrder(['class="advance-archive"', ' open', 'Personas y entidades archivadas'], false);
        $this->post(route('advances.restore', [$this->project, $party]))->assertSessionHasNoErrors();
        foreach (range(1, 20) as $number) {
            $movement = $this->payment(100, 'Pago número '.$number);
            $ledger->register($this->project, $this->owner, $party->id, $movement->id, 100);
        }
        $url = route('advances.show', [$this->project, $party]);
        $this->get($url)->assertOk()->assertSee('45,00 €')->assertSee('Página 1 de 2')
            ->assertSee('Pago número 20')->assertDontSee('Primer pago');
        $this->get($url.'?page=2')->assertOk()->assertSee('45,00 €')->assertSee('Página 2 de 2')
            ->assertSee('Primer pago')->assertDontSee('Pago número 20');
    }

    public function test_summary_and_detail_distinguish_own_expense_cash_compensation_and_unpaid_contributions_across_years(): void
    {
        $juan = $this->party('Juan');
        $home = $this->party('Cuenta común');
        $ledger = app(AdvanceLedger::class);
        $register = fn ($party, $movement, $cents) => $ledger->register($this->project, $this->owner, $party->id, $movement->id, $cents);
        $post = fn ($party, $kind, $amount, ...$args) => $ledger->post($this->project, $this->owner, $party->id,
            new AdvancePosting($kind, $amount, CarbonImmutable::parse('2026-01-12'), 'Liquidación', (string) Str::uuid(), ...$args));
        $register($juan, $this->payment(6000, 'Antivirus'), 5500);
        $register($home, $this->payment(8000, 'Supermercado'), 8000);
        $discarded = $this->payment(99900, 'Descartado');
        $register($juan, $discarded, 99900);
        $discarded->update(['trashed_at' => now()]);
        $income = $this->payment(3000, 'Ingreso', 'income', '2026-01-12');
        $post($juan, AdvanceOperationKind::Reimbursement, 3000, movementId: $income->id);
        $post($juan, AdvanceOperationKind::AssumedExpense, 500, budgetMonth: CarbonImmutable::parse('2026-01-01'),
            categoryId: $this->project->categories()->where('type', 'expense')->firstOrFail()->id);
        $voided = $post($juan, AdvanceOperationKind::Contribution, 200);
        $voided->update(['voided_at' => now(), 'voided_by_user_id' => $this->owner->id]);
        $contribution = $post($home, AdvanceOperationKind::Contribution, 10000);
        $payment = $this->payment(500, 'Diferencia', 'expense', '2026-01-12');
        $post($home, AdvanceOperationKind::DifferencePayment, 500, movementId: $payment->id, contributionId: $contribution->id);

        $this->actingAs($this->owner)->get(route('advances.index', $this->project))->assertOk()
            ->assertViewHas('summary', ['count' => 2, 'advanced' => 13500, 'collected' => 3000,
                'offset' => 8000, 'assumed' => 500, 'pending' => 2000, 'due' => 1500])
            ->assertSee('Por pagar en aportaciones · 15,00 €')->assertSeeInOrder(['Juan', 'Cuenta común']);
        $this->get(route('advances.show', [$this->project, $juan]))->assertOk()->assertSee('Antivirus')
            ->assertSee('01/12/2025')->assertSee('60,00 €')->assertSee('55,00 €')->assertSee('20,00 €')
            ->assertSee('Reembolso')->assertSee('Asumido como gasto')->assertDontSee('Aportación compensada')
            ->assertDontSee('Descartado')->assertDontSee('Supermercado')->assertDontSee('data-confirm-label="Archivar"', false);
        foreach ([$juan, $home] as $party) {
            $this->post(route('advances.archive', [$this->project, $party]))->assertSessionHasErrors('party');
            self::assertNull($party->fresh()->archived_at);
        }
        $post($home, AdvanceOperationKind::DifferencePayment, 1500,
            movementId: $this->payment(1500, 'Pago final', 'expense', '2026-01-12')->id, contributionId: $contribution->id);
        $this->post(route('advances.archive', [$this->project, $home]))->assertSessionHasNoErrors();
        $this->get(route('advances.index', $this->project))->assertOk()->assertSee('135,00 €')->assertDontSee('Por pagar en aportaciones');
        $this->get(route('advances.show', [$this->project, $home]))->assertOk()->assertSee('Supermercado')->assertSee('Reactivar');
    }
}
