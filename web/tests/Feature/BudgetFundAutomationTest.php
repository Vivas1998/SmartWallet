<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\AdvancedBudgetBalances;
use App\Actions\Budgets\BudgetFundLedger;
use App\Actions\Budgets\GenerateDueBudgetFunds;
use App\Actions\Budgets\ManageBudgetFund;
use App\Enums\FundEntryKind;
use App\Models\AuditLog;
use App\Models\BudgetFund;
use App\Models\BudgetFundEntry;
use App\Models\RecurrenceRecoveryNotice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class BudgetFundAutomationTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function at(string $local): void
    {
        $this->travelTo(CarbonImmutable::parse($local, 'Europe/Madrid')->utc());
    }

    private function fund(string $start, string $due, ?int $interval = null, array $values = []): BudgetFund
    {
        $fund = $this->project->budgetFunds()->create([
            'name' => 'Seguro del hogar', 'color' => '#147d68', 'icon' => 'home',
            'interval_months' => $interval, 'auto_renew' => $interval !== null,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        $fund->cycles()->create($values + [
            'project_id' => $this->project->id, 'start_month' => $start.'-01', 'due_on' => $due,
            'target_cents' => 48000, 'opening_cents' => 0,
        ]);

        return $fund;
    }

    private function runTask(bool $recovery = false): array
    {
        return app(GenerateDueBudgetFunds::class)->handle($recovery);
    }

    public function test_schedule_is_due_at_midnight_in_madrid_in_winter_and_summer(): void
    {
        $this->at('2025-12-31 23:59:59');
        $fund = $this->fund('2026-01', '2026-12-15', 12);
        $this->assertSame(0, $this->runTask()['reserved']);
        $this->at('2026-01-01 00:00:00');
        $this->artisan('smartwallet:generate-funds')->assertSuccessful();
        $cycle = $fund->cycles()->sole();
        $entry = $cycle->entries()->sole();
        self::assertSame(4000, $entry->amount_cents);
        self::assertNull($entry->created_by_user_id);
        self::assertSame('2026-01-01', $entry->budget_month->toDateString());
        self::assertSame(0, $this->runTask(true)['reserved']);
        $this->assertDatabaseCount('recurrence_recovery_notices', 0);
        $this->at('2026-06-30 23:59:59');
        self::assertSame(5, $this->runTask()['reserved']);
        $this->at('2026-07-01 00:00:00');
        self::assertSame(1, $this->runTask()['reserved']);
        self::assertSame(7, $cycle->entries()->count());
        self::assertSame('2026-07-01', $cycle->refresh()->processed_through_month->toDateString());
        self::assertSame(7, $this->project->auditLogs()->where('subject_type', 'budget_fund_entry')
            ->whereNull('actor_user_id')->where('action', 'generated')->count());
        self::assertSame(4000, app(AdvancedBudgetBalances::class)->month($this->project, CarbonImmutable::parse('2026-07-01'))['spent_cents']);
        self::assertSame(200000, $this->bank->currentBalanceCents());
        $this->assertDatabaseCount('account_entries', 0);
        $this->assertDatabaseCount('movements', 0);
    }

    public function test_startup_recovers_missed_months_in_order_across_years_and_only_once(): void
    {
        $this->at('2027-01-17');
        $fund = $this->fund('2026-11', '2027-01-14', null, ['target_cents' => 12000, 'opening_cents' => 2000]);
        $this->artisan('smartwallet:generate-funds', ['--recovery' => true])->assertSuccessful();
        $this->artisan('smartwallet:generate-funds', ['--recovery' => true])->assertSuccessful();
        $cycle = $fund->cycles()->sole();
        self::assertSame([3334, 3333, 3333], $cycle->entries()->orderBy('id')->pluck('amount_cents')->all());
        $notice = $this->project->recoveryNotices()->sole();
        self::assertSame(['2026-11-01', '2026-12-01', '2027-01-01'], array_column($notice->details, 'date'));
        self::assertSame(3, $notice->generated_count);
        $this->at('2027-04-04');
        self::assertSame(['reserved' => 0, 'renewed' => 0, 'failed' => 0], $this->runTask());
        self::assertSame(1, $fund->cycles()->count());
        self::assertSame(12000, app(AdvancedBudgetBalances::class)->cycle($cycle)['available_cents']);
    }

    public function test_fixed_quota_is_capped_and_skips_a_month_already_posted_before_upgrade(): void
    {
        $this->at('2026-04-05');
        $cycle = $this->fund('2026-01', '2026-04-15', null, ['target_cents' => 10000, 'monthly_cents' => 4000])->cycles()->sole();
        $ledger = app(BudgetFundLedger::class);
        $ledger->post($this->project, $this->owner, $cycle->id, FundEntryKind::Scheduled, CarbonImmutable::parse('2026-01-01'), 4000, (string) Str::uuid());
        $ledger->post($this->project, $this->owner, $cycle->id, FundEntryKind::Manual, CarbonImmutable::parse('2026-01-01'), 500, (string) Str::uuid());
        self::assertSame(2, $this->runTask()['reserved']);
        self::assertSame([4000, 1500], $cycle->entries()->whereNull('created_by_user_id')->orderBy('id')->pluck('amount_cents')->all());
        self::assertSame('2026-04-01', $cycle->refresh()->processed_through_month->toDateString());
        $ledger->post($this->project, $this->owner, $cycle->id, FundEntryKind::Release, CarbonImmutable::parse('2026-04-01'), 2000, (string) Str::uuid());
        self::assertSame(0, $this->runTask()['reserved']);
        self::assertSame(8000, app(AdvancedBudgetBalances::class)->cycle($cycle)['available_cents']);
    }

    public function test_renewal_uses_month_end_without_drifting_and_keeps_each_balance_separate(): void
    {
        $this->at('2026-01-31 23:59');
        $fund = $this->fund('2026-01', '2026-01-31', 1, ['opening_cents' => 10000]);
        self::assertSame(0, $this->runTask()['renewed']);
        $this->at('2026-03-01 00:00');
        self::assertSame(['reserved' => 2, 'renewed' => 2, 'failed' => 0], $this->runTask());
        self::assertSame(0, $this->runTask(true)['renewed']);
        $cycles = $fund->cycles()->orderBy('start_month')->get();
        self::assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], $cycles->pluck('due_on')->map->toDateString()->all());
        self::assertSame([10000, 0, 0], $cycles->pluck('opening_cents')->all());
        self::assertSame(1, $cycles->whereNull('closed_at')->count());
        foreach ($cycles as $cycle) {
            self::assertSame(48000, app(AdvancedBudgetBalances::class)->cycle($cycle)['available_cents']);
        }
        self::assertSame(2, $this->project->auditLogs()->where('subject_type', 'budget_fund')->where('action', 'generated')->count());
        self::assertTrue($fund->refresh()->hasHistory());
    }

    public function test_multiple_custom_periods_are_recovered_in_bounded_batches(): void
    {
        $this->at('2028-02-01');
        $fund = $this->fund('2026-01', '2026-05-30', 5, ['monthly_cents' => 9000]);
        self::assertSame(['reserved' => 24, 'renewed' => 4, 'failed' => 0], $this->runTask(true));
        self::assertSame(['reserved' => 2, 'renewed' => 1, 'failed' => 0], $this->runTask());
        self::assertSame(['reserved' => 0, 'renewed' => 0, 'failed' => 0], $this->runTask());
        $cycle = $fund->latestCycle;
        self::assertSame('2028-06-30', $cycle->due_on->toDateString());
        self::assertSame(9000, $cycle->monthly_cents);
        self::assertSame(9000, $cycle->entries()->sole()->amount_cents);
        self::assertSame(26, BudgetFundEntry::count());
    }

    public function test_archived_funds_and_projects_skip_inactive_months_and_renew_on_restoration(): void
    {
        $this->at('2026-01-01');
        $fund = $this->fund('2026-01', '2026-01-31', 1);
        $another = $this->fund('2026-01', '2026-12-01');
        $manager = app(ManageBudgetFund::class);
        $manager->archive($this->project, $this->owner, $fund->id, true);
        $this->post(route('projects.archive', $this->project))->assertRedirect();
        $this->at('2026-04-01');
        self::assertSame(0, $this->runTask(true)['reserved']);
        $this->post(route('projects.restore', $this->project))->assertRedirect();
        self::assertSame(1, $this->runTask()['reserved']);
        self::assertSame('2026-04-01', $another->latestCycle->entries()->sole()->budget_month->toDateString());
        $manager->archive($this->project, $this->owner, $fund->id, false);
        self::assertSame(['reserved' => 1, 'renewed' => 1, 'failed' => 0], $this->runTask());
        self::assertSame('2026-04-30', $fund->latestCycle->due_on->toDateString());
        self::assertSame(2, $fund->cycles()->count());
    }

    public function test_recovered_fund_notice_respects_membership_and_other_recovery_notices(): void
    {
        $this->at('2026-03-04');
        $this->fund('2026-01', '2026-02-28', 2, ['target_cents' => 10000]);
        $this->runTask(true);
        $notice = $this->project->recoveryNotices()->sole();
        $ordinary = $this->project->recoveryNotices()->create([
            'generated_count' => 1,
            'details' => [['type' => 'expense', 'date' => '2026-03-02', 'concept' => 'Pago ordinario', 'amount_cents' => 800]],
        ]);
        $index = route('budgets.funds.index', $this->project);
        $summary = route('projects.show', $this->project);
        $dismiss = route('recurrence-notices.dismiss', [$this->project, $notice]);
        $this->get($summary)->assertOk()->assertSeeText('Pago ordinario')->assertSeeText('Actividad recuperada del fondo')
            ->assertSeeText('150,00 € en reservas')->assertSeeText('Nuevo ciclo hasta el 28/04/2026');
        $this->get($index)->assertOk()->assertSeeText('3 cuotas')->assertSeeText('1 renovación')
            ->assertSeeText('Marcar como revisado')->assertDontSeeText('Pago ordinario');
        $this->actingAs($this->member('reader'))->get($index)->assertOk()->assertDontSeeText('Actividad recuperada');
        $this->post($dismiss)->assertForbidden();
        $this->actingAs($this->member('member'))->get($index)->assertOk()->assertSeeText('3 cuotas')
            ->assertDontSeeText('Marcar como revisado');
        $this->post($dismiss)->assertForbidden();
        $admin = $this->member('administrator');
        $this->actingAs($admin)->post($dismiss)->assertRedirect()->assertSessionHas('status', 'Aviso de fondos revisado.');
        self::assertSame($admin->id, $notice->refresh()->dismissed_by_user_id);
        $this->get($summary)->assertOk()->assertDontSeeText('Actividad recuperada')->assertSeeText('Pago ordinario');
        $this->get($index)->assertOk()->assertDontSeeText('Actividad recuperada');
        self::assertNull($ordinary->refresh()->dismissed_at);
    }

    public function test_history_keeps_previous_cycles_scoped_to_the_fund_and_paginates_reserves(): void
    {
        $this->at('2027-03-01');
        $fund = $this->fund('2026-01', '2027-02-28', 12);
        $previous = $fund->cycles()->sole();
        $this->runTask();
        $other = $this->fund('2027-01', '2027-12-30');
        $params = [$this->project, $fund];
        $this->actingAs($this->member('reader'))->get(route('budgets.funds.history', $params))
            ->assertOk()->assertSeeText('Ciclo actual')->assertSeeText('Ciclo anterior')->assertSeeText('Marzo 2027');
        $params['cycle'] = $previous->id;
        $this->get(route('budgets.funds.history', $params))->assertOk()->assertSeeText('Ciclo cerrado')
            ->assertSeeText('Cuota automática')->assertSeeText('Ciclo siguiente')->assertSeeText('Más antiguas')
            ->assertSeeText('480,00 €')->assertDontSeeText('Marzo 2027');
        $this->get(route('budgets.funds.history', $params + ['page' => 2]))->assertOk()->assertSeeText('Más recientes')
            ->assertSeeText('Febrero 2026');
        $params['cycle'] = $other->latestCycle->id;
        $this->get(route('budgets.funds.history', $params))->assertNotFound();
    }

    public function test_delayed_first_reserve_for_existing_fund_is_reported_but_new_fund_is_quiet(): void
    {
        $this->at('2026-01-23');
        $existing = $this->fund('2026-02', '2026-02-16');
        $this->at('2026-02-07');
        $this->fund('2026-02', '2026-02-16');
        self::assertSame(2, $this->runTask()['reserved']);
        self::assertSame($existing->id, $this->project->recoveryNotices()->sole()->details[0]['fund_id']);
    }

    public function test_paid_up_cycle_renews_without_a_zero_reserve_and_keeps_its_original_opening(): void
    {
        $this->at('2026-03-01');
        $fund = $this->fund('2026-01', '2026-02-28', 3, ['opening_cents' => 48000]);
        $old = $fund->cycles()->sole();
        self::assertSame(['reserved' => 1, 'renewed' => 1, 'failed' => 0], $this->runTask(true));
        self::assertSame(0, $old->entries()->count());
        self::assertSame(48000, $old->refresh()->opening_cents);
        self::assertSame(16000, $fund->latestCycle->entries()->sole()->amount_cents);
        self::assertSame(0, $this->runTask()['reserved']);
    }

    public function test_a_change_of_due_date_cannot_leave_automatic_reserves_outside_the_cycle(): void
    {
        $this->at('2026-02-17');
        $fund = $this->fund('2026-01', '2026-04-30', 3);
        $this->runTask();
        $cycle = $fund->cycles()->sole();
        $this->patch(route('budgets.funds.update', [$this->project, $fund]), [
            'cycle_id' => $cycle->id, 'name' => $fund->name, 'color' => $fund->color, 'icon' => $fund->icon,
            'start_month' => '2026-01', 'due_on' => '2026-01-31', 'target' => '480', 'frequency' => '3', 'auto_renew' => 1,
        ])->assertSessionHasErrors('due_on');
        self::assertSame('2026-04-30', $cycle->refresh()->due_on->toDateString());
        self::assertSame(2, $cycle->entries()->count());
    }

    public function test_notice_failure_rolls_back_only_the_affected_fund_and_can_be_retried(): void
    {
        $this->at('2026-02-05');
        $first = $this->fund('2026-01', '2026-01-16', 1);
        $second = $this->fund('2026-01', '2026-06-01');
        $fail = true;
        RecurrenceRecoveryNotice::creating(function () use (&$fail) {
            if ($fail) {
                $fail = false;
                throw new RuntimeException('Fallo de prueba al guardar el aviso.');
            }
        });
        $this->artisan('smartwallet:generate-funds')->assertExitCode(1);
        self::assertSame(0, $first->cycles()->sole()->entries()->count());
        self::assertNull($first->refresh()->first_used_at);
        self::assertNull($first->cycles()->sole()->processed_through_month);
        self::assertSame(2, $second->cycles()->sole()->entries()->count());
        self::assertSame(['reserved' => 2, 'renewed' => 1, 'failed' => 0], $this->runTask());
        self::assertSame(2, RecurrenceRecoveryNotice::count());
        self::assertSame(4, AuditLog::where('subject_type', 'budget_fund_entry')->count());
    }
}
