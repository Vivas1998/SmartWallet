<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Advances\AdvanceBalances;
use App\Actions\Advances\CollectAdvance;
use App\Models\Advance;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesAdvanceScenario;
use Tests\TestCase;

class AdvanceAcceptanceTest extends TestCase
{
    use CreatesAdvanceScenario;
    use RefreshDatabase;

    private function payForSomeone(string $concept, string $amount): Advance
    {
        $this->post(route('movements.store', $this->project), [
            'type' => 'expense', 'amount' => $amount, 'occurred_on' => '2025-12-02', 'concept' => $concept,
            'category_id' => $this->category->id, 'financial_account_id' => $this->bank->id,
            'has_advance' => 1, 'advance_party_id' => $this->party->id, 'advance_amount' => $amount,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return $this->party->advances()->sole();
    }

    public function test_two_repayments_across_new_year_restore_cash_without_changing_income_or_budget(): void
    {
        $advance = $this->payForSomeone('Antivirus', '55');
        self::assertSame(194500, $this->bank->currentBalanceCents());
        $this->patch(route('net-worth.advances', $this->project), ['include_advances' => 1])->assertSessionHasNoErrors();

        foreach ([['2025-12-22', '30', 197500], ['2026-01-10', '25', 200000]] as [$date, $amount, $balance]) {
            $form = $this->get(route('advances.collect', [$this->project, $advance]))->assertOk();
            $this->post(route('advances.collect.store', [$this->project, $advance]), [
                'request_id' => $form->viewData('requestId'), 'advance_key' => CollectAdvance::targetKey($form->viewData('advance')),
                'method' => 'receive', 'amount' => $amount, 'occurred_on' => $date,
                'concept' => 'Pago recibido', 'financial_account_id' => $this->bank->id,
            ])->assertRedirect()->assertSessionHasNoErrors();
            self::assertSame($balance, $this->bank->currentBalanceCents());
            $this->get(route('net-worth.show', $this->project))->assertOk()
                ->assertViewHas('worth', fn ($worth) => $worth['net_cents'] === 200000 && $worth['pending_cents'] === 200000 - $balance);
        }

        $december = $this->reports->month($this->project, CarbonImmutable::parse('2025-12-01'));
        $january = $this->reports->month($this->project, CarbonImmutable::parse('2026-01-01'));
        foreach ([$december, $january] as $month) {
            self::assertSame(100000, $month['remaining_cents']);
            self::assertSame(0, $month['income_cents']);
        }
        self::assertSame(2500, $december['advances']['closing']);
        self::assertSame(2500, $january['advances']['opening']);
        self::assertSame(0, $january['advances']['closing']);
    }

    public static function contributions(): array
    {
        return [
            'sobran 20 €' => ['120', 188000, 2000, 0],
            'faltan 20 €' => ['80', 192000, 0, 2000],
            'importe exacto' => ['100', 190000, 0, 0],
        ];
    }

    #[DataProvider('contributions')]
    public function test_only_the_uncovered_part_of_a_contribution_leaves_the_account_when_paid(
        string $amount, int $balance, int $pending, int $due
    ): void {
        $advance = $this->payForSomeone('Supermercado', $amount);
        $params = [$this->project, $advance, 'aportacion'];
        $form = $this->get(route('advances.settle', $params))->assertOk();
        $this->post(route('advances.settle.store', $params), [
            'snapshot' => $form->viewData('snapshot'), 'request_id' => $form->viewData('requestId'),
            'amount' => '100', 'occurred_on' => '2026-01-10', 'concept' => 'Cuota de enero', 'distribution' => 'auto',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $contribution = $this->project->advanceOperations()->sole();
        $balances = app(AdvanceBalances::class);
        self::assertSame($balance, $this->bank->currentBalanceCents());
        self::assertSame($due, $balances->amountDue($contribution));
        if ($due > 0) {
            $payment = $this->get(route('advances.payment', [$this->project, $contribution]))->assertOk();
            $this->post(route('advances.payment.store', [$this->project, $contribution]), [
                'request_id' => $payment->viewData('requestId'), 'due_cents' => $payment->viewData('due'),
                'amount' => '20', 'occurred_on' => '2026-02-01', 'concept' => 'Diferencia de enero',
                'financial_account_id' => $this->bank->id, 'paid' => 1,
            ])->assertRedirect()->assertSessionHasNoErrors();
            self::assertSame(0, $balances->amountDue($contribution->refresh()));
        }

        self::assertSame($balance - $due, $this->bank->currentBalanceCents());
        $year = $this->reports->year($this->project, 2026);
        self::assertSame((int) $amount * 100, $year['advances']['opening']);
        self::assertSame($pending, $year['advances']['closing']);
        self::assertSame(0, $year['expense_cents']);
        self::assertSame(0, $year['income_cents']);
        self::assertSame(100000, $year['months'][0]['remaining_cents']);
        self::assertSame(100000, $year['months'][1]['remaining_cents']);
    }
}
