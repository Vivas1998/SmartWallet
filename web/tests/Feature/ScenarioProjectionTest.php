<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Movements\RebuildMovementEntries;
use App\Actions\Planning\BuildScenarioProjection;
use App\Actions\Planning\PersonalPlanning;
use App\Actions\Projects\CreateProject;
use App\Models\Loan;
use App\Models\User;
use App\Services\Loans\Amortization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

final class ScenarioProjectionTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function scenario(array $changes = [], int $months = 3, string $start = '2026-03'): array
    {
        return [
            'name' => 'Alternativa', 'start_month' => $start, 'duration_months' => $months,
            'reference' => [
                'mode' => 'manual', 'income_cents' => 200000, 'expense_cents' => 120000,
                'investment_cents' => 10000, 'other_cash_flow_cents' => -20000,
            ],
            'changes' => $changes,
        ];
    }

    private function change(string $kind, int $amount, string $date, string $frequency = 'once'): array
    {
        return [
            'kind' => $kind, 'name' => 'Cambio', 'start_on' => $date, 'frequency' => $frequency,
            'direction' => $amount < 0 ? 'decrease' : 'increase', 'amount_cents' => abs($amount),
        ];
    }

    private function preview(array $scenario): array
    {
        return app(BuildScenarioProjection::class)->preview($this->project, $this->owner, $scenario);
    }

    private function loan(array $options = []): Loan
    {
        return $this->project->loans()->create($options + [
            'icon' => 'wallet', 'color' => '#147d68', 'anchor_day' => 15, 'next_on' => '2026-03-15',
            'name' => 'Préstamo', 'kind' => 'personal', 'financial_account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'created_by_user_id' => $this->owner->id, 'started_on' => '2026-01-01', 'original_cents' => 100000,
            'opening_cents' => 100000, 'remaining_cents' => 100000, 'months' => 10, 'instalment_cents' => 10000,
            'rate_type' => 'fixed', 'rate_milli' => 0, 'budget_mode' => 'full',
        ])->refresh();
    }

    private function repay(Loan $loan, int $amount, string $date): array
    {
        return ['name' => 'Amortización', 'kind' => 'repayment', 'loan_id' => $loan->id, 'amount_cents' => $amount, 'start_on' => $date];
    }

    public function test_combines_changes_and_separates_generated_savings_from_allocations_and_cash(): void
    {
        $scenario = $this->scenario([
            $this->change('income', 20000, '2026-03-01', 'monthly'),
            $this->change('expense', 5000, '2026-03-08', 'monthly') + ['end_on' => '2026-04-07'],
            $this->change('expense', -1000, '2026-03-01'),
            $this->change('investment', 10000, '2026-03-25'),
            $this->change('savings', 15000, '2026-03-21'),
            $this->change('savings', -5000, '2026-04-01'),
            $this->change('investment', -5000, '2026-04-01'),
            $this->change('income', -5000, '2026-05-01'),
        ]);
        $result = $this->preview($scenario);
        self::assertSame('ready', $result['status']);
        self::assertSame([], $result['warnings']);
        self::assertSame(200000, $result['opening']['amount_cents']);
        $march = $result['months']['2026-03'];
        self::assertSame(50000, $march['reference']['cash_change_cents']);
        self::assertSame(220000, $march['projected']['income_cents']);
        self::assertSame(124000, $march['projected']['expense_cents']);
        self::assertSame(96000, $march['projected']['savings_cents']);
        self::assertSame(20000, $march['projected']['investment_cents']);
        self::assertSame(15000, $march['projected']['allocation_cents']);
        self::assertSame(56000, $march['projected']['cash_change_cents']);
        self::assertSame(256000, $march['balance_cents']);
        self::assertSame(241000, $march['available_cents']);
        self::assertSame(331000, $result['months']['2026-04']['balance_cents']);
        self::assertSame(321000, $result['months']['2026-04']['available_cents']);
        self::assertSame(240000, $result['total']['reference']['savings_cents']);
        self::assertSame(291000, $result['total']['projected']['savings_cents']);
        self::assertSame(51000, $result['total']['delta']['savings_cents']);
        self::assertSame(396000, $result['total']['balance_cents']);
        self::assertSame(350000, $result['total']['reference_balance_cents']);
        self::assertSame(386000, $result['total']['available_cents']);
        self::assertSame($result['total'], $result['years'][2026]);
        $this->assertDatabaseCount('financial_scenarios', 0);
    }

    public function test_january_31_repeats_on_leap_day_then_returns_to_31_and_respects_the_inclusive_end(): void
    {
        $changes = [
            $this->change('income', 350, '2028-01-31', 'monthly') + ['end_on' => '2028-04-30'],
            $this->change('expense', 1250, '2028-02-29'),
        ];
        $result = $this->preview($this->scenario($changes, 6, '2027-12'));
        $months = $result['months'];
        self::assertSame(['2027-12', '2028-01', '2028-02', '2028-03', '2028-04', '2028-05'], array_keys($months));
        self::assertSame('2028-02-29', $months['2028-02']['events'][0]['date']);
        self::assertSame('2028-03-31', $months['2028-03']['events'][0]['date']);
        self::assertSame('2028-04-30', $months['2028-04']['events'][0]['date']);
        self::assertSame([], $months['2028-05']['events']);
        self::assertSame(1, $result['years'][2027]['months']);
        self::assertSame(5, $result['years'][2028]['months']);
        self::assertSame(150, $result['years'][2028]['delta']['savings_cents']);
        self::assertSame(480150, $months['2028-05']['cumulative_savings_cents']);
        self::assertSame(150, $months['2028-05']['cumulative_delta']['cash_change_cents']);
        self::assertSame(250000, $result['years'][2027]['balance_cents']);
        self::assertSame(500150, $result['years'][2028]['balance_cents']);
    }

    public function test_opening_is_local_cash_before_the_first_month_and_never_uses_future_or_trashed_money(): void
    {
        $this->account('Reserva', 'savings');
        $this->account('Monedero');
        $this->account('Tarjeta', 'credit_card');
        $this->account('Cartera', 'external_investment');
        $this->account('Abril', 'cash', '2026-04-01');
        $this->account('Archivada')->update(['archived_at' => now()]);
        $this->movement(1200, '2026-01-31');
        $this->movement(2000, '2026-02-01');
        $this->movement(4000, '2026-02-21');
        $deleted = $this->movement(3500, '2026-02-05');
        $this->delete(route('movements.destroy', [$this->project, $deleted]))->assertSessionHasNoErrors();
        $february = $this->preview($this->scenario([], 1, '2026-02'));
        self::assertSame(['through' => '2026-01-31', 'amount_cents' => 228800], $february['opening']);
        $future = $this->preview($this->scenario([], 1, '2026-07'));
        self::assertSame(['through' => '2026-02-20', 'amount_cents' => 216800], $future['opening']);
        self::assertSame(266800, $future['total']['balance_cents']);
        self::assertSame($future['total']['reference'], $future['total']['projected']);
    }

    public function test_no_history_partial_history_and_unknown_opening_are_separate_states(): void
    {
        $this->bank->update(['initial_balance_date' => '2025-11-15']);
        $scenario = $this->scenario([], 1, '2025-11');
        $manual = $this->preview($scenario);
        self::assertNull($manual['total']['balance_cents']);
        self::assertSame(50000, $manual['total']['projected']['cash_change_cents']);
        self::assertSame(['unknown_opening'], array_column($manual['warnings'], 'code'));
        unset($scenario['reference']);
        $empty = $this->preview($scenario);
        self::assertSame('no_history', $empty['status']);
        self::assertSame([], $empty['months']);
        self::assertNull($empty['total']);
        $this->movement(20001, '2025-12-02', 'income');
        $this->movement(10000, '2025-12-03');
        $partial = $this->preview(['start_month' => '2026-02'] + $scenario);
        self::assertSame(2, $partial['baseline']['months']);
        self::assertSame('partial_history', $partial['warnings'][0]['code']);
        self::assertSame(5001, $partial['total']['projected']['savings_cents']);
        self::assertSame(5001, $partial['total']['projected']['cash_change_cents']);
    }

    public function test_six_month_reference_is_refreshed_after_corrections_without_double_counting_the_adjustment(): void
    {
        $input = $this->scenario([$this->change('income', 700, '2026-03-01')]);
        unset($input['reference']);
        $movement = $this->movement(60000, '2025-08-03', 'income');
        $this->movement(18000, '2025-11-12');
        $this->movement(5000, '2026-02-05');
        $saved = app(PersonalPlanning::class)->saveScenario($this->project, $this->owner, $input);
        $service = app(BuildScenarioProjection::class);
        $before = $service->handle($this->project, $this->owner, [$saved->id])[$saved->id];
        self::assertSame(7000, $before['baseline']['monthly']['savings_cents']);
        self::assertSame(21700, $before['total']['projected']['savings_cents']);
        $movement->update(['amount_cents' => 120000]);
        app(RebuildMovementEntries::class)->handle($movement);
        $this->travel(2)->months();
        $after = $service->handle($this->project, $this->owner, [$saved->id])[$saved->id];
        self::assertSame(17000, $after['baseline']['monthly']['savings_cents']);
        self::assertSame(51700, $after['total']['projected']['savings_cents']);
        self::assertSame(700, $after['total']['delta']['savings_cents']);
        self::assertSame('2026-01', $after['baseline']['reference']['to_month']);
        self::assertEquals($before['scenario'], $after['scenario']);
    }

    public function test_distinguishes_a_monthly_deficit_from_running_out_of_cash_and_reserved_savings(): void
    {
        $changes = [
            $this->change('expense', 150000, '2026-03-01', 'monthly'),
            $this->change('savings', 20000, '2026-04-01'),
            $this->change('income', 260000, '2026-06-01'),
        ];
        $result = $this->preview($this->scenario($changes, 4));
        self::assertSame([100000, 0, -100000, 60000], array_column($result['months'], 'balance_cents'));
        self::assertSame(['negative_available', 'negative_balance'], array_column($result['warnings'], 'code'));
        self::assertSame(['2026-04', '2026-05'], array_column($result['warnings'], 'month'));
        self::assertSame(-100000, $result['warnings'][1]['amount_cents']);
        self::assertSame(40000, $result['total']['available_cents']);
    }

    public function test_financed_purchase_counts_the_price_once_and_only_interest_as_additional_expense(): void
    {
        $loan = [
            'kind' => 'loan', 'name' => 'Financiación', 'start_on' => '2026-03-31',
            'amount_cents' => 100000, 'rate_milli' => 12000, 'term_months' => 2,
        ];
        $scenario = $this->scenario([$loan, $this->change('expense', 100000, '2026-03-31')]);
        $result = $this->preview($scenario);
        self::assertSame(50751, $result['loans'][0]['instalment_cents']);
        self::assertSame(1502, $result['loans'][0]['interest_cents']);
        self::assertSame(0, $result['loans'][0]['remaining_cents']);
        $march = $result['months']['2026-03'];
        self::assertSame(0, $march['delta']['income_cents']);
        self::assertSame(0, $march['delta']['cash_change_cents']);
        self::assertSame(-100000, $march['delta']['savings_cents']);
        $april = $result['months']['2026-04'];
        self::assertSame('2026-04-30', $april['events'][0]['date']);
        self::assertSame(49751, $april['events'][0]['principal_cents']);
        self::assertSame(-50751, $april['delta']['cash_change_cents']);
        self::assertSame(-1000, $april['delta']['savings_cents']);
        self::assertSame('2026-05-31', $result['months']['2026-05']['events'][0]['date']);
        self::assertSame(-101502, $result['total']['delta']['cash_change_cents']);
        self::assertSame(-101502, $result['total']['delta']['savings_cents']);
        $partial = $this->preview($this->scenario([$loan], 2));
        self::assertSame(50249, $partial['loans'][0]['remaining_cents']);
        self::assertSame(1000, $partial['loans'][0]['interest_cents']);
        $this->assertDatabaseCount('movements', 0);
        $this->assertDatabaseCount('loans', 0);
    }

    public function test_zero_rate_rounding_closes_the_loan_even_when_the_last_instalment_differs(): void
    {
        $loan = [
            'kind' => 'loan', 'name' => 'Compra', 'start_on' => '2026-03-01',
            'amount_cents' => 10000, 'rate_milli' => 0, 'term_months' => 3,
        ];
        $result = $this->preview($this->scenario([$loan], 4));
        self::assertSame(3333, $result['loans'][0]['instalment_cents']);
        self::assertSame(3334, $result['months']['2026-06']['events'][0]['principal_cents']);
        self::assertSame(0, $result['total']['delta']['cash_change_cents']);
        self::assertSame(0, $result['total']['delta']['savings_cents']);
        self::assertSame(0, $result['loans'][0]['remaining_cents']);
    }

    public function test_several_repayments_use_the_same_balance_in_date_order_and_stop_charging_fees_at_zero(): void
    {
        $loan = $this->loan(['fixed_fee_cents' => 300]);
        $scenario = $this->scenario([
            $this->repay($loan, 90000, '2026-04-15'),
            $this->repay($loan, 20000, '2026-03-01'),
            $this->repay($loan, 5000, '2026-05-01'),
        ], 10);
        $result = $this->preview($scenario);
        self::assertCount(1, $result['loans']);
        $credit = $result['loans'][0];
        self::assertSame(80000, $credit['advanced_cents']);
        self::assertSame(600, $credit['fees_cents']);
        self::assertSame(0, $credit['remaining_cents']);
        self::assertSame(-600, $credit['net_saved_cents']);
        self::assertSame([60000, 0], array_column($result['warnings'], 'applied_cents'));
        self::assertSame(-20300, $result['months']['2026-03']['delta']['cash_change_cents']);
        self::assertSame(-60300, $result['months']['2026-04']['delta']['cash_change_cents']);
        self::assertSame(10000, $result['months']['2026-05']['delta']['cash_change_cents']);
        self::assertSame(-10000, $result['months']['2026-05']['delta']['expense_cents']);
        self::assertSame(-600, $result['total']['delta']['cash_change_cents']);
        self::assertSame(100000, $loan->fresh()->remaining_cents);
        $this->assertDatabaseCount('movements', 0);
    }

    public function test_early_payment_matches_the_credit_simulator_including_percentage_fee_and_interest_saved(): void
    {
        $math = app(Amortization::class);
        $loan = $this->loan([
            'fee_milli' => 1500, 'rate_milli' => 5500, 'budget_mode' => 'cost',
            'instalment_cents' => $math->instalment(100000, 5500, 10),
        ]);
        $normal = $math->plan($loan);
        $early = $math->plan($loan, 30000, 'term', 1);
        $result = $this->preview($this->scenario([$this->repay($loan, 30000, '2026-03-15')], 12));
        $saved = $normal['interest'] - $early['interest'];
        self::assertGreaterThan(0, $saved);
        self::assertSame(450, $result['loans'][0]['fees_cents']);
        self::assertSame($saved, $result['loans'][0]['interest_saved_cents']);
        self::assertSame($saved - 450, $result['total']['delta']['cash_change_cents']);
        self::assertSame($saved - 450, $result['total']['delta']['savings_cents']);
        $partial = $this->preview($this->scenario([$this->repay($loan, 30000, '2026-05-16')], 1, '2026-05'));
        self::assertSame($normal['rows'][2]['balance'], $partial['loans'][0]['reference_remaining_cents']);
        self::assertSame($normal['rows'][2]['balance'] - 30000, $partial['loans'][0]['remaining_cents']);
    }

    public function test_a_saved_plan_needing_a_paid_off_loan_is_flagged_instead_of_silently_ignoring_the_payment(): void
    {
        $loan = $this->loan();
        $scenario = $this->scenario([$this->repay($loan, 60000, '2026-03-01')]);
        $stored = app(PersonalPlanning::class)->saveScenario($this->project, $this->owner, $scenario);
        $loan->update(['remaining_cents' => 0, 'months' => 0, 'next_on' => null]);
        $result = app(BuildScenarioProjection::class)->handle($this->project, $this->owner, [$stored->id])[$stored->id];
        self::assertSame('review_loans', $result['status']);
        self::assertSame('loan_unavailable', $result['warnings'][0]['code']);
        self::assertNull($result['total']);
        self::assertSame([], $result['months']);
    }

    public function test_three_private_scenarios_are_projected_in_order_and_revocation_stops_access(): void
    {
        $planning = app(PersonalPlanning::class);
        $service = app(BuildScenarioProjection::class);
        $reader = $this->member('reader');
        $mine = $planning->saveScenario($this->project, $this->owner, $this->scenario());
        $ids = [];
        foreach ([400, 200, 300] as $i => $value) {
            $ids[] = $planning->saveScenario($this->project, $reader, $this->scenario([
                $this->change('income', $value, '2026-03-01', 'monthly'),
            ], $i + 1))->id;
        }
        $this->assertThrows(fn () => $service->handle($this->project, $reader, [$ids[0], $mine->id]), ModelNotFoundException::class);
        $this->assertThrows(fn () => $service->handle($this->project, $reader, [...$ids, $mine->id]), ValidationException::class);
        $this->project->update(['archived_at' => now()]);
        $projected = $service->handle($this->project, $reader, array_reverse($ids));
        self::assertSame(array_reverse($ids), $projected->keys()->all());
        self::assertSame([900, 400, 400], $projected->pluck('total.delta.savings_cents')->all());
        self::assertSame([3, 2, 1], $projected->pluck('total.months')->all());
        $this->project->memberships()->where('user_id', $reader->id)->update(['removed_at' => now()]);
        $this->assertThrows(fn () => $service->handle($this->project, $reader, $ids), AuthorizationException::class);
        $this->assertThrows(fn () => $service->preview($this->project, User::factory()->create(), []), AuthorizationException::class);
        $this->assertDatabaseCount('financial_scenarios', 4);
    }

    public function test_one_and_120_months_are_read_only_and_use_the_same_number_of_queries(): void
    {
        $planning = app(PersonalPlanning::class);
        $service = app(BuildScenarioProjection::class);
        $loan = $this->loan();
        $this->movement(60000, '2025-11-01', 'income');
        $scenario = $this->scenario([
            $this->repay($loan, 5000, '2026-03-01'),
            $this->change('income', 10000, '2026-03-31', 'monthly'),
        ]);
        unset($scenario['reference']);
        $counts = [];
        foreach ([1, 120] as $months) {
            $stored = $planning->saveScenario($this->project, $this->owner, ['duration_months' => $months] + $scenario);
            DB::enableQueryLog();
            try {
                DB::flushQueryLog();
                $result = $service->handle($this->project, $this->owner, [$stored->id])[$stored->id];
                $queries = DB::getQueryLog();
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            foreach ($queries as $query) {
                // Los informes de fondos combinan lecturas con (SELECT ...) UNION ALL (SELECT ...).
                self::assertMatchesRegularExpression('/^\s*\(*select\b/i', $query['query']);
            }
            $counts[] = count($queries);
            self::assertCount($months, $result['months']);
            self::assertSame($months * 10000, $result['total']['delta']['income_cents']);
        }
        self::assertSame($counts[0], $counts[1]);
        self::assertCount(11, $result['years']);
        self::assertSame('2036-02', $result['total']['to_month']);
        self::assertSame($result['total']['balance_cents'], $result['years'][2036]['balance_cents']);
        self::assertSame(100000, $loan->fresh()->remaining_cents);
        $this->assertDatabaseCount('movements', 1);
        $this->assertDatabaseCount('account_entries', 1);
    }

    public function test_oversized_cumulative_amount_is_rejected_before_it_loses_precision(): void
    {
        $input = $this->scenario([$this->change('income', 99000000000000000, '2026-03-01', 'monthly')], 120);
        $this->assertThrows(fn () => $this->preview($input), ValidationException::class);
        $this->assertDatabaseCount('financial_scenarios', 0);
    }

    public function test_comparison_reuses_only_equivalent_references_and_keeps_each_opening_balance(): void
    {
        $service = app(BuildScenarioProjection::class);
        $planning = app(PersonalPlanning::class);
        $this->movement(60000, '2026-01-03', 'income');
        $this->movement(30000, '2026-02-04');
        $history = $this->scenario([], 1);
        $history['reference'] = ['mode' => 'history', 'from_month' => '2026-01', 'to_month' => '2026-01'];
        $first = $planning->saveScenario($this->project, $this->owner, $history);
        $second = $planning->duplicateScenario($this->project, $this->owner, $first->id, 'Copia');
        $manual = $planning->saveScenario($this->project, $this->owner, $this->scenario([], 1));
        $earlier = $planning->saveScenario($this->project, $this->owner, ['start_month' => '2026-02'] + $history);

        $counts = [];
        foreach ([[$first->id], [$first->id, $second->id]] as $ids) {
            DB::enableQueryLog();
            try {
                DB::flushQueryLog();
                $service->handle($this->project, $this->owner, $ids);
                $counts[] = count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }
        self::assertSame($counts[0], $counts[1]);

        $results = $service->handle($this->project, $this->owner, [$first->id, $manual->id, $earlier->id]);
        self::assertSame([60000, 80000, 60000], $results->pluck('baseline.monthly.savings_cents')->all());
        self::assertSame([230000, 230000, 260000], $results->pluck('opening.amount_cents')->all());
        self::assertSame([290000, 280000, 320000], $results->pluck('total.balance_cents')->all());
    }

    public function test_repayment_before_a_real_payment_needs_review_and_never_uses_another_projects_loan(): void
    {
        $loan = $this->loan();
        $movement = $this->movement(10000, '2026-02-15');
        $movement->update(['loan_id' => $loan->id, 'loan_kind' => 'instalment', 'principal_cents' => 10000]);
        $result = $this->preview($this->scenario([$this->repay($loan, 5000, '2026-02-10')], 1, '2026-02'));
        self::assertSame('review_loans', $result['status']);
        self::assertSame('repayment_in_past', $result['warnings'][0]['code']);
        $other = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Casa', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '0', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '500',
        ]);
        $scenario = $this->scenario([$this->repay($loan, 5000, '2026-03-01')]);
        $this->assertThrows(fn () => app(BuildScenarioProjection::class)->preview($other, $this->owner, $scenario), ValidationException::class);
        $stored = app(PersonalPlanning::class)->saveScenario($this->project, $this->owner, $scenario);
        $this->assertThrows(fn () => app(BuildScenarioProjection::class)->handle($other, $this->owner, [$stored->id]), ModelNotFoundException::class);
    }

    public function test_a_reduction_beyond_the_reference_is_explicit_and_never_silently_clipped(): void
    {
        $result = $this->preview($this->scenario([$this->change('investment', -15000, '2026-03-01')], 1));
        self::assertSame(-5000, $result['total']['projected']['investment_cents']);
        self::assertSame(65000, $result['total']['projected']['cash_change_cents']);
        self::assertSame('negative_projection', $result['warnings'][0]['code']);
        self::assertSame('investment_cents', $result['warnings'][0]['field']);
    }
}
