<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Planning\DashboardLayout;
use App\Actions\Planning\PersonalPlanning;
use App\Actions\Planning\SimulationBaseline;
use App\Actions\Projects\CreateProject;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class PersonalPlanningTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function scenario(): array
    {
        return [
            'name' => 'Nuevo sueldo', 'start_month' => '2026-03', 'duration_months' => 120,
            'changes' => [[
                'kind' => 'income', 'direction' => 'increase', 'name' => 'Subida',
                'amount_cents' => 20000, 'frequency' => 'monthly', 'start_on' => '2026-03-31',
                'end_on' => '2036-02-29',
            ]],
        ];
    }

    private function otherProject(): Project
    {
        return app(CreateProject::class)->handle($this->owner, [
            'name' => 'Casa', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '100', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '500',
        ]);
    }

    public function test_all_roles_can_save_their_own_layout_and_scenarios_without_affecting_the_project(): void
    {
        $service = new PersonalPlanning;
        $payment = $this->movement(800, '2026-02-03')->refresh();
        $budget = $this->project->monthlyBudgets()->get()->toArray();
        $audits = $this->project->auditLogs()->count();
        $default = DashboardLayout::defaults();
        self::assertCount(12, $default['blocks']);
        self::assertSame(['month', 'net_worth', 'accounts', 'movements'],
            array_column(array_filter($default['blocks'], fn ($block) => $block['visible']), 'key'));
        $layout = $default;
        $layout['blocks'][4] = ['key' => 'budget', 'visible' => true, 'width' => 'half'];
        $layout['blocks'] = array_reverse($layout['blocks']);
        $layout['indicators'] = ['investment_rate', 'budget_used'];
        $members = [$this->owner, $this->member('administrator'), $this->member('member'), $this->member('reader')];

        foreach ($members as $user) {
            self::assertSame($default, $service->layout($this->project, $user));
            self::assertCount(0, $service->scenarios($this->project, $user));
            $service->saveLayout($this->project, $user, $layout);
            self::assertEquals($layout, $service->layout($this->project, $user));
            $scenario = $service->saveScenario($this->project, $user, $this->scenario());
            self::assertSame($user->id, $scenario->user_id);
            self::assertSame('2025-08', $scenario->reference['from_month']);
            self::assertSame('2026-01', $scenario->reference['to_month']);
            $copy = $service->duplicateScenario($this->project, $user, $scenario->id, 'Plan B');
            $service->saveScenario($this->project, $user, ['changes' => [], 'duration_months' => 1] + $this->scenario(), $scenario->id);
            $pair = $service->forComparison($this->project, $user, [$copy->id, $scenario->id]);
            self::assertSame([$copy->id, $scenario->id], $pair->modelKeys());
            self::assertSame(1, $pair->last()->duration_months);
            self::assertSame([], $pair->last()->changes);
            self::assertEquals($this->scenario()['changes'], $pair->first()->changes);
            $service->deleteScenario($this->project, $user, $copy->id);
            self::assertCount(1, $service->scenarios($this->project, $user));
        }
        $this->assertDatabaseCount('financial_scenarios', 4);
        $service->saveLayout($this->project, $this->owner, $default);
        $this->assertDatabaseCount('dashboard_preferences', 3);
        self::assertSame($payment->getRawOriginal(), $payment->fresh()->getRawOriginal());
        self::assertSame(199200, $this->bank->currentBalanceCents());
        self::assertSame($budget, $this->project->monthlyBudgets()->get()->toArray());
        self::assertSame($audits, $this->project->auditLogs()->count());
        $this->assertDatabaseCount('account_entries', 1);
    }

    public function test_other_members_and_other_projects_cannot_read_or_change_a_private_scenario(): void
    {
        $service = new PersonalPlanning;
        $other = $this->otherProject();
        $reader = $this->member('reader');
        $id = $service->saveScenario($this->project, $this->owner, $this->scenario())->id;
        $layout = DashboardLayout::defaults();
        $layout['blocks'][0]['visible'] = false;
        $service->saveLayout($this->project, $this->owner, $layout);
        foreach ([[$this->project, $reader], [$other, $this->owner]] as [$project, $user]) {
            $own = $service->saveScenario($project, $user, $this->scenario());
            self::assertSame(DashboardLayout::defaults(), $service->layout($project, $user));
            self::assertSame([$own->id], $service->scenarios($project, $user)->modelKeys());
            $this->assertThrows(fn () => $service->forComparison($project, $user, [$own->id, $id]), ModelNotFoundException::class);
            $this->assertThrows(fn () => $service->saveScenario($project, $user, $this->scenario(), $id), ModelNotFoundException::class);
            $this->assertThrows(fn () => $service->duplicateScenario($project, $user, $id, 'Ajeno'), ModelNotFoundException::class);
            $this->assertThrows(fn () => $service->deleteScenario($project, $user, $id), ModelNotFoundException::class);
        }
        $this->assertDatabaseCount('financial_scenarios', 3);
        $this->assertDatabaseCount('dashboard_preferences', 1);
    }

    public function test_removal_revokes_access_immediately_and_archived_projects_are_read_only(): void
    {
        $service = new PersonalPlanning;
        $reader = $this->member('reader');
        $id = $service->saveScenario($this->project, $reader, $this->scenario())->id;
        $this->project->memberships()->where('user_id', $reader->id)->update(['removed_at' => now()]);
        foreach ([$reader, User::factory()->create()] as $user) {
            $this->assertThrows(fn () => $service->layout($this->project, $user), AuthorizationException::class);
            $this->assertThrows(fn () => $service->saveLayout($this->project, $user, DashboardLayout::defaults()), AuthorizationException::class);
            $this->assertThrows(fn () => $service->forComparison($this->project, $user, [$id]), AuthorizationException::class);
            $this->assertThrows(fn () => $service->deleteScenario($this->project, $user, $id), AuthorizationException::class);
            $this->assertThrows(fn () => app(SimulationBaseline::class)->handle($this->project, $user, CarbonImmutable::now()), AuthorizationException::class);
        }
        $this->assertThrows(fn () => $service->forComparison($this->project, $this->owner, [$id]), ModelNotFoundException::class);
        $own = $service->saveScenario($this->project, $this->owner, $this->scenario());
        $this->project->fresh()->update(['archived_at' => now()]);
        self::assertSame([$own->id], $service->scenarios($this->project, $this->owner)->modelKeys());
        $this->assertThrows(fn () => $service->saveScenario($this->project, $this->owner, $this->scenario()), AuthorizationException::class);
        $this->assertThrows(fn () => $service->saveLayout($this->project, $this->owner, DashboardLayout::defaults()), AuthorizationException::class);
        $this->assertThrows(fn () => $service->deleteScenario($this->project, $this->owner, $own->id), AuthorizationException::class);
        $this->assertDatabaseCount('financial_scenarios', 2);
    }

    public function test_only_complete_layouts_with_known_blocks_and_indicators_are_accepted(): void
    {
        $service = new PersonalPlanning;
        $defaults = DashboardLayout::defaults();
        foreach ([
            ['user_id' => 1], ['blocks' => [0 => ['key' => 'alerts']]], ['blocks' => [1 => ['key' => 'month']]],
            ['blocks' => [0 => ['width' => 'half']]], ['blocks' => [1 => ['visible' => 'false']]],
            ['indicators' => ['savings_rate', 'savings_rate']], ['indicators' => ['unknown']],
        ] as $invalid) {
            $this->assertThrows(fn () => $service->saveLayout($this->project, $this->owner,
                array_replace_recursive($defaults, $invalid)), ValidationException::class);
        }
        array_pop($defaults['blocks']);
        $this->assertThrows(fn () => $service->saveLayout($this->project, $this->owner, $defaults), ValidationException::class);
        $this->assertDatabaseCount('dashboard_preferences', 0);
    }

    public function test_three_scenarios_are_returned_in_the_requested_order_and_invalid_updates_are_atomic(): void
    {
        $service = new PersonalPlanning;
        $reader = $this->member('reader');
        $first = $service->saveScenario($this->project, $reader, $this->scenario());
        $second = $service->duplicateScenario($this->project, $reader, $first->id, 'Viaje');
        $third = $service->duplicateScenario($this->project, $reader, $first->id, 'Alquiler');
        $order = [$third->id, $first->id, $second->id];
        self::assertSame($order, $service->forComparison($this->project, $reader, $order)->modelKeys());
        $this->assertThrows(fn () => $service->saveScenario($this->project, $reader,
            ['name' => 'Otra opción', 'duration_months' => 121] + $this->scenario(), $first->id), ValidationException::class);
        self::assertSame('Nuevo sueldo', $first->fresh()->name);
        self::assertSame(120, $first->fresh()->duration_months);
    }

    public function test_invalid_parameters_dates_and_comparisons_are_rejected(): void
    {
        $service = new PersonalPlanning;
        foreach ([
            ['project_id' => 2], ['user_id' => 1], ['name' => ' '], ['duration_months' => 0],
            ['duration_months' => 121], ['duration_months' => '1'], ['start_month' => '2026-13'],
            ['reference' => ['mode' => 'history', 'from_month' => '2026-01', 'to_month' => '2026-02']],
            ['reference' => ['mode' => 'history', 'from_month' => '2026-01', 'to_month' => '2025-12']],
            ['reference' => ['mode' => 'manual', 'income_cents' => 100]],
            ['changes' => [['start_on' => '2026-02-28']]], ['changes' => [['end_on' => '2036-03-01']]],
            ['changes' => [['end_on' => '2026-03-30']]], ['changes' => [['frequency' => 'once']]],
            ['changes' => [['kind' => 'unknown']]], ['changes' => [['amount_cents' => -50]]],
            ['changes' => [['amount_cents' => 1.5]]], ['changes' => [['account_id' => 1]]],
        ] as $invalid) {
            $this->assertThrows(fn () => $service->saveScenario($this->project, $this->owner,
                array_replace_recursive($this->scenario(), $invalid)), ValidationException::class);
        }
        foreach ([[], [1, 1], [1, 2, 3, 4]] as $ids) {
            $this->assertThrows(fn () => $service->forComparison($this->project, $this->owner, $ids), ValidationException::class);
        }
        $this->assertDatabaseCount('financial_scenarios', 0);
    }

    public function test_database_checks_membership_and_prevents_rollback_with_personal_data(): void
    {
        $stranger = User::factory()->create();
        $this->assertThrows(fn () => DB::table('dashboard_preferences')->insert([
            'project_id' => $this->project->id, 'user_id' => $stranger->id, 'blocks' => '[]', 'indicators' => '[]',
        ]), QueryException::class);
        $service = new PersonalPlanning;
        $scenario = $service->saveScenario($this->project, $this->owner, $this->scenario());
        foreach (['user_id' => $stranger->id, 'start_month' => '2026-01-31', 'duration_months' => 121] as $column => $value) {
            $this->assertThrows(fn () => DB::table('financial_scenarios')->where('id', $scenario->id)
                ->update([$column => $value]), QueryException::class);
        }
        $migration = require database_path('migrations/2026_12_22_000100_create_personal_planning_tables.php');
        $this->assertThrows(fn () => $migration->down(), RuntimeException::class);
        $service->deleteScenario($this->project, $this->owner, $scenario->id);
        $layout = DashboardLayout::defaults();
        $layout['blocks'][1]['visible'] = false;
        $service->saveLayout($this->project, $this->owner, $layout);
        $this->assertThrows(fn () => $migration->down(), RuntimeException::class);
        $this->assertDatabaseCount('dashboard_preferences', 1);
    }
}
