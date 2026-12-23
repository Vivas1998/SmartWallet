<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Advances\AdvanceBalances;
use App\Actions\Advances\CancelAdvanceOperation;
use App\Actions\Movements\ProjectTransfers;
use App\Actions\Movements\RebuildMovementEntries;
use App\Actions\Planning\PersonalPlanning;
use App\Actions\Projects\CreateProject;
use App\Actions\Reports\BuildNetWorth;
use App\Actions\Reports\BuildNetWorthHistory;
use App\Actions\Reports\NetWorthPeriod;
use App\Enums\AdvanceOperationKind as Kind;
use App\Models\FinancialAccount;
use App\Models\Loan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class NetWorthHistoryTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function history(
        string $from,
        string $through = '2026-02-20',
        string $frequency = 'monthly',
        bool $archived = false,
        ?User $viewer = null,
    ): array {
        $period = new NetWorthPeriod(CarbonImmutable::parse($from, 'Europe/Madrid'), CarbonImmutable::parse($through, 'Europe/Madrid'), $frequency);

        return app(BuildNetWorthHistory::class)->handle($this->project, $viewer ?? $this->owner, $period, $archived, $through);
    }

    private function matchesToday(bool $archived = false, ?User $viewer = null): void
    {
        $now = app(BuildNetWorth::class)->handle($this->project, $archived, $viewer ?? $this->owner);
        $detail = $this->history('2025-01-01', archived: $archived, viewer: $viewer)['detail'];
        self::assertSame('complete', $detail['status']);
        foreach (['net_cents', 'positive_cents', 'negative_cents', 'pending_cents', 'without_advances_cents', 'groups', 'totals', 'archivedCount', 'futureCount'] as $field) {
            self::assertSame($now[$field], $detail[$field], $field);
        }
    }

    private function transfer(FinancialAccount $to, int $amount, string $date, string $type = 'transfer'): void
    {
        $movement = $this->project->movements()->create([
            'type' => $type, 'amount_cents' => $amount, 'occurred_on' => $date, 'concept' => 'Traspaso',
            'financial_account_id' => $this->bank->id, 'destination_account_id' => $to->id,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        app(RebuildMovementEntries::class)->handle($movement);
    }

    private function loan(array $options = []): Loan
    {
        $this->post(route('loans.store', $this->project), $options + [
            'name' => 'Vehículo', 'kind' => 'car', 'icon' => 'car', 'color' => '#147d68',
            'origin' => 'new', 'started_on' => '2026-01-05', 'original' => '1000',
            'rate' => '3', 'months' => 12, 'next_on' => '2026-01-31', 'rate_type' => 'fixed',
            'budget_mode' => 'none', 'fee_type' => 'fixed',
            'financial_account_id' => $this->bank->id, 'category_id' => $this->category->id,
        ])->assertSessionHasNoErrors();

        return $this->project->loans()->sole();
    }

    private function pay(Loan $loan, array $payment): void
    {
        $this->post(route('loans.pay', [$this->project, $loan]), $payment + [
            'revision' => $loan->refresh()->revision, 'account' => $this->bank->id, 'interest' => '0', 'fee' => '0',
        ])->assertSessionHasNoErrors();
    }

    public function test_entries_before_the_interval_transfers_cards_and_overdrafts_are_counted_once(): void
    {
        $saving = $this->account('Reserva', 'savings');
        $investment = $this->account('Cartera', 'external_investment');
        $investment->update(['initial_balance_cents' => 0]);
        $card = $this->account('Tarjeta', 'credit_card');
        $card->update(['initial_balance_cents' => 5000, 'credit_limit_cents' => 1000000]);
        $this->transfer($saving, 10000, '2025-12-30');
        $this->transfer($investment, 15000, '2026-01-02', 'investment_contribution');
        $this->transfer($card, 6000, '2026-01-03');
        $this->movement(2500, '2026-01-04', account: $card);
        $this->movement(180000, '2026-01-05');
        $this->movement(87000, '2026-02-21', 'income');
        $this->account('Apertura futura', 'cash', '2026-02-21');

        $days = $this->history('2026-01-01', '2026-01-05', 'daily')['timeline'];
        self::assertSame([205000, 205000, 205000, 202500, 22500], $days->pluck('net_cents')->all());
        self::assertSame(20000, $days->first()['totals']['savings']);
        self::assertSame(15000, $days['2026-01-02']['totals']['investments']);
        self::assertSame(1000, $days['2026-01-03']['totals']['card_credit']);
        self::assertSame(1500, $days['2026-01-04']['totals']['cards']);
        self::assertSame(11000, $days->last()['totals']['overdrafts']);
        self::assertSame(205000, $this->history('2025-12-28', frequency: 'yearly')['timeline']['2025-12-31']['net_cents']);

        $investment->update(['archived_at' => now()]);
        self::assertSame(7500, $this->history('2026-01-16')['timeline']->first()['net_cents']);
        $included = $this->history('2026-01-16', archived: true);
        self::assertSame(22500, $included['timeline']->first()['net_cents']);
        self::assertTrue($included['detail']['groups']['investments'][0]['archived']);
        self::assertNotNull($investment->fresh()->archived_at);
        $this->matchesToday();
        $this->matchesToday(true);
    }

    public function test_no_data_is_not_zero_and_partial_periods_ignore_later_entries_even_in_the_same_month(): void
    {
        $this->bank->update(['initial_balance_cents' => 0, 'initial_balance_date' => '2025-12-31']);
        $this->movement(6700, '2026-01-01', 'income');
        $purchase = $this->movement(1700, '2026-01-08');
        $this->movement(2400, '2026-01-09');
        $monthly = $this->history('2025-11-24', '2026-01-08');
        self::assertSame('2025-12-31', $monthly['historyStart']);
        self::assertSame('no_data', $monthly['timeline']->first()['status']);
        self::assertSame([null, 0, 5000], $monthly['timeline']->pluck('net_cents')->all());
        self::assertSame(5000, $this->history('2026-01-05', '2026-01-08', 'yearly')['detail']['net_cents']);

        $purchase->update(['amount_cents' => 800, 'occurred_on' => '2026-01-07']);
        app(RebuildMovementEntries::class)->handle($purchase);
        self::assertSame(5900, $this->history('2026-01-07', '2026-01-07')['detail']['net_cents']);
        $this->delete(route('movements.destroy', [$this->project, $purchase]))->assertSessionHasNoErrors();
        self::assertSame(6700, $this->history('2026-01-07', '2026-01-07')['detail']['net_cents']);
        $this->post(route('movements.restore', [$this->project, $purchase]))->assertSessionHasNoErrors();
        self::assertSame(5900, $this->history('2026-01-01', '2026-01-07')['detail']['net_cents']);
        $this->matchesToday();
    }

    public function test_a_paid_off_loan_reappears_at_earlier_cutoffs_and_only_costs_reduce_net_worth(): void
    {
        $loan = $this->loan(['fund' => 1]);
        $this->pay($loan, ['kind' => 'instalment', 'amount' => '211', 'interest' => '10', 'fee' => '1', 'date' => '2026-01-30']);
        $this->pay($loan, ['kind' => 'extra', 'strategy' => 'term', 'amount' => '800', 'fee' => '2', 'date' => '2026-02-01']);
        self::assertSame(0, $loan->refresh()->remaining_cents);
        $days = $this->history('2026-01-04', frequency: 'daily')['timeline'];
        self::assertArrayNotHasKey('loans', $days['2026-01-04']['totals']);
        self::assertSame(100000, $days['2026-01-05']['totals']['loans']);
        self::assertSame(200000, $days['2026-01-05']['net_cents']);
        self::assertSame(80000, $days['2026-01-30']['totals']['loans']);
        self::assertSame(198900, $days['2026-01-30']['net_cents']);
        self::assertArrayNotHasKey('loans', $days['2026-02-01']['totals']);
        self::assertSame(198700, $days['2026-02-01']['net_cents']);
        self::assertSame(100000, $this->history('2026-01-20', '2026-01-29')['detail']['negative_cents']);
        $this->matchesToday();

        $this->post(route('loans.undo', [$this->project, $loan]), ['revision' => $loan->revision, 'confirm' => 1])->assertSessionHasNoErrors();
        $after = $this->history('2026-02-02')['detail'];
        self::assertSame(80000, $after['groups']['loans'][0]['amount']);
        self::assertSame(198900, $after['net_cents']);
        $this->matchesToday();
    }

    public function test_imported_debt_is_unknown_before_registration_until_all_historical_principal_is_linked(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-02-20 00:15', 'Europe/Madrid'));
        $loan = $this->loan(['origin' => 'existing', 'opening' => '800', 'started_on' => '2025-06-01', 'next_on' => '2026-03-01']);
        $first = $this->movement(11000, '2025-08-03');
        $second = $this->movement(10000, '2025-12-30');
        $this->pay($loan, ['kind' => 'history', 'interest' => '10', 'movement_id' => $first->id]);
        $days = $this->history('2026-02-19', frequency: 'daily')['timeline'];
        self::assertSame('incomplete', $days->first()['status']);
        self::assertNull($days->first()['net_cents']);
        self::assertSame('missing_history', $days->first()['incompleteLoans'][0]['reason']);
        self::assertSame('2026-02-20', $days->first()['incompleteLoans'][0]['known_from']);
        self::assertSame(99000, $days->last()['net_cents']);

        $this->pay($loan, ['kind' => 'history', 'movement_id' => $second->id]);
        $monthly = $this->history('2025-05-01')['timeline'];
        self::assertSame(200000, $monthly['2025-05-31']['net_cents']);
        self::assertSame(100000, $monthly['2025-06-30']['totals']['loans']);
        self::assertSame(90000, $monthly['2025-08-31']['totals']['loans']);
        self::assertSame(80000, $monthly['2025-12-31']['totals']['loans']);
        self::assertSame(80000, $monthly->last()['negative_cents']);
        self::assertSame(99000, $monthly->last()['net_cents']);
        self::assertSame(80000, $loan->refresh()->remaining_cents);
        $this->matchesToday();
    }

    public function test_the_actual_debt_is_available_even_if_the_payment_record_does_not_balance(): void
    {
        $loan = $this->loan();
        $loan->update(['remaining_cents' => 91500]);
        $data = $this->history('2026-01-01')['timeline'];
        self::assertSame('balance_mismatch', $data->first()['incompleteLoans'][0]['reason']);
        self::assertNull($data->first()['net_cents']);
        self::assertSame(91500, $data->last()['negative_cents']);
        $this->matchesToday();
    }

    public function test_recoveries_offsets_and_voids_follow_their_effective_date_and_each_viewers_choice(): void
    {
        $reader = $this->member('reader');
        $this->advance(3000, '2025-12-29');
        $this->advance(5000, '2025-12-31');
        $refund = $this->movement(4000, '2026-01-03', 'income');
        $operation = $this->record(Kind::Reimbursement, 4000, '2026-01-03', movementId: $refund->id);
        self::assertCount(2, $operation->allocations);
        $offset = $this->record(Kind::Contribution, 2000, '2026-01-10',
            budgetMonth: CarbonImmutable::parse('2026-02-01'), categoryId: $this->category->id);
        $balances = app(AdvanceBalances::class);
        $balances->setNetWorthPreference($this->project, $reader, true);
        $days = $this->history('2025-12-28', '2026-01-10', 'daily', viewer: $reader)['timeline'];
        self::assertSame(0, $days->first()['pending_cents']);
        self::assertSame(8000, $days['2025-12-31']['pending_cents']);
        self::assertSame(4000, $days['2026-01-03']['pending_cents']);
        self::assertSame(200000, $days['2026-01-03']['net_cents']);
        self::assertSame(196000, $days['2026-01-03']['without_advances_cents']);
        self::assertSame(2000, $days->last()['pending_cents']);
        self::assertSame(198000, $days->last()['net_cents']);
        foreach ($days as $date => $day) {
            self::assertSame($balances->outstanding($this->project, CarbonImmutable::parse($date, 'Europe/Madrid')), $day['pending_cents']);
        }

        $owner = $this->history('2026-01-05')['detail'];
        self::assertSame(196000, $owner['net_cents']);
        self::assertArrayNotHasKey('advances', $owner['totals']);
        $this->matchesToday(viewer: $reader);
        $this->matchesToday();

        $cancel = app(CancelAdvanceOperation::class);
        $preview = $cancel->preview($this->project, $this->owner, $offset->id);
        $cancel->handle($this->project, $this->owner, $offset->id, $preview['snapshot']);
        $this->party->update(['archived_at' => now()]);
        $annual = $this->history('2025-12-29', frequency: 'yearly', viewer: $reader);
        self::assertSame([8000, 4000], $annual['timeline']->pluck('pending_cents')->all());
        self::assertSame([200000, 200000], $annual['timeline']->pluck('net_cents')->all());
        $this->matchesToday(viewer: $reader);
    }

    public function test_advance_collections_do_not_get_recounted_in_the_first_partial_month(): void
    {
        $this->advance(10000, '2025-12-10');
        $this->record(Kind::Contribution, 1500, '2025-12-12');
        $this->record(Kind::Contribution, 3000, '2026-01-21');
        $this->record(Kind::Contribution, 1000, '2026-01-24');
        $snapshot = $this->history('2026-01-19', '2026-01-21')['detail'];
        self::assertSame(5500, $snapshot['pending_cents']);
        self::assertSame(4500, $this->history('2026-01-24')['detail']['pending_cents']);
    }

    public function test_project_transfers_only_affect_the_local_side_and_access_follows_current_membership(): void
    {
        $other = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Casa', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Cuenta familiar', 'account_type' => 'checking',
            'initial_balance' => '100', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '500',
        ]);
        app(ProjectTransfers::class)->post($this->bank, $other->financialAccounts()->sole(), $this->owner,
            '2026-01-12', ['amount_cents' => 80000, 'concept' => 'Aportación']);
        $reader = $this->member('reader');
        $period = new NetWorthPeriod(CarbonImmutable::parse('2025-12-15', 'Europe/Madrid'), CarbonImmutable::parse('2026-01-15', 'Europe/Madrid'), 'monthly');
        $service = app(BuildNetWorthHistory::class);
        $this->assertThrows(fn () => $service->handle($other, $reader, $period, true), AuthorizationException::class);
        self::assertSame(90000, $service->handle($other, $this->owner, $period)['timeline']->last()['net_cents']);
        $this->project->update(['archived_at' => now()]);
        foreach ([$this->owner, $reader, $this->member('administrator'), $this->member('member')] as $user) {
            $result = $service->handle($this->project, $user, $period, true, '2025-12-31');
            self::assertSame([200000, 120000], $result['timeline']->pluck('net_cents')->all());
            self::assertSame(200000, $result['detail']['groups']['cash'][0]['amount']);
            self::assertCount(1, $result['detail']['groups']['cash']);
        }
        $this->project->memberships()->where('user_id', $reader->id)->update(['removed_at' => now()]);
        $this->assertThrows(fn () => $service->handle($this->project, $reader, $period), AuthorizationException::class);
        $this->assertThrows(fn () => $service->handle($this->project, User::factory()->create(), $period), AuthorizationException::class);
    }

    public function test_reading_a_year_uses_a_constant_number_of_queries_and_ignores_plans_and_scenarios(): void
    {
        $this->loan();
        $this->advance(5000);
        $this->project->plannedMovements()->create([
            'type' => 'expense', 'status' => 'pending', 'concept' => 'Previsto', 'amount_cents' => 40000,
            'due_on' => '2026-01-10', 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        app(PersonalPlanning::class)->saveScenario($this->project, $this->owner, [
            'name' => 'Simulación', 'start_month' => '2026-01', 'duration_months' => 6,
            'changes' => [[
                'name' => 'Nuevo ingreso', 'kind' => 'income', 'direction' => 'increase', 'amount_cents' => 70000,
                'frequency' => 'monthly', 'start_on' => '2026-01-01',
            ]],
        ]);
        $measure = function (string $start): array {
            DB::enableQueryLog();
            try {
                DB::flushQueryLog();
                $result = $this->history($start, frequency: 'daily');
                $queries = DB::getQueryLog();
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            foreach ($queries as $query) {
                self::assertMatchesRegularExpression('/^select /i', $query['query']);
            }

            return [count($queries), $result];
        };
        [$single, $point] = $measure('2026-02-20');
        [$many, $series] = $measure('2025-02-21');
        self::assertSame($single, $many);
        self::assertLessThanOrEqual(8, $many);
        self::assertCount(365, $series['timeline']);
        self::assertSame($point['detail'], $series['detail']);
        self::assertSame(95000, $series['detail']['net_cents']);
        self::assertArrayNotHasKey('groups', $series['timeline']->first());

        $midnight = CarbonImmutable::parse('2026-02-20', 'UTC');
        $this->expectException(InvalidArgumentException::class);
        app(BuildNetWorthHistory::class)->handle($this->project, $this->owner, new NetWorthPeriod($midnight, $midnight, 'daily'));
    }
}
