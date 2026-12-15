<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Calendar\BuildMonthlyCalendar;
use App\Actions\Recurrences\GenerateDueRecurrences;
use App\Actions\Reports\BuildFinancialReport;
use App\Actions\Reports\BuildNetWorth;
use App\Models\AccountEntry;
use App\Models\AuditLog;
use App\Models\FinancialAccount;
use App\Models\Movement;
use App\Models\Project;
use App\Models\ProjectTransferSeries;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $partner;

    private Project $personal;

    private Project $home;

    private FinancialAccount $bank;

    private FinancialAccount $joint;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-01-31 12:00', 'Europe/Madrid'));
        $this->owner = User::factory()->create();
        $this->partner = User::factory()->create();
        $this->personal = $this->project('Proyecto privado', $this->owner);
        $this->home = $this->project('Hogar', $this->partner);
        $this->home->memberships()->create(['user_id' => $this->owner->id, 'role' => 'member', 'joined_at' => now(), 'added_by_user_id' => $this->partner->id]);
        $this->bank = $this->account($this->personal, 'Banco privado', 200000);
        $this->joint = $this->account($this->home, 'Cuenta común', 0);
        $this->actingAs($this->owner);
    }

    private function project(string $name, User $owner): Project
    {
        $project = Project::factory()->for($owner, 'creator')->create(['name' => $name, 'timezone' => 'Europe/Madrid']);
        $project->memberships()->create(['user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now(), 'added_by_user_id' => $owner->id]);

        return $project;
    }

    private function account(Project $project, string $name, int $balance): FinancialAccount
    {
        return $project->financialAccounts()->create(['name' => $name, 'type' => 'checking', 'initial_balance_cents' => $balance,
            'initial_balance_date' => '2026-01-01', 'created_by_user_id' => $this->owner->id]);
    }

    private function send(array $changes = [])
    {
        return $this->post(route('project-transfers.store', $this->personal), $changes + [
            'source_id' => $this->bank->id, 'target_id' => $this->joint->id,
            'amount' => '800,00', 'concept' => 'Aportación al hogar', 'start_on' => '2026-01-31',
        ]);
    }

    public function test_household_contribution_changes_both_balances_but_neither_budget(): void
    {
        $this->get(route('project-transfers.index', $this->personal))->assertOk()->assertSee('Cuenta común');
        $this->send()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(120000, $this->bank->currentBalanceCents());
        $this->assertSame(80000, $this->joint->currentBalanceCents());
        $this->assertSame(120000, app(BuildNetWorth::class)->handle($this->personal)['net_cents']);
        $this->assertSame(80000, app(BuildNetWorth::class)->handle($this->home)['net_cents']);
        foreach ([$this->personal, $this->home] as $project) {
            $report = app(BuildFinancialReport::class)->month($project, CarbonImmutable::today());
            $this->assertSame(0, $report['expense_cents']);
            $this->assertSame(0, $report['income_cents']);
            $this->assertSame(0, $report['transfer_cents']);
            $this->assertSame($report['budget_cents'], $report['remaining_cents']);
            $this->assertSame(80000, $report[$project->is($this->home) ? 'received_cents' : 'sent_cents']);
            $this->assertEmpty(app(BuildMonthlyCalendar::class)->handle($project, CarbonImmutable::today())['events']);
            $this->get(route('movements.index', $project))->assertOk()->assertSee('Ver transferencia');
            $this->get(route('reports.monthly', $project))->assertOk()->assertSee('Enviado a otros proyectos');
            $this->get(route('project-transfers.index', $project))->assertOk()->assertSee('800,00 €')->assertSee('Banco privado');
            $this->get(route('project-transfers.index', [$project, 'from' => '2026-01-01', 'to' => '2026-01-30']))->assertOk()->assertSee('No hay transferencias');
        }
    }

    public function test_private_accounts_are_hidden_and_one_sided_changes_are_blocked(): void
    {
        $this->send(['frequency' => 'monthly'])->assertSessionHasNoErrors();
        $item = $this->home->movements()->sole();
        $this->actingAs($this->partner);
        $this->get(route('movements.index', $this->home))->assertOk()
            ->assertViewHas('movementBalances', [$item->id => [$this->joint->id => 80000]])
            ->assertSeeText('Saldo 800,00 €')->assertDontSee('1.200,00 €')->assertDontSee('Banco privado');
        $this->get(route('project-transfers.index', $this->home))->assertOk()->assertSee('Aportación al hogar')->assertDontSee('Banco privado')->assertDontSee('Proyecto privado');
        $this->get(route('project-transfers.index', $this->personal))->assertForbidden();
        $this->patch(route('project-transfers.change', [$this->home, $item]), ['action' => 'trashed'])->assertForbidden();
        $this->post(route('project-transfers.store', $this->home), ['source_id' => $this->joint->id, 'target_id' => $this->bank->id, 'amount' => '10', 'concept' => 'Prueba', 'start_on' => '2026-01-31'])->assertForbidden();
        $this->delete(route('movements.destroy', [$this->home, $item]))->assertSessionHasErrors('movement');
        $this->get(route('movements.edit', [$this->home, $item]))->assertSessionHasErrors('movement');
        $this->assertSame(80000, $this->joint->currentBalanceCents());
        $this->assertStringNotContainsString('Banco privado', $this->home->auditLogs()->get()->toJson());
        $this->patch(route('project-transfers.series', [$this->home, $item->transfer_series_id]), ['action' => 'pause'])->assertSessionHasNoErrors();
        $this->patch(route('project-transfers.series', [$this->home, $item->transfer_series_id]), ['action' => 'resume'])->assertForbidden();
    }

    public function test_edits_trash_restoration_and_expiry_always_affect_both_sides(): void
    {
        $this->send(['show_in_calendar' => '1'])->assertSessionHasNoErrors();
        $item = $this->home->movements()->sole();
        $url = route('project-transfers.change', [$this->home, $item]);
        $this->patch($url, ['action' => 'updated', 'amount' => '750,15', 'concept' => 'Corregido'])->assertSessionHasNoErrors();
        $this->assertSame(124985, $this->bank->currentBalanceCents());
        $this->assertSame(75015, $this->joint->currentBalanceCents());
        $this->assertSame(2, Movement::where('concept', 'Corregido')->count());
        $this->get(route('project-transfers.index', $this->home))->assertOk()
            ->assertSee('data-confirm="¿Retirar «Corregido» de ambos proyectos?"', false)
            ->assertSee('value="trashed" formnovalidate', false);
        $this->patch($url, ['action' => 'trashed'])->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Los dos movimientos se han enviado a la papelera durante 30 días.');
        $this->assertDatabaseCount('account_entries', 0);
        $this->get(route('movements.trash', $this->personal))->assertOk()->assertSee('Restaurar en ambos proyectos');
        $this->patch($url, ['action' => 'restored'])->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Transferencia restaurada en ambos proyectos.');
        $this->assertDatabaseCount('account_entries', 2);
        $this->patch($url, ['action' => 'trashed'])->assertSessionHasNoErrors();
        $this->travel(31)->days();
        $this->patch($url, ['action' => 'restored'])->assertSessionHasErrors('movement');
        $this->artisan('smartwallet:purge-trash')->assertSuccessful();
        $events = AuditLog::where('subject_type', 'movement')->get();
        $this->assertCount(2, $events->where('action', 'purged'));
        $this->assertStringNotContainsString('Corregido', $events->toJson());
        foreach ($events->where('action', 'purged') as $event) {
            $this->assertSame(['amount_cents' => 75015], $event->before_values);
        }
        $this->assertDatabaseCount('movements', 0);
        $this->assertDatabaseCount('account_entries', 0);
    }

    public function test_month_end_recovery_calendar_and_final_date_are_consistent(): void
    {
        $this->send(['frequency' => 'monthly', 'ends_on' => '2026-03-31'])->assertSessionHasNoErrors()
            ->assertSessionHas('status_persistent', true);
        $this->get(route('project-transfers.index', $this->personal))->assertOk()
            ->assertSee('Serie creada.')->assertDontSee('data-success-notice', false);
        $series = ProjectTransferSeries::sole();
        $url = route('project-transfers.series', [$this->personal, $series]);
        $this->patch($url, ['action' => 'update', 'amount' => '810', 'concept' => 'Nueva cuota'])->assertSessionHasNoErrors();
        foreach ([$this->home, $this->personal] as $project) {
            $events = app(BuildMonthlyCalendar::class)->handle($project, CarbonImmutable::parse('2026-02-01'))['events'];
            $this->assertCount(1, $events);
            $this->assertSame('2026-02-28', $events[0]['scheduled_on']);
            $this->get(route('calendar.index', [$project, 'month' => '2026-02', 'day' => '2026-02-28']))->assertOk()->assertSee('Nueva cuota');
        }
        $this->travelTo(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Madrid'));
        $generator = app(GenerateDueRecurrences::class);
        $this->assertSame(2, $generator->handle(createRecoveryNotice: true)['generated']);
        $this->assertSame(0, $generator->handle()['generated']);
        $this->assertNull($series->fresh()->next_occurrence_on);
        $this->assertSame(242000, $this->joint->currentBalanceCents());
        foreach ([$this->home, $this->personal] as $project) {
            $this->assertSame(2, $project->recoveryNotices()->sole()->generated_count);
            $events = app(BuildMonthlyCalendar::class)->handle($project, CarbonImmutable::parse('2026-03-01'))['events'];
            $this->assertCount(1, $events);
            $this->assertSame('2026-03-31', $events[0]['effective_on']);
        }
    }

    public function test_downgrading_to_reader_blocks_both_new_transfers_and_existing_automation(): void
    {
        $this->send(['frequency' => 'daily'])->assertSessionHasNoErrors();
        $member = $this->home->activeMemberships()->where('user_id', $this->owner->id)->sole();
        $this->actingAs($this->partner)->patch(route('project-members.update', [$this->home, $member]), ['role' => 'reader'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->owner);
        $this->send()->assertForbidden();
        $this->patch(route('project-transfers.change', [$this->personal, $this->personal->movements()->sole()]), ['action' => 'trashed'])->assertForbidden();
        $this->travel(2)->days();
        app(GenerateDueRecurrences::class)->handle();
        $this->assertNotNull(ProjectTransferSeries::sole()->paused_at);
        $this->assertSame(80000, $this->joint->currentBalanceCents());
        $this->assertDatabaseCount('movements', 2);
    }

    public function test_revocation_pauses_automation_and_resuming_skips_paused_dates(): void
    {
        $this->send(['frequency' => 'daily', 'start_on' => '2026-02-01'])->assertSessionHasNoErrors();
        $series = ProjectTransferSeries::sole();
        $membership = $this->home->memberships()->where('user_id', $this->owner->id)->sole();
        $membership->update(['removed_at' => now()]);
        $this->travel(5)->days();
        app(GenerateDueRecurrences::class)->handle();
        $this->assertNotNull($series->fresh()->paused_at);
        $this->assertDatabaseCount('movements', 0);
        $membership->update(['removed_at' => null]);
        $this->patch(route('project-transfers.series', [$this->personal, $series]), ['action' => 'resume'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('movements', 2);
        $this->assertSame('2026-02-05', $this->home->movements()->sole()->occurred_on->toDateString());
    }

    public function test_rejects_invalid_dates_accounts_and_roles_and_handles_card_payments(): void
    {
        $this->send(['start_on' => '2026-02-01'])->assertSessionHasErrors('start_on');
        $this->send(['amount' => '-1'])->assertSessionHasErrors('amount');
        $this->send(['target_id' => $this->account($this->personal, 'Otra', 0)->id])->assertForbidden();
        $this->joint->update(['archived_at' => now()]);
        $this->send()->assertSessionHasErrors('start_on');
        $this->home->update(['archived_at' => now()]);
        $this->send()->assertForbidden();
        $this->assertDatabaseCount('movements', 0);
        $this->home->update(['archived_at' => null]);
        $this->joint->update(['archived_at' => null, 'type' => 'credit_card', 'initial_balance_cents' => 100000]);
        $this->send()->assertSessionHasNoErrors();
        $this->assertSame(20000, $this->joint->currentBalanceCents());
    }

    public function test_member_can_send_once_but_cannot_schedule_from_the_joint_project(): void
    {
        $data = ['source_id' => $this->joint->id, 'target_id' => $this->bank->id, 'amount' => '20,50',
            'concept' => 'Ajuste familiar', 'start_on' => '2026-01-31', 'show_in_calendar' => 1];
        $url = route('project-transfers.store', $this->home);
        $this->post($url, $data + ['frequency' => 'annual'])->assertForbidden();
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->assertSame(202050, $this->bank->currentBalanceCents());
        $this->actingAs($this->partner);
        $csv = $this->get(route('movements.export', [$this->home, 'scope' => 'all']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Transferencia enviada a otro proyecto', $csv);
        $this->assertStringNotContainsString('Banco privado', $csv);
        $this->get(route('calendar.index', [$this->home, 'month' => '2026-01', 'day' => '2026-01-31']))
            ->assertOk()->assertSee('Ajuste familiar')->assertDontSee('Proyecto privado');
    }

    public function test_backdated_series_includes_today_in_madrid_and_stops_when_account_is_archived(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-30 00:05', 'Europe/Madrid'));
        $this->send(['start_on' => '2026-03-16', 'frequency' => 'weekly'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('movements', 6);
        $this->assertSame('2026-04-06', ProjectTransferSeries::sole()->next_occurrence_on->toDateString());
        $this->joint->update(['archived_at' => now()]);
        $this->travel(8)->days();
        app(GenerateDueRecurrences::class)->handle();
        $this->assertNotNull(ProjectTransferSeries::sole()->paused_at);
        $this->assertDatabaseCount('movements', 6);
    }

    public function test_failure_on_second_entry_rolls_back_the_entire_operation(): void
    {
        AccountEntry::creating(function (AccountEntry $entry): void {
            if ($entry->project_id === $this->home->id) {
                throw new \RuntimeException('Fallo simulado en destino');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->send();
            $this->fail('Se esperaba un fallo en destino.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fallo simulado en destino', $exception->getMessage());
        }
        $this->assertDatabaseCount('movements', 0);
        $this->assertDatabaseCount('account_entries', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
