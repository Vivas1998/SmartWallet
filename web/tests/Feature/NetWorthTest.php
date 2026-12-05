<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Movements\RebuildMovementEntries;
use App\Actions\Reports\BuildNetWorth;
use App\Models\FinancialAccount;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NetWorthTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-04 00:15', 'Europe/Madrid'));
        $this->owner = User::factory()->create();
        $this->project = Project::factory()->for($this->owner, 'creator')->create(['timezone' => 'Europe/Madrid']);
        $this->project->memberships()->create(['user_id' => $this->owner->id, 'role' => 'owner', 'added_by_user_id' => $this->owner->id, 'joined_at' => now()]);
    }

    private function account(string $type, int $balance, string $name): FinancialAccount
    {
        return $this->project->financialAccounts()->create([
            'name' => $name, 'type' => $type, 'initial_balance_cents' => $balance,
            'initial_balance_date' => '2026-01-01', 'created_by_user_id' => $this->owner->id,
        ]);
    }

    private function postEntry(string $type, int $amount, FinancialAccount $from, ?FinancialAccount $to = null, string $date = '2026-12-04'): Movement
    {
        $movement = $this->project->movements()->create([
            'type' => $type, 'amount_cents' => $amount, 'concept' => 'Operación de prueba', 'occurred_on' => $date,
            'financial_account_id' => $from->id, 'destination_account_id' => $to?->id,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        app(RebuildMovementEntries::class)->handle($movement);

        return $movement;
    }

    public function test_transfers_investments_and_card_payments_preserve_net_worth(): void
    {
        $bank = $this->account('checking', 500000, 'Banco');
        $cash = $this->account('cash', 12345, 'Cartera');
        $savings = $this->account('savings', 1000000, 'Reserva');
        $investment = $this->account('external_investment', 1500000, 'Fondos');
        $card = $this->account('credit_card', 30000, 'Tarjeta');
        $card->update(['credit_limit_cents' => 900000]);
        $calculator = app(BuildNetWorth::class);
        $this->assertSame(2982345, $calculator->handle($this->project)['net_cents']);
        $this->postEntry('transfer', 10000, $bank, $savings);
        $this->postEntry('investment_contribution', 10000, $bank, $investment);
        $this->postEntry('investment_contribution', 2500, $investment, $cash);
        $this->postEntry('transfer', 20000, $bank, $card);
        $worth = $calculator->handle($this->project);
        $this->assertSame(1507500, $worth['totals']['investments']);
        $this->assertSame(10000, $worth['totals']['cards']);
        $this->assertSame(2982345, $worth['net_cents']);
        $this->postEntry('expense', 2345, $card);

        $this->actingAs($this->owner)->get(route('net-worth.show', $this->project))
            ->assertOk()->assertSee('29.800,00 €')->assertSee('15.075,00 €')->assertSee('123,45 €');
        $this->get(route('projects.show', $this->project))->assertOk()
            ->assertSee('29.800,00 €')->assertSee(route('net-worth.show', $this->project));
    }

    public function test_negative_balances_overpaid_cards_and_zero_are_handled_with_the_correct_sign(): void
    {
        $url = route('net-worth.show', $this->project);
        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('0,00 €')->assertSee('No hay saldos a favor');
        $this->account('checking', -12000, 'Descubierto');
        $this->account('credit_card', -3000, 'Saldo a favor');
        $this->account('external_investment', -500, 'Retiradas');
        $this->get($url)->assertOk()->assertSee('-95,00 €')->assertViewHas('worth', fn ($w) => $w['positive_cents'] === 3000 && $w['negative_cents'] === 12500 && $w['net_cents'] === -9500);
    }

    public function test_archived_accounts_are_optional_and_the_calculation_does_not_reactivate_them(): void
    {
        $this->account('cash', 50000, 'Caja');
        $card = $this->account('credit_card', 16000, 'Tarjeta anterior');
        $card->update(['archived_at' => now()]);
        $this->actingAs($this->owner)->get(route('net-worth.show', $this->project))->assertOk()
            ->assertSee('500,00 €')->assertSee('Incluir archivadas')->assertDontSee('Tarjeta anterior');
        $this->get(route('net-worth.show', [$this->project, 'archived' => 1]))->assertOk()
            ->assertSee('340,00 €')->assertSee('Tarjeta anterior')->assertSee('Excluir archivadas');
        $this->assertNotNull($card->fresh()->archived_at);
        $this->get(route('projects.show', $this->project))->assertOk()->assertSee('500,00 €')->assertDontSee('Tarjeta anterior');
    }

    public function test_only_effective_balances_through_today_in_madrid_are_included(): void
    {
        $bank = $this->account('checking', 50000, 'Banco');
        $this->account('cash', 80000, 'Cuenta futura')->update(['initial_balance_date' => '2026-12-05']);
        $this->postEntry('income', 10000, $bank);
        $this->postEntry('expense', 15000, $bank, null, '2026-12-05');
        $expense = $this->postEntry('expense', 2000, $bank);
        $this->actingAs($this->owner)->delete(route('movements.destroy', [$this->project, $expense]))->assertSessionHasNoErrors();
        $this->get(route('net-worth.show', $this->project))->assertOk()->assertSee('600,00 €')->assertDontSee('Cuenta futura');
        $this->post(route('movements.restore', [$this->project, $expense]))->assertSessionHasNoErrors();
        $this->get(route('net-worth.show', $this->project))->assertSee('580,00 €');
    }

    public function test_access_follows_current_membership_and_never_combines_projects(): void
    {
        $url = route('net-worth.show', $this->project);
        $this->get($url)->assertRedirect(route('login'));
        $this->account('cash', 10000, 'Caja familiar');
        $other = Project::factory()->for($this->owner, 'creator')->create();
        $other->financialAccounts()->create(['type' => 'cash', 'name' => 'Caja privada', 'initial_balance_cents' => 55555, 'initial_balance_date' => '2026-01-01', 'created_by_user_id' => $this->owner->id]);
        $member = User::factory()->create();
        $this->actingAs($member)->get($url)->assertForbidden();
        $membership = $this->project->memberships()->create(['user_id' => $member->id, 'role' => 'member', 'added_by_user_id' => $this->owner->id, 'joined_at' => now()]);
        $this->project->update(['archived_at' => now()]);
        $this->get($url)->assertOk()->assertSee('100,00 €')->assertDontSee('Caja privada');
        $membership->update(['removed_at' => now()]);
        $this->get($url)->assertForbidden();
    }
}
