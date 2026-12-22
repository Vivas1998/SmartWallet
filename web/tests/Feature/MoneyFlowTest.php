<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\BudgetFundLedger;
use App\Actions\Movements\ProjectTransfers;
use App\Actions\Movements\RebuildMovementEntries;
use App\Actions\Projects\CreateProject;
use App\Enums\AdvanceOperationKind;
use App\Enums\FundEntryKind;
use App\Models\FinancialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesBudgetPayments;
use Tests\TestCase;

class MoneyFlowTest extends TestCase
{
    use CreatesBudgetPayments;
    use RefreshDatabase;

    private function flow(array $params = []): TestResponse
    {
        return $this->get(route('reports.money-flow', [$this->project, ...$params]));
    }

    private function transfer(FinancialAccount $from, FinancialAccount $to, int $amount, string $type = 'transfer'): void
    {
        $movement = $this->project->movements()->create([
            'type' => $type, 'amount_cents' => $amount, 'occurred_on' => '2026-02-05', 'concept' => 'Traspaso de prueba',
            'financial_account_id' => $from->id, 'destination_account_id' => $to->id,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        app(RebuildMovementEntries::class)->handle($movement);
    }

    public function test_personal_cash_flow_and_budget_match_the_agreed_example(): void
    {
        $home = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Otro proyecto', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Cuenta privada del hogar', 'account_type' => 'checking',
            'initial_balance' => '0', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $external = $this->account('Cartera', 'external_investment');
        $this->movement(200000, '2026-02-01', 'income');
        $this->movement(45000, '2026-02-02');
        $this->advance(5500, '2026-02-03');
        $this->transfer($this->bank, $external, 10000, 'investment_contribution');
        app(ProjectTransfers::class)->post($this->bank, $home->financialAccounts()->sole(), $this->owner,
            '2026-02-02', ['amount_cents' => 80000, 'concept' => 'Aportación a casa']);

        $page = $this->flow(['group' => 'sent'])->assertOk()->assertViewHas('balanced', true)
            ->assertSee('Aportación a casa')->assertDontSee('Cuenta privada del hogar')
            ->assertSee('1.405,00 €')->assertSee('955,00 €')->assertSee('+595,00 €');
        foreach (['opening' => 200000, 'incoming' => 200000, 'outgoing' => 140500, 'closing' => 259500, 'outsideBudget' => 95500] as $key => $value) {
            self::assertSame($value, $page->viewData($key));
        }
        self::assertSame(45000, $page->viewData('report')['consumed_cents']);
        self::assertSame(55000, $page->viewData('report')['remaining_cents']);
        self::assertSame(-10000, $page->viewData('rows')['investments']['cash']);
        self::assertSame(0, $page->viewData('rows')['advances']['consumed']);
        $this->flow(['accounts' => [$this->bank->id, $external->id], 'group' => 'investments'])
            ->assertOk()->assertViewHas('change', 69500)->assertViewHas('balanced', true)->assertSee('Traspaso de prueba');
        $this->flow(['accounts' => [$home->financialAccounts()->sole()->id]])->assertSessionHasErrors('accounts');
    }

    public function test_transfers_and_card_payments_cancel_only_when_both_accounts_are_selected(): void
    {
        $cash = $this->account();
        $card = $this->account('Visa', 'credit_card');
        $this->transfer($this->bank, $cash, 8000);
        $this->movement(6500, '2026-02-03', 'expense', $card);
        $this->transfer($this->bank, $card, 5000);
        $all = $this->flow(['group' => 'transfers'])->assertOk()->assertViewHas('balanced', true);
        self::assertSame(200000, $all->viewData('opening'));
        self::assertSame(193500, $all->viewData('closing'));
        self::assertSame(6500, $all->viewData('outgoing'));
        self::assertSame(0, $all->viewData('incoming'));
        self::assertSame(0, $all->viewData('rows')['transfers']['cash']);
        self::assertCount(2, $all->viewData('entries'));
        $bank = $this->flow(['accounts' => [$this->bank->id], 'group' => 'other'])->assertOk()->assertSee('Visa');
        self::assertSame(-13000, $bank->viewData('change'));
        self::assertSame(6500, $bank->viewData('rows')['other']['consumed']);
        self::assertSame(0, $bank->viewData('rows')['other']['cash']);
        $this->flow(['accounts' => [$card->id]])->assertOk()->assertViewHas('incoming', 5000)->assertViewHas('closing', -11500);
    }

    public function test_account_openings_archives_cutoff_and_trash_are_consistent(): void
    {
        $cash = $this->account('Antigua', 'cash', '2026-02-10');
        $cash->update(['archived_at' => now()]);
        $this->movement(6000, '2026-01-31');
        $this->movement(3000, '2026-02-01', 'income');
        $this->movement(500, '2026-02-10', 'expense', $cash);
        $this->movement(33000, '2026-02-02')->update(['trashed_at' => now()]);
        $this->movement(3500, '2026-02-21');
        $this->account('Futura', 'cash', '2026-02-22');
        $this->flow(['day' => '9'])->assertOk()->assertViewHas('opening', 194000)
            ->assertViewHas('added', 0)->assertViewHas('closing', 197000)->assertViewHas('balanced', true);
        $this->flow(['day' => '31'])->assertOk()->assertSee('20/02/2026')->assertSee('Antigua')->assertSeeText('Archivadas (1 de 1)')
            ->assertViewHas('added', 10000)->assertViewHas('closing', 206500)->assertViewHas('balanced', true);
        $this->flow(['month' => '2024-02'])->assertOk()->assertSee('29/02/2024')->assertViewHas('closing', 0)
            ->assertSee('No hay operaciones');
    }

    public function test_partial_advance_linked_receipt_and_non_bank_charge_are_not_duplicated(): void
    {
        $this->advance(8000, '2026-02-01', 12000);
        $income = $this->movement(5000, '2026-02-03', 'income');
        $this->record(AdvanceOperationKind::LinkedIncome, 2000, '2026-02-03', movementId: $income->id);
        $this->record(AdvanceOperationKind::LinkedIncome, 1000, '2026-02-03', movementId: $income->id);
        $this->record(AdvanceOperationKind::AssumedExpense, 5000, '2026-02-05', budgetMonth: CarbonImmutable::parse('2026-02-01'), categoryId: $this->category->id);
        $page = $this->flow(['group' => 'adjustments'])->assertOk()->assertSee('Asumido como gasto')
            ->assertViewHas('balanced', true)->assertViewHas('change', -7000);
        self::assertSame(9000, $page->viewData('report')['consumed_cents']);
        self::assertSame(4000, $page->viewData('rows')['advances']['consumed']);
        self::assertSame(1, $page->viewData('rows')['recovered']['count']);
        $this->flow(['group' => 'recovered'])->assertOk()->assertSee('Importe recuperado · 30,00 €');
        $this->flow(['group' => 'advances'])->assertOk()->assertSee('Adelantado a terceros · 80,00 €');
    }

    public function test_funds_show_reservations_coverage_and_partial_replenishment_separately(): void
    {
        $cycle = $this->cycle(48000);
        $event = $this->event($cycle);
        $payment = $this->pay($event, $cycle, ['amount' => '520', 'occurred_on' => '2026-01-15']);
        app(BudgetFundLedger::class)->post($this->project, $this->owner, $cycle->id, FundEntryKind::Manual,
            CarbonImmutable::parse('2026-02-01'), 4000, (string) Str::uuid());
        $this->post(route('movements.refund.store', [$this->project, $payment]), [
            'amount' => '50', 'occurred_on' => '2026-02-15', 'concept' => 'Devolución parcial',
        ])->assertSessionHasNoErrors();
        $jan = $this->flow(['month' => '2026-01', 'group' => 'covered_cents'])->assertOk()->assertSee('Vacaciones')
            ->assertViewHas('balanced', true)->assertViewHas('change', -52000);
        self::assertSame(4000, $jan->viewData('report')['consumed_cents']);
        self::assertSame(48000, $jan->viewData('outsideBudget'));
        $this->flow(['month' => '2026-01', 'group' => 'expenses'])->assertOk()
            ->assertSee('Descuento en la fila de pagos cubiertos · 480,00 €');
        $other = $this->account('Otra cuenta');
        $this->flow(['month' => '2026-01', 'accounts' => [$other->id]])->assertOk()
            ->assertViewHas('outsideBudget', 0)->assertViewHas('balanced', true);
        $feb = $this->flow(['group' => 'reserved_cents'])->assertOk()->assertSee('Vacaciones')->assertViewHas('balanced', true);
        self::assertSame(5000, $feb->viewData('change'));
        self::assertSame(0, $feb->viewData('report')['consumed_cents']);
        self::assertSame(1000, $feb->viewData('rows')['replenished_cents']['consumed']);
        $this->flow(['day' => 14])->assertOk()->assertViewHas('change', 0)
            ->assertViewHas('report', fn ($report) => $report['consumed_cents'] === 4000);
    }

    public function test_drilldown_is_paginated_and_preserves_filters_and_reader_permissions(): void
    {
        foreach (range(1, 21) as $index) {
            $this->movement(1000, '2026-02-01')->update(['concept' => 'Factura número '.$index]);
        }
        $this->actingAs($this->member('reader'));
        $this->project->update(['archived_at' => now()]);
        $query = ['group' => 'expenses', 'accounts' => [$this->bank->id], 'day' => 12];
        $first = $this->flow($query)->assertOk()->assertSee('Factura número 21')->assertDontSee('Factura número 1<', false);
        $this->get($first->viewData('entries')->nextPageUrl())->assertOk()->assertSee('Factura número 1')
            ->assertViewHas('group', 'expenses')->assertViewHas('change', -21000)->assertViewHas('balanced', true);
        $this->flow(['selection' => 'custom'])->assertSessionHasErrors('accounts');
        $this->flow(['accounts' => [$this->bank->id, $this->bank->id]])->assertSessionHasErrors('accounts.0');
        $this->flow(['month' => '2026-03'])->assertSessionHasErrors('month');
        $this->flow(['group' => 'unknown'])->assertSessionHasErrors('group');
        $this->flow(['day' => 0])->assertSessionHasErrors('day');
        $this->actingAs(User::factory()->create());
        $this->flow($query)->assertForbidden();
    }
}
