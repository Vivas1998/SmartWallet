<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\AdvancedBudgetBalances;
use App\Actions\Budgets\BudgetFundLedger;
use App\Actions\Budgets\FundAccounting;
use App\Actions\Projects\CreateProject;
use App\Actions\Reports\BuildNetWorth;
use App\Actions\Reports\Statistics\StatisticsMonth;
use App\Enums\FundEntryKind as Kind;
use App\Models\AuditLog;
use App\Models\BudgetEvent;
use App\Models\BudgetFund;
use App\Models\BudgetFundCycle;
use App\Models\BudgetFundEntry;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class AdvancedBudgetFoundationTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function fund(): BudgetFund
    {
        return $this->project->budgetFunds()->create([
            'name' => 'Seguro del coche', 'color' => '#147d68', 'icon' => 'car', 'category_id' => $this->category->id,
            'interval_months' => 12, 'auto_renew' => true,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
    }

    private function cycle(int $opening = 0, int $target = 48000): BudgetFundCycle
    {
        return $this->fund()->cycles()->create([
            'project_id' => $this->project->id, 'start_month' => '2026-01-01', 'due_on' => '2026-12-15',
            'target_cents' => $target, 'opening_cents' => $opening,
        ]);
    }

    private function event(?BudgetFund $fund = null): BudgetEvent
    {
        $authors = ['created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id];
        $tag = $this->project->tags()->create(['name' => 'Viaje Italia'] + $authors);

        return $this->project->budgetEvents()->create([
            'name' => 'Italia', 'color' => '#315f87', 'icon' => 'travel', 'starts_on' => '2026-07-10',
            'ends_on' => '2026-07-20', 'limit_cents' => 150000, 'tag_id' => $tag->id, 'fund_id' => $fund?->id,
        ] + $authors);
    }

    private function postEntry(BudgetFundCycle $cycle, Kind $kind, int $amount, string $month = '2026-02-01', ?string $request = null, ?User $actor = null): BudgetFundEntry
    {
        return app(BudgetFundLedger::class)->post($this->project, $actor ?? $this->owner, $cycle->id, $kind,
            CarbonImmutable::parse($month), $amount, $request ?? (string) Str::uuid());
    }

    public function test_twelve_reserves_and_the_insurance_payment_only_consume_the_target_once(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-17 12:00', 'Europe/Madrid'));
        $cycle = $this->cycle();
        $balances = app(AdvancedBudgetBalances::class);
        $worth = fn () => app(BuildNetWorth::class)->handle($this->project, viewer: $this->owner)['net_cents'];
        $initial = $worth();
        $consumption = 0;
        foreach (range(1, 12) as $number) {
            $month = CarbonImmutable::create(2026, $number, 1);
            $this->postEntry($cycle, Kind::Scheduled, 4000, $month->toDateString());
            $usage = $balances->month($this->project, $month);
            self::assertSame(4000, $usage['spent_cents']);
            self::assertSame(0, $usage['base_cents']);
            self::assertSame(4000 * $number, $balances->cycle($cycle)['available_cents']);
            $consumption += $usage['spent_cents'];
        }
        self::assertSame(48000, $consumption);
        self::assertSame(0, $balances->cycle($cycle)['pending_cents']);
        self::assertDatabaseCount('movements', 0);
        self::assertDatabaseCount('account_entries', 0);
        self::assertSame($initial, $worth());
        $payment = $this->movement(48000, '2026-12-15');
        $payment->budgetLink()->create([
            'project_id' => $this->project->id, 'cycle_id' => $cycle->id, 'covered_cents' => 48000,
            'created_by_user_id' => $this->owner->id,
        ]);
        $december = $balances->month($this->project, CarbonImmutable::parse('2026-12-01'));
        self::assertSame(4000, $december['spent_cents']);
        self::assertSame(48000, $december['base_cents']);
        self::assertSame(0, $balances->cycle($cycle)['available_cents']);
        self::assertSame(152000, $this->bank->currentBalanceCents());
        self::assertSame($initial - 48000, $worth());
        self::assertDatabaseCount('account_entries', 1);

        $before = $this->reports->statistics($this->project, $this->owner, StatisticsMonth::through($month, 14));
        $after = $this->reports->statistics($this->project, $this->owner, StatisticsMonth::through($month, 15));
        self::assertSame(0, $before['expense_cents']);
        self::assertSame(0, $before['funds']['covered_cents']);
        self::assertSame(48000, $after['expense_cents']);
        self::assertSame(48000, $after['funds']['covered_cents']);
        self::assertSame(4000, $before['consumed_cents']);
        self::assertSame(4000, $after['consumed_cents']);
    }

    public function test_opening_balance_idempotent_reservations_release_and_audit(): void
    {
        $cycle = $this->cycle(12000);
        $balances = app(AdvancedBudgetBalances::class);
        $month = CarbonImmutable::parse('2026-02-17');
        self::assertSame(0, $balances->month($this->project, $month)['spent_cents']);
        self::assertSame(36000, $balances->cycle($cycle)['pending_cents']);
        self::assertSame(0, $balances->cycle($cycle, CarbonImmutable::parse('2025-12-31'))['available_cents']);
        $uuid = (string) Str::uuid();
        $entry = $this->postEntry($cycle, Kind::Manual, 3000, request: $uuid);
        $retry = $this->postEntry($cycle, Kind::Manual, 3000, request: $uuid);
        self::assertTrue($entry->is($retry));
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Manual, 3001, request: $uuid), ValidationException::class);
        $this->postEntry($cycle, Kind::Manual, 2000);
        $this->postEntry($cycle, Kind::Release, 1000);
        self::assertSame(16000, $balances->cycle($cycle)['available_cents']);
        self::assertSame(4000, $balances->month($this->project, $month)['spent_cents']);
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Release, 16001), ValidationException::class);
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Manual, 32001), ValidationException::class);
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Manual, 0), ValidationException::class);
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Manual, 1, '2026-03-01'), ValidationException::class);
        self::assertTrue($cycle->fund->hasHistory());
        self::assertDatabaseCount('budget_fund_entries', 3);
        $logs = $this->project->auditLogs()->where('subject_type', 'budget_fund_entry')->get();
        self::assertCount(3, $logs);
        self::assertSame($this->owner->id, $logs->first()->actor_user_id);
        self::assertSame(3000, $logs->firstWhere('subject_id', $entry->id)->after_values['amount_cents']);
        self::assertSame(200000, $this->bank->currentBalanceCents());
    }

    public function test_monthly_installments_cross_year_boundaries_and_distribute_the_last_cent(): void
    {
        $rules = app(FundAccounting::class);
        $cycle = $this->cycle();
        $cycle->update(['start_month' => '2025-12-01', 'due_on' => '2026-02-28', 'target_cents' => 10000]);
        self::assertSame(0, $rules->monthlyAmount($cycle, CarbonImmutable::parse('2025-11-30'), 10000));
        self::assertSame(3334, $rules->monthlyAmount($cycle, CarbonImmutable::parse('2025-12-10'), 10000));
        $first = $this->postEntry($cycle, Kind::Scheduled, 3334, '2025-12-01');
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Scheduled, 3334, '2025-12-01'), ValidationException::class);
        $this->assertThrows(fn () => $cycle->entries()->create(['request_id' => (string) Str::uuid()] + $first->getAttributes()),
            fn (QueryException $error) => $error->errorInfo[1] === 1062);
        $this->postEntry($cycle, Kind::Scheduled, 3333, '2026-01-01');
        $this->postEntry($cycle, Kind::Scheduled, 3333);
        self::assertSame(10000, app(AdvancedBudgetBalances::class)->cycle($cycle)['reserved_cents']);
        self::assertSame(0, $rules->monthlyAmount($cycle, CarbonImmutable::parse('2026-03-01'), 2000));
        $cycle->monthly_cents = 1000;
        self::assertSame(1000, $rules->monthlyAmount($cycle, CarbonImmutable::parse('2026-01-01'), 3000));
        self::assertSame(200, $rules->monthlyAmount($cycle, CarbonImmutable::parse('2026-02-01'), 200));
    }

    public function test_an_event_includes_early_purchases_once_and_uses_its_own_category_limits(): void
    {
        $cycle = $this->cycle(90000, 150000);
        $event = $this->event($cycle->fund);
        self::assertFalse($event->hasHistory());
        $event->limits()->create([
            'project_id' => $this->project->id, 'category_id' => $this->category->id, 'limit_cents' => 55000,
        ]);
        $ticket = $this->movement(60000, '2026-02-01');
        $ticket->budgetLink()->create([
            'project_id' => $this->project->id, 'event_id' => $event->id, 'cycle_id' => $cycle->id,
            'covered_cents' => 60000, 'created_by_user_id' => $this->owner->id,
        ]);
        $balances = app(AdvancedBudgetBalances::class);
        self::assertSame(30000, $balances->cycle($cycle)['available_cents']);
        self::assertSame(60000, $balances->cycle($cycle)['pending_cents']);
        self::assertSame(90000, $balances->event($event)['remaining_cents']);
        self::assertSame(-5000, $balances->event($event)['remaining_by_category'][$this->category->id]);
        self::assertTrue($event->hasHistory());
        self::assertSame(0, $balances->month($this->project, CarbonImmutable::parse('2026-02-01'))['spent_cents']);
        $ticket->update(['trashed_at' => now()]);
        self::assertSame(90000, $balances->cycle($cycle)['available_cents']);
        self::assertSame(0, $balances->event($event)['spent_cents']);
        $ticket->update(['trashed_at' => null]);
        self::assertSame(60000, $balances->event($event)['spent_cents']);
        $meal = $this->movement(3000, '2026-02-14');
        $meal->budgetLink()->create([
            'project_id' => $this->project->id, 'event_id' => $event->id, 'created_by_user_id' => $this->owner->id,
        ]);
        self::assertSame(63000, $balances->event($event)['spent_cents']);
        self::assertSame(3000, $balances->month($this->project, CarbonImmutable::parse('2026-02-01'))['spent_cents']);
    }

    public function test_the_uncovered_portion_is_restored_first_then_a_later_refund_replenishes_the_fund(): void
    {
        $cycle = $this->cycle(48000);
        $event = $this->event($cycle->fund);
        $rules = app(FundAccounting::class);
        $balances = app(AdvancedBudgetBalances::class);
        self::assertSame(['covered_cents' => 45000, 'budget_cents' => 0], $rules->payment(45000, 48000));
        self::assertSame(['covered_cents' => 48000, 'budget_cents' => 4000], $rules->payment(52000, 48000));
        self::assertSame(['fund_cents' => 0, 'budget_cents' => 2500], $rules->refund(52000, 48000, 0, 2500));
        self::assertSame(['fund_cents' => 1000, 'budget_cents' => 1500], $rules->refund(52000, 48000, 2500, 2500));
        $this->assertThrows(fn () => $rules->refund(52000, 48000, 2500, 50000), ValidationException::class);
        $expense = $this->movement(52000, '2026-01-08');
        $expense->budgetLink()->create([
            'project_id' => $this->project->id, 'event_id' => $event->id, 'cycle_id' => $cycle->id,
            'covered_cents' => 48000, 'created_by_user_id' => $this->owner->id,
        ]);
        $this->post(route('movements.refund.store', [$this->project, $expense]), [
            'amount' => '50', 'occurred_on' => '2026-02-01', 'concept' => 'Devolución parcial',
        ])->assertSessionHasNoErrors();
        self::assertSame(47000, $balances->event($event)['spent_cents']);
        self::assertSame(1000, $balances->cycle($cycle)['available_cents']);
        self::assertSame(0, $balances->cycle($cycle, CarbonImmutable::parse('2026-01-31'))['available_cents']);
        self::assertSame(4000, $balances->month($this->project, CarbonImmutable::parse('2026-01-01'))['spent_cents']);
        self::assertSame(-4000, $balances->month($this->project, CarbonImmutable::parse('2026-02-01'))['spent_cents']);
        $expense->refunds()->sole()->update(['trashed_at' => now()]);
        self::assertSame(0, $balances->cycle($cycle)['available_cents']);
        self::assertSame(52000, $balances->event($event)['spent_cents']);
    }

    public function test_month_end_assignments_use_only_available_leftover_and_do_not_create_payments(): void
    {
        $this->movement(95000, '2026-01-07');
        $cycle = $this->cycle();
        $this->postEntry($cycle, Kind::Leftover, 4000, '2026-01-01');
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Leftover, 1001, '2026-01-01'), ValidationException::class);
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Leftover, 100), ValidationException::class);
        $balances = app(AdvancedBudgetBalances::class);
        $totals = $balances->month($this->project, CarbonImmutable::parse('2026-01-01'));
        self::assertSame(95000, $totals['spent_cents']);
        self::assertSame(4000, $totals['allocated_cents']);
        self::assertSame(4000, $balances->cycle($cycle)['available_cents']);
        self::assertDatabaseCount('account_entries', 1);
    }

    public function test_a_link_uses_only_the_personal_expense_and_leaves_history_after_unlinking(): void
    {
        $cycle = $this->cycle();
        $fund = $cycle->fund;
        $event = $this->event();
        self::assertTrue($this->owner->can('deleteBudgetFund', [$this->project, $fund]));
        self::assertTrue($this->owner->can('deleteBudgetEvent', [$this->project, $event]));
        self::assertFalse($this->member('member')->can('deleteBudgetEvent', [$this->project, $event]));
        $advance = $this->advance(5500, '2026-02-02', 8000);
        $movement = $this->project->movements()->findOrFail($advance->movement_id);
        $link = $movement->budgetLink()->create([
            'project_id' => $this->project->id, 'event_id' => $event->id, 'cycle_id' => $cycle->id,
            'created_by_user_id' => $this->owner->id,
        ]);
        $balances = app(AdvancedBudgetBalances::class);
        self::assertSame(2500, $balances->event($event)['spent_cents']);
        self::assertSame(2500, $balances->month($this->project, CarbonImmutable::parse('2026-02-01'))['spent_cents']);
        self::assertSame(192000, $this->bank->currentBalanceCents());
        $link->delete();
        self::assertSame(0, $balances->event($event)['spent_cents']);
        self::assertFalse($this->owner->can('deleteBudgetFund', [$this->project, $fund->fresh()]));
        self::assertFalse($this->owner->can('deleteBudgetEvent', [$this->project, $event->fresh()]));
    }

    public function test_a_backdated_release_cannot_spend_a_later_deposit_before_it_exists(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-20 12:00', 'Europe/Madrid'));
        $cycle = $this->cycle(5000);
        $payment = $this->movement(4000, '2026-02-01');
        $payment->budgetLink()->create([
            'project_id' => $this->project->id, 'cycle_id' => $cycle->id, 'covered_cents' => 4000,
            'created_by_user_id' => $this->owner->id,
        ]);
        $this->postEntry($cycle, Kind::Release, 500);
        $this->postEntry($cycle, Kind::Manual, 5000, '2026-03-01');
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Release, 501, '2026-01-01'), ValidationException::class);
        $this->postEntry($cycle, Kind::Release, 500, '2026-01-01');
        $balances = app(AdvancedBudgetBalances::class);
        self::assertSame(0, $balances->cycle($cycle, CarbonImmutable::parse('2026-02-28'))['available_cents']);
        self::assertSame(5000, $balances->cycle($cycle)['available_cents']);
    }

    public function test_a_failed_audit_rolls_back_the_reservation_and_first_use(): void
    {
        $cycle = $this->cycle();
        AuditLog::creating(function ($log) {
            if ($log->subject_type === 'budget_fund_entry') {
                throw new RuntimeException('Auditoría de prueba interrumpida');
            }
        });
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Manual, 300), RuntimeException::class, 'Auditoría de prueba interrumpida');
        self::assertFalse($cycle->fund->hasHistory());
        self::assertDatabaseCount('budget_fund_entries', 0);
        self::assertDatabaseCount('account_entries', 0);
    }

    public function test_management_and_linking_permissions_are_separate_and_rechecked_before_writing(): void
    {
        $cycle = $this->cycle();
        $admin = $this->member('administrator');
        $member = $this->member('member');
        $reader = $this->member('reader');
        $outsider = User::factory()->create();
        foreach ([$this->owner, $admin, $member, $reader, $outsider] as $actor) {
            $gate = Gate::forUser($actor);
            self::assertSame($actor !== $outsider, $gate->allows('view', $this->project));
            self::assertSame(in_array($actor, [$this->owner, $admin], true), $gate->allows('manageBudgetFunds', $this->project));
            self::assertSame(in_array($actor, [$this->owner, $admin], true), $gate->allows('manageBudgetEvents', $this->project));
            self::assertSame(! in_array($actor, [$reader, $outsider], true), $gate->allows('linkBudgetMovements', $this->project));
        }
        foreach ([$member, $reader, $outsider] as $actor) {
            $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Manual, 300, actor: $actor), AuthorizationException::class);
        }
        $this->postEntry($cycle, Kind::Manual, 500, actor: $admin);
        $this->project->memberships()->where('user_id', $admin->id)->update(['removed_at' => now()]);
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Manual, 100, actor: $admin), AuthorizationException::class);
        $cycle->fund->update(['archived_at' => now()]);
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Manual, 1), ValidationException::class);
        $cycle->fund->update(['archived_at' => null]);
        $cycle->update(['closed_at' => now()]);
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Manual, 1), ValidationException::class);
        Project::whereKey($this->project->id)->update(['archived_at' => now()]);
        $this->assertThrows(fn () => $this->postEntry($cycle, Kind::Manual, 1), AuthorizationException::class);
        $archived = $this->project->fresh();
        self::assertTrue($member->can('view', $archived));
        self::assertFalse($member->can('linkBudgetMovements', $archived));
        self::assertFalse($this->owner->can('manageBudgetEvents', $archived));
        self::assertDatabaseCount('budget_fund_entries', 1);
    }

    public function test_mysql_rejects_cross_project_references_and_invalid_amounts_and_preserves_history_on_rollback(): void
    {
        $cycle = $this->cycle();
        $event = $this->event();
        $expense = $this->movement(300, '2026-02-10');
        $other = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Casa', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking', 'initial_balance' => '500',
            'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $otherCategory = $other->categories()->firstOrFail();
        $otherTag = $other->tags()->create([
            'name' => 'Privada', 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        $this->assertThrows(fn () => app(BudgetFundLedger::class)->post($other, $this->owner, $cycle->id,
            Kind::Manual, now()->toImmutable(), 200, (string) Str::uuid()), ModelNotFoundException::class);
        $link = [
            'project_id' => $this->project->id, 'event_id' => $event->id,
            'movement_id' => $expense->id, 'created_by_user_id' => $this->owner->id,
        ];
        foreach ([
            fn () => $cycle->fund->newQuery()->whereKey($cycle->fund_id)->update(['category_id' => $otherCategory->id]),
            fn () => $event->newQuery()->whereKey($event->id)->update(['tag_id' => $otherTag->id]),
            fn () => $event->limits()->create(['category_id' => $otherCategory->id, 'project_id' => $this->project->id, 'limit_cents' => 1000]),
            fn () => DB::table('budget_movement_links')->insert(['project_id' => $other->id] + $link),
        ] as $invalid) {
            $this->assertThrows($invalid, fn (QueryException $error) => $error->errorInfo[1] === 1452);
        }
        foreach ([
            fn () => $event->newQuery()->whereKey($event->id)->update(['ends_on' => '2025-01-01']),
            fn () => $cycle->newQuery()->whereKey($cycle->id)->update(['target_cents' => 0]),
            fn () => DB::table('budget_movement_links')->insert(['covered_cents' => 1] + $link),
            fn () => DB::table('budget_movement_links')->insert(['event_id' => null] + $link),
        ] as $invalid) {
            $this->assertThrows($invalid, fn (QueryException $error) => $error->errorInfo[1] === 3819);
        }
        DB::table('budget_movement_links')->insert($link);
        $this->assertThrows(fn () => DB::table('budget_movement_links')->insert($link),
            fn (QueryException $error) => $error->errorInfo[1] === 1062);
        $migration = require database_path('migrations/2026_12_17_000100_create_advanced_budget_tables.php');
        $this->assertThrows(fn () => $migration->down(), RuntimeException::class);
        foreach (['budget_funds', 'budget_fund_cycles', 'budget_fund_entries', 'budget_events', 'budget_event_limits', 'budget_movement_links'] as $name) {
            self::assertTrue(Schema::hasTable($name));
        }
        self::assertDatabaseHas('budget_movement_links', $link);
    }
}
