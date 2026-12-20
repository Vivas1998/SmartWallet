<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\BudgetFundLedger;
use App\Actions\Projects\CreateProject;
use App\Enums\FundEntryKind;
use App\Models\BudgetFund;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class BudgetFundManagementTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function data(array $changes = []): array
    {
        return $changes + [
            'name' => 'Seguro del coche', 'color' => '#147d68', 'icon' => 'car', 'category_id' => $this->category->id,
            'target' => '480,00', 'opening' => '40', 'start_month' => '2026-02', 'due_on' => '2026-12-15',
            'frequency' => '12', 'auto_renew' => '1',
        ];
    }

    private function makeFund(array $changes = []): BudgetFund
    {
        $this->post(route('budgets.funds.store', $this->project), $this->data($changes))
            ->assertSessionHasNoErrors()->assertRedirect();

        return $this->project->budgetFunds()->latest('id')->firstOrFail();
    }

    private function anotherProject(): Project
    {
        return app(CreateProject::class)->handle($this->owner, [
            'name' => 'Otro', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '100', 'initial_balance_date' => '2026-02-01', 'monthly_budget' => '1000',
        ]);
    }

    public function test_tabs_keep_the_consulted_month_and_funds_are_project_wide(): void
    {
        $period = [$this->project, 'month' => '2025-11'];
        foreach (['budgets.index', 'budgets.closure', 'budgets.funds.index', 'budgets.funds.create'] as $name) {
            $this->get(route($name, $period))->assertOk()->assertSee('Secciones de presupuesto')
                ->assertSee(route('budgets.index', $period))->assertSee(route('budgets.closure', $period))
                ->assertSee(route('budgets.funds.index', $period))->assertSee('Eventos y viajes');
        }
        $this->post(route('budgets.funds.store', $period), $this->data())->assertRedirect(route('budgets.funds.index', $period));
        $fund = $this->project->budgetFunds()->sole();
        $cycle = $fund->cycles()->sole();
        self::assertSame(48000, $cycle->target_cents);
        self::assertSame(4000, $cycle->opening_cents);
        self::assertNull($cycle->monthly_cents);
        self::assertTrue($fund->auto_renew);
        self::assertSame(12, $fund->interval_months);
        $response = $this->get(route('budgets.funds.index', $period))->assertOk()
            ->assertSee('Seguro del coche')->assertSee('440,00 €')->assertSee('40,00 €')->assertDontSee('Eliminar fondo');
        self::assertSame(4000, $response->viewData('cards')->first()['quota']);
        $this->assertDatabaseCount('movements', 0);
        $this->assertDatabaseCount('budget_fund_entries', 0);
        $this->assertDatabaseCount('account_entries', 0);
        self::assertSame(200000, $this->bank->currentBalanceCents());
        $this->assertDatabaseHas('audit_logs', ['subject_type' => 'budget_fund', 'subject_id' => $fund->id, 'action' => 'created']);
    }

    public function test_edit_one_cycle_and_archive_restore_without_losing_its_history(): void
    {
        $fund = $this->makeFund();
        $cycle = $fund->cycles()->sole();
        $params = [$this->project, $fund];
        $this->get(route('budgets.funds.edit', $params))->assertOk()->assertSee('40,00');
        $this->patch(route('budgets.funds.update', $params), $this->data([
            'cycle_id' => $cycle->id, 'frequency' => 'custom', 'interval_months' => 5, 'monthly' => '10.05',
            'name' => 'Prima familiar', 'target' => '1.234,56', 'due_on' => '2027-01-31',
        ]))->assertSessionHasNoErrors();
        self::assertSame(5, $fund->refresh()->interval_months);
        self::assertSame(123456, $cycle->refresh()->target_cents);
        self::assertSame(1005, $cycle->monthly_cents);
        $this->get(route('budgets.funds.index', $this->project))->assertOk()->assertSee('Cada 5 meses')->assertSee('10,05 €');
        $this->post(route('budgets.funds.archive', $params))->assertRedirect();
        $this->get(route('budgets.funds.index', $this->project))->assertDontSee('Prima familiar')->assertSee('Ver fondos archivados');
        $this->get(route('budgets.funds.index', [$this->project, 'archived' => 1]))->assertOk()->assertSee('Prima familiar')->assertSee('Restaurar');
        $this->get(route('budgets.funds.edit', $params))->assertNotFound();
        $this->patch(route('budgets.funds.update', $params), $this->data(['cycle_id' => $cycle->id]))->assertSessionHasErrors('fund');
        $this->delete(route('budgets.funds.destroy', $params))->assertForbidden();
        $this->post(route('budgets.funds.restore', $params))->assertRedirect();
        self::assertNull($fund->refresh()->archived_at);
        self::assertSame(123456, $fund->cycles()->sole()->target_cents);
        $logs = $this->project->auditLogs()->where('subject_type', 'budget_fund')->orderBy('id')->get();
        self::assertSame(['created', 'updated', 'archived', 'restored'], $logs->pluck('action')->all());
        self::assertSame(48000, $logs[1]->before_values['target_cents']);
        self::assertSame(123456, $logs[1]->after_values['target_cents']);
        $this->get(route('audit-logs.index', [$this->project, 'type' => 'budget_fund']))->assertOk()->assertSee('Fondo de presupuesto');
    }

    public function test_only_unused_funds_can_be_deleted_and_only_by_managers(): void
    {
        $admin = $this->member('administrator');
        $fund = $this->actingAs($admin)->makeFund(['opening' => '', 'frequency' => 'once', 'auto_renew' => 0]);
        self::assertNull($fund->interval_months);
        self::assertSame($admin->id, $fund->created_by_user_id);
        $this->get(route('budgets.funds.index', $this->project))->assertOk()->assertSee('Pago único')->assertSee('Eliminar fondo');
        $this->delete(route('budgets.funds.destroy', [$this->project, $fund]))->assertRedirect();
        $this->assertDatabaseCount('budget_funds', 0);
        $this->assertDatabaseCount('budget_fund_cycles', 0);
        $this->assertDatabaseHas('audit_logs', ['subject_type' => 'budget_fund', 'actor_user_id' => $admin->id, 'action' => 'purged']);
    }

    public function test_rejects_bad_amounts_dates_frequency_and_category_pairs_before_any_write(): void
    {
        $foreign = $this->anotherProject()->categories()->whereNull('parent_id')->firstOrFail();
        $child = $this->project->categories()->whereNotNull('parent_id')->where('parent_id', '!=', $this->category->id)->firstOrFail();
        $income = $this->project->categories()->where('type', 'income')->firstOrFail();
        foreach ([
            ['target' => '0'], ['target' => '-1'], ['opening' => '480,01'], ['monthly' => '0'],
            ['start_month' => '0000-01'], ['due_on' => '2026-02-29'], ['due_on' => '2026-01-31'],
            ['color' => 'red'], ['icon' => 'invalid'], ['frequency' => '2'],
            ['interval_months' => '0', 'frequency' => 'custom'], ['auto_renew' => 1, 'frequency' => 'once'],
            ['category_id' => $foreign->id], ['category_id' => $income->id], ['subcategory_id' => $child->id],
        ] as $invalid) {
            $this->postJson(route('budgets.funds.store', $this->project), $this->data($invalid))
                ->assertUnprocessable()->assertJsonValidationErrors(array_key_first($invalid));
        }
        $this->assertDatabaseCount('budget_funds', 0);
        $this->assertDatabaseCount('budget_fund_cycles', 0);
    }

    public function test_an_archived_category_can_only_be_kept_on_the_original_fund(): void
    {
        $child = $this->project->categories()->whereNotNull('parent_id')->firstOrFail();
        $selection = ['category_id' => $child->parent_id, 'subcategory_id' => $child->id];
        $fund = $this->makeFund($selection);
        $child->update(['archived_at' => now()]);
        $this->post(route('budgets.funds.store', $this->project), $this->data($selection))->assertSessionHasErrors('subcategory_id');
        $this->get(route('budgets.funds.edit', [$this->project, $fund]))->assertOk()->assertSee($child->name.' · archivada');
        $this->patch(route('budgets.funds.update', [$this->project, $fund]), $this->data($selection + [
            'cycle_id' => $fund->cycles()->sole()->id, 'name' => 'Otro nombre',
        ]))->assertSessionHasNoErrors();
        self::assertSame($child->id, $fund->refresh()->subcategory_id);
    }

    public function test_other_projects_and_foreign_cycle_ids_are_rejected_even_for_a_shared_owner(): void
    {
        $fund = $this->makeFund();
        $other = $this->anotherProject();
        $elsewhere = [$other, $fund];
        $this->get(route('budgets.funds.index', $other))->assertOk()->assertDontSee($fund->name);
        $this->get(route('budgets.funds.edit', $elsewhere))->assertNotFound();
        $this->post(route('budgets.funds.archive', $elsewhere))->assertNotFound();
        $this->delete(route('budgets.funds.destroy', $elsewhere))->assertNotFound();
        $second = $this->makeFund(['name' => 'Otro fondo']);
        $this->patch(route('budgets.funds.update', [$this->project, $fund]), $this->data([
            'cycle_id' => $second->cycles()->sole()->id, 'target' => '715',
        ]))->assertNotFound();
        self::assertSame(48000, $fund->cycles()->sole()->target_cents);
    }

    public function test_members_readers_and_archived_projects_can_only_consult_funds(): void
    {
        $fund = $this->makeFund(['opening' => 0]);
        $params = [$this->project, $fund];
        $this->actingAs(User::factory()->create())->get(route('budgets.funds.index', $this->project))->assertForbidden();
        foreach ([$this->member('member'), $this->member('reader'), $this->owner] as $user) {
            if ($user->is($this->owner)) {
                $this->project->update(['archived_at' => now()]);
            }
            $this->actingAs($user)->get(route('budgets.funds.index', $this->project))
                ->assertOk()->assertSee($fund->name)->assertDontSee('Nuevo fondo')->assertDontSee('Archivar fondo')->assertDontSee('Eliminar fondo');
            $this->get(route('budgets.funds.create', $this->project))->assertForbidden();
            $this->post(route('budgets.funds.store', $this->project), $this->data())->assertForbidden();
            $this->get(route('budgets.funds.edit', $params))->assertForbidden();
            $this->patch(route('budgets.funds.update', $params), $this->data())->assertForbidden();
            $this->post(route('budgets.funds.archive', $params))->assertForbidden();
            $this->post(route('budgets.funds.restore', $params))->assertForbidden();
            $this->delete(route('budgets.funds.destroy', $params))->assertForbidden();
        }
        self::assertNull($fund->refresh()->archived_at);
    }

    public function test_list_separates_funds_and_uses_the_latest_cycle_across_years(): void
    {
        $earlier = $this->makeFund(['opening' => '0', 'due_on' => '2026-02-28']);
        $earlier->cycles()->sole()->update(['closed_at' => now()]);
        $earlier->cycles()->create([
            'project_id' => $this->project->id, 'start_month' => '2027-01-01', 'due_on' => '2027-03-15',
            'target_cents' => 13000, 'opening_cents' => 3000,
        ]);
        $other = $this->makeFund(['name' => 'Impuestos', 'opening' => '0', 'monthly' => '520']);
        $response = $this->get(route('budgets.funds.index', $this->project))->assertOk()
            ->assertSeeInOrder(['Impuestos', 'Seguro del coche']);
        $cards = $response->viewData('cards')->keyBy('fund.id');
        self::assertSame(3334, $cards[$earlier->id]['quota']);
        self::assertSame(3000, $cards[$earlier->id]['balance']['available_cents']);
        self::assertSame(48000, $cards[$other->id]['quota']);
        self::assertSame(0, $cards[$other->id]['balance']['available_cents']);
        $this->delete(route('budgets.funds.destroy', [$this->project, $earlier]))->assertForbidden();
    }

    public function test_active_cycle_keeps_recorded_reserves_and_next_quota_uses_the_remaining_months(): void
    {
        $fund = $this->makeFund();
        $cycle = $fund->cycles()->sole();
        app(BudgetFundLedger::class)->post($this->project, $this->owner, $cycle->id, FundEntryKind::Scheduled,
            CarbonImmutable::parse('2026-02-01'), 4000, (string) Str::uuid());
        $params = [$this->project, $fund];
        $this->get(route('budgets.funds.edit', $params))->assertOk()->assertSee('readonly');
        foreach ([['opening' => 0], ['start_month' => '2026-01'], ['target' => '79,99']] as $invalid) {
            $this->patch(route('budgets.funds.update', $params), $this->data($invalid + ['cycle_id' => $cycle->id]))->assertSessionHasErrors();
        }
        $this->patch(route('budgets.funds.update', $params), $this->data(['target' => '580', 'cycle_id' => $cycle->id]))
            ->assertSessionHasNoErrors();
        $card = $this->get(route('budgets.funds.index', $this->project))->assertOk()->viewData('cards')->first();
        self::assertSame(8000, $card['balance']['available_cents']);
        self::assertSame(5000, $card['quota']);
        self::assertSame('2026-03', $card['next']->format('Y-m'));
        $this->assertDatabaseCount('budget_fund_entries', 1);
    }
}
