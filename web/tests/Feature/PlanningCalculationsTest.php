<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Movements\ProjectTransfers;
use App\Actions\Movements\RebuildMovementEntries;
use App\Actions\Planning\PersonalPlanning;
use App\Actions\Planning\SimulationBaseline;
use App\Actions\Projects\CreateProject;
use App\Actions\Reports\NetWorthPeriod;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class PlanningCalculationsTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function date(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, 'Europe/Madrid');
    }

    private function home(): Project
    {
        return app(CreateProject::class)->handle($this->owner, [
            'name' => 'Casa', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '0', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '500',
        ]);
    }

    public function test_history_uses_local_calendar_days_and_includes_an_unfinished_final_period(): void
    {
        $series = function (string $start, string $end, string $frequency) {
            $period = new NetWorthPeriod($this->date($start), $this->date($end), $frequency);

            return array_map(fn ($date) => $date->toDateString(), iterator_to_array($period->cutoffs()));
        };

        self::assertSame(['2024-01-31', '2024-02-29', '2024-03-04'], $series('2024-01-31', '2024-03-04', 'monthly'));
        self::assertSame(['2025-03-29', '2025-03-30', '2025-03-31'], $series('2025-03-29', '2025-03-31', 'daily'));
        self::assertSame(['2024-12-31', '2025-12-31', '2026-02-20'], $series('2024-05-01', '2026-02-20', 'yearly'));
        self::assertSame(['2026-02-20'], $series('2026-02-20', '2026-02-20', 'daily'));
        $this->assertThrows(fn () => $series('2026-02-01', '2026-02-21', 'monthly'), InvalidArgumentException::class);
        $this->assertThrows(fn () => $series('2026-02-20', '2026-02-19', 'daily'), InvalidArgumentException::class);
        $this->assertThrows(fn () => $series('2026-02-01', '2026-02-10', 'weekly'), InvalidArgumentException::class);
    }

    public function test_six_month_reference_excludes_the_current_month_and_distinguishes_cash_from_savings(): void
    {
        $calculator = app(SimulationBaseline::class);
        $home = $this->home();
        $reader = $this->member('reader');
        $this->movement(900000, '2025-07-31', 'income');
        $this->movement(1200000, '2025-08-01', 'income');
        $this->movement(270000, '2026-01-31');
        $this->advance(33000, '2026-01-03');
        $this->movement(99999, '2026-02-01');
        $investment = $this->project->movements()->create([
            'type' => 'investment_contribution', 'amount_cents' => 60000, 'occurred_on' => '2025-09-10',
            'concept' => 'Aportación', 'financial_account_id' => $this->bank->id,
            'destination_account_id' => $this->account('Cartera', 'external_investment')->id,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        app(RebuildMovementEntries::class)->handle($investment);
        app(ProjectTransfers::class)->post($this->bank, $home->financialAccounts()->sole(), $this->owner,
            '2025-11-20', ['amount_cents' => 480000, 'concept' => 'Casa']);
        $initial = $this->bank->currentBalanceCents();
        $result = $calculator->handle($this->project, $reader, $this->date('2026-03-01'));
        self::assertSame(['mode' => 'history', 'from_month' => '2025-08', 'to_month' => '2026-01'], $result['reference']);
        self::assertSame(6, $result['months']);
        self::assertSame([], $result['missing_months']);
        self::assertSame([
            'income_cents' => 200000, 'expense_cents' => 45000, 'investment_cents' => 10000,
            'savings_cents' => 155000, 'cash_change_cents' => 59500,
        ], $result['monthly']);
        self::assertSame($initial, $this->bank->fresh()->currentBalanceCents());
        self::assertSame(480000, $home->financialAccounts()->sole()->currentBalanceCents());
        $this->assertDatabaseCount('financial_scenarios', 0);
        $this->assertDatabaseCount('statistics_preferences', 0);
    }

    public function test_partial_and_unknown_months_are_distinct_from_known_months_without_activity(): void
    {
        $calculator = app(SimulationBaseline::class);
        $this->bank->update(['initial_balance_date' => '2025-11-15']);
        $this->movement(99999, '2025-11-16', 'income');
        $this->movement(20001, '2025-12-02', 'income');
        $this->movement(10000, '2025-12-03');
        $result = $calculator->handle($this->project, $this->owner, $this->date('2026-02-01'));
        self::assertSame(['2025-08', '2025-09', '2025-10', '2025-11'], $result['missing_months']);
        self::assertSame(2, $result['months']);
        self::assertSame(10001, $result['monthly']['income_cents']);
        self::assertSame(5001, $result['monthly']['savings_cents']);
        $empty = $calculator->handle($this->project, $this->owner, $this->date('2025-12-01'));
        self::assertSame(0, $empty['months']);
        self::assertNull($empty['monthly']);
        $custom = $calculator->handle($this->project, $this->owner, $this->date('2026-02-01'), [
            'mode' => 'history', 'from_month' => '2026-01', 'to_month' => '2026-01',
        ]);
        self::assertSame(1, $custom['months']);
        self::assertSame(0, $custom['monthly']['income_cents']);
    }

    public function test_manual_reference_and_possible_loans_do_not_create_bank_records(): void
    {
        $scenario = [
            'name' => 'Coche', 'start_month' => '2026-03', 'duration_months' => 12,
            'reference' => ['mode' => 'manual', 'income_cents' => 200000, 'expense_cents' => 120000, 'investment_cents' => 40000],
            'changes' => [
                ['name' => 'Financiación', 'kind' => 'loan', 'amount_cents' => 600000,
                    'term_months' => 36, 'rate_milli' => 5500, 'start_on' => '2026-03-01'],
                ['name' => 'Compra', 'kind' => 'expense', 'amount_cents' => 600000,
                    'direction' => 'increase', 'frequency' => 'once', 'start_on' => '2026-03-01'],
            ],
        ];
        $service = new PersonalPlanning;
        $stored = $service->saveScenario($this->project, $this->owner, $scenario)->fresh();
        $manual = app(SimulationBaseline::class)->handle($this->project, $this->owner, $stored->start_month, $stored->reference);
        self::assertSame(80000, $manual['monthly']['savings_cents']);
        self::assertSame(40000, $manual['monthly']['cash_change_cents']);
        self::assertEquals($scenario['changes'], $stored->changes);
        $this->assertDatabaseCount('movements', 0);
        $this->assertDatabaseCount('account_entries', 0);
        $this->assertDatabaseCount('loans', 0);

        $loan = $this->project->loans()->create([
            'icon' => 'wallet', 'color' => '#147d68', 'anchor_day' => 1,
            'name' => 'Préstamo', 'kind' => 'personal', 'financial_account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'created_by_user_id' => $this->owner->id, 'started_on' => '2026-01-01', 'original_cents' => 100000,
            'opening_cents' => 100000, 'remaining_cents' => 100000, 'months' => 10, 'instalment_cents' => 10000,
            'rate_type' => 'fixed', 'rate_milli' => 0, 'budget_mode' => 'full',
        ]);
        $scenario['changes'] = [[
            'name' => 'Amortizar', 'kind' => 'repayment', 'loan_id' => $loan->id,
            'amount_cents' => 20000, 'start_on' => '2026-03-15',
        ]];
        $service->saveScenario($this->project, $this->owner, $scenario, $stored->id);
        $other = $this->home();
        $this->assertThrows(fn () => $service->saveScenario($other, $this->owner, $scenario), ValidationException::class);
        self::assertSame(100000, $loan->fresh()->remaining_cents);
        $this->assertDatabaseCount('financial_scenarios', 1);
    }
}
