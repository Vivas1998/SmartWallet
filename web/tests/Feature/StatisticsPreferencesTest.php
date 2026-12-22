<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Projects\CreateProject;
use App\Actions\Reports\Statistics\StatisticsMonth;
use App\Actions\Reports\Statistics\StatisticsPreferences;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class StatisticsPreferencesTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function series(Project $project, string $type = 'expense'): int
    {
        return $project->recurrenceTemplates()->create([
            'type' => $type, 'amount_cents' => 1500, 'concept' => 'Mensual',
            'financial_account_id' => $project->financialAccounts()->firstOrFail()->id,
            'category_id' => $project->categories()->where('type', $type)->firstOrFail()->id,
            'frequency' => 'monthly', 'start_on' => '2026-01-01', 'anchor_day' => 1,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ])->id;
    }

    private function otherProject(): Project
    {
        return app(CreateProject::class)->handle($this->owner, [
            'name' => 'Hogar', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '100', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '500',
        ]);
    }

    public function test_private_targets_and_fixed_costs_are_separate_for_each_member_and_project(): void
    {
        $service = new StatisticsPreferences;
        $reader = $this->member('reader');
        $other = $this->otherProject();
        $child = $this->project->categories()->where('type', 'expense')->whereNotNull('parent_id')->firstOrFail();
        $series = $this->series($this->project);
        $movement = $this->movement(15000, '2026-02-13')->refresh();
        $settings = [
            'targets' => ['savings_rate' => ['direction' => 'min', 'value' => 1250]],
            'fixed_category_ids' => [$child->parent_id, $child->id],
            'fixed_recurrence_ids' => [$series],
            'liquid_account_ids' => [$this->bank->id],
        ];
        self::assertSame([], $service->read($this->project, $reader)['targets']);
        self::assertDatabaseCount('statistics_preferences', 0);
        $service->save($this->project, $reader, $settings);
        self::assertEquals($settings + ['automatic_liquidity' => false], $service->read($this->project, $reader));
        self::assertSame([], $service->read($this->project, $this->owner)['targets']);
        $service->save($this->project, $this->owner, $settings);
        self::assertSame([], $service->read($other, $this->owner)['targets']);
        $settings['targets'] = ['budget_used' => ['direction' => 'max', 'value' => 10000]];
        $service->save($this->project, $reader, $settings);
        self::assertEquals($settings['targets'], $service->read($this->project, $reader)['targets']);
        self::assertDatabaseCount('statistics_preferences', 2);
        $service->save($this->project, $reader, StatisticsPreferences::DEFAULTS);
        self::assertSame([], $service->read($this->project, $reader)['targets']);
        self::assertSame(1250, $service->read($this->project, $this->owner)['targets']['savings_rate']['value']);
        self::assertDatabaseCount('statistics_preferences', 1);
        self::assertSame($movement->getRawOriginal(), $movement->fresh()->getRawOriginal());
    }

    public function test_liquidity_tracks_eligible_accounts_and_distinguishes_none_from_automatic(): void
    {
        $service = new StatisticsPreferences;
        $read = fn () => $service->read($this->project, $this->owner);
        $cash = $this->account();
        $this->account('Tarjeta', 'credit_card');
        $this->account('Cartera', 'external_investment');
        self::assertTrue($read()['automatic_liquidity']);
        self::assertSame([$this->bank->id, $cash->id], $read()['liquid_account_ids']);
        $service->save($this->project, $this->owner, ['liquid_account_ids' => []] + StatisticsPreferences::DEFAULTS);
        self::assertFalse($read()['automatic_liquidity']);
        self::assertSame([], $read()['liquid_account_ids']);
        $service->save($this->project, $this->owner, ['liquid_account_ids' => [$cash->id]] + StatisticsPreferences::DEFAULTS);
        $savings = $this->account('Ahorro', 'savings');
        self::assertSame([$cash->id], $read()['liquid_account_ids']);
        $cash->update(['archived_at' => now()]);
        self::assertSame([], $read()['liquid_account_ids']);
        $service->save($this->project, $this->owner, StatisticsPreferences::DEFAULTS);
        self::assertSame([$this->bank->id, $savings->id], $read()['liquid_account_ids']);
    }

    public function test_cross_project_references_income_and_invalid_settings_are_rejected_atomically(): void
    {
        $service = new StatisticsPreferences;
        $other = $this->otherProject();
        $cash = $this->account();
        $cash->update(['archived_at' => now()]);
        foreach ([
            ['user_id' => $this->member('member')->id],
            ['project_id' => $other->id],
            ['fixed_category_ids' => [$other->categories()->where('type', 'expense')->firstOrFail()->id]],
            ['fixed_category_ids' => [$this->project->categories()->where('type', 'income')->firstOrFail()->id]],
            ['fixed_recurrence_ids' => [$this->series($other)]],
            ['fixed_recurrence_ids' => [$this->series($this->project, 'income')]],
            ['liquid_account_ids' => [$other->financialAccounts()->sole()->id]],
            ['liquid_account_ids' => [$this->account('Tarjeta', 'credit_card')->id]],
            ['liquid_account_ids' => [$this->account('Cartera', 'external_investment')->id]],
            ['liquid_account_ids' => [$cash->id]],
            ['liquid_account_ids' => [$this->bank->id, $this->bank->id]],
            ['fixed_category_ids' => ''],
            ['targets' => ['unknown' => ['direction' => 'min', 'value' => 1]]],
            ['targets' => ['monthly_savings' => ['direction' => 'min', 'value' => 12.5]]],
            ['targets' => ['days_without_spending' => ['direction' => 'min', 'value' => 32]]],
            ['targets' => ['daily_expense' => ['direction' => 'max', 'value' => -1]]],
            ['targets' => ['budget_used' => ['direction' => 'other', 'value' => 2500]]],
        ] as $invalid) {
            $this->assertThrows(fn () => $service->save($this->project, $this->owner, $invalid + StatisticsPreferences::DEFAULTS),
                ValidationException::class);
        }
        self::assertDatabaseCount('statistics_preferences', 0);
    }

    public function test_current_membership_and_archive_state_are_enforced_for_all_roles(): void
    {
        $service = new StatisticsPreferences;
        $month = StatisticsMonth::through(CarbonImmutable::now());
        $report = fn (User $user) => $this->reports->statistics($this->project, $user, $month);
        foreach (['reader', 'member', 'administrator'] as $role) {
            $user = $this->member($role);
            $service->save($this->project, $user, ['liquid_account_ids' => []] + StatisticsPreferences::DEFAULTS);
            self::assertSame(0, $report($user)['expense_cents']);
            $this->project->memberships()->where('user_id', $user->id)->update(['removed_at' => now()]);
            $this->assertThrows(fn () => $service->read($this->project, $user), AuthorizationException::class);
            $this->assertThrows(fn () => $service->save($this->project, $user, StatisticsPreferences::DEFAULTS), AuthorizationException::class);
            $this->assertThrows(fn () => $report($user), AuthorizationException::class);
        }
        $this->project->fresh()->update(['archived_at' => now()]);
        self::assertSame([], $service->read($this->project, $this->owner)['targets']);
        self::assertSame(0, $report($this->owner)['expense_cents']);
        $this->assertThrows(fn () => $service->save($this->project, $this->owner, StatisticsPreferences::DEFAULTS), ValidationException::class);
    }

    public function test_membership_key_and_rollback_protect_saved_preferences(): void
    {
        $stranger = User::factory()->create();
        $this->assertThrows(fn () => DB::table('statistics_preferences')->insert([
            'project_id' => $this->project->id, 'user_id' => $stranger->id, 'targets' => '[]',
            'fixed_category_ids' => '[]', 'fixed_recurrence_ids' => '[]',
        ]), QueryException::class);

        (new StatisticsPreferences)->save($this->project, $this->owner, ['liquid_account_ids' => []] + StatisticsPreferences::DEFAULTS);
        $migration = require database_path('migrations/2026_12_20_000200_create_statistics_preferences_table.php');
        $this->assertThrows(fn () => $migration->down(), RuntimeException::class);
        self::assertDatabaseCount('statistics_preferences', 1);
    }
}
