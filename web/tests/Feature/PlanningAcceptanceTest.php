<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Movements\ProjectTransfers;
use App\Actions\Movements\RebuildMovementEntries;
use App\Actions\Planning\DashboardLayout;
use App\Actions\Planning\PersonalPlanning;
use App\Actions\Projects\CreateProject;
use App\Models\FinancialScenario;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

final class PlanningAcceptanceTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function enableAllCards(): void
    {
        $layout = DashboardLayout::defaults();
        foreach ($layout['blocks'] as $index => $block) {
            $layout['blocks'][$index]['visible'] = true;
        }
        app(PersonalPlanning::class)->saveLayout($this->project, $this->owner, $layout);
    }

    public function test_dashboard_history_and_simulation_reconcile_after_a_retroactive_correction(): void
    {
        $home = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Casa', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco compartido', 'account_type' => 'checking',
            'initial_balance' => '0', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $external = $this->account('Cartera', 'external_investment');
        $external->update(['initial_balance_cents' => 0]);
        $this->movement(200000, '2026-02-01', 'income');
        $purchase = $this->movement(45000, '2026-02-02');
        $investment = $this->project->movements()->create([
            'type' => 'investment_contribution', 'amount_cents' => 10000, 'occurred_on' => '2026-02-03',
            'concept' => 'Aportación', 'financial_account_id' => $this->bank->id, 'destination_account_id' => $external->id,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        app(RebuildMovementEntries::class)->handle($investment);
        app(ProjectTransfers::class)->post($this->bank, $home->financialAccounts()->sole(), $this->owner,
            '2026-02-04', ['amount_cents' => 80000, 'concept' => 'Aportación a casa']);

        $this->enableAllCards();
        $dashboard = $this->get(route('projects.show', $this->project))->assertOk()->assertDontSee('Banco compartido');
        self::assertCount(12, $dashboard->viewData('visibleBlocks'));
        self::assertSame(45000, $dashboard->viewData('consumedCents'));
        self::assertSame(55000, $dashboard->viewData('remainingCents'));
        self::assertSame(155000, $dashboard->viewData('cards')['indicators']->first()['value']);
        self::assertSame(275000, $dashboard->viewData('worth')['net_cents']);
        self::assertSame(265000, $this->bank->fresh()->currentBalanceCents());
        self::assertSame(80000, $home->financialAccounts()->sole()->currentBalanceCents());

        $this->travelTo(CarbonImmutable::parse('2026-03-01 12:00', 'Europe/Madrid'));
        $changes = [];
        foreach (['income' => '150', 'investment' => '50', 'savings' => '100'] as $kind => $amount) {
            $changes[] = compact('kind', 'amount') + ['name' => $kind, 'direction' => 'increase', 'frequency' => 'monthly', 'start_on' => '2026-03-01'];
        }
        $entries = DB::table('account_entries')->orderBy('id')->get()->toJson();
        $this->post(route('simulator.store', $this->project), [
            'intent' => 'save', 'name' => 'Mi plan', 'start_month' => '2026-03', 'duration_months' => '12',
            'source' => 'history', 'from_month' => '2026-02', 'to_month' => '2026-02', 'changes' => $changes,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $scenario = FinancialScenario::sole();
        $history = route('net-worth.history', [$this->project, 'date' => '2026-02-28']);
        $show = route('simulator.show', [$this->project, $scenario]);
        $result = $this->get($show)->assertOk()->assertDontSee('Banco compartido')->viewData('results')->sole();
        self::assertSame(155000, $result['baseline']['monthly']['savings_cents']);
        self::assertSame(65000, $result['baseline']['monthly']['cash_change_cents']);
        self::assertSame(265000, $result['opening']['amount_cents']);
        self::assertSame(2040000, $result['total']['projected']['savings_cents']);
        self::assertSame(1165000, $result['total']['balance_cents']);
        self::assertSame(1045000, $result['total']['available_cents']);
        self::assertSame(275000, $this->get($history)->assertOk()->viewData('detail')['net_cents']);
        self::assertSame($entries, DB::table('account_entries')->orderBy('id')->get()->toJson());

        // Corregir febrero actualiza el cierre, la apertura y la media sin editar la definición guardada.
        $purchase->update(['amount_cents' => 55000]);
        app(RebuildMovementEntries::class)->handle($purchase);
        $corrected = $this->get($show)->assertOk()->viewData('results')->sole();
        self::assertSame(265000, $this->get($history)->assertOk()->viewData('detail')['net_cents']);
        self::assertSame(265000, $this->get(route('projects.show', $this->project))->assertOk()->viewData('worth')['net_cents']);
        self::assertSame(255000, $corrected['opening']['amount_cents']);
        self::assertSame(1920000, $corrected['total']['projected']['savings_cents']);
        self::assertSame(1035000, $corrected['total']['balance_cents']);
        self::assertSame(915000, $corrected['total']['available_cents']);
        self::assertSame($scenario->getAttributes(), $scenario->fresh()->getAttributes());
        self::assertSame(80000, $home->financialAccounts()->sole()->currentBalanceCents());
    }

    public function test_planning_views_have_unique_anchors_and_keyboard_access_to_both_result_tables(): void
    {
        $this->enableAllCards();
        $scenario = app(PersonalPlanning::class)->saveScenario($this->project, $this->owner, [
            'name' => 'Escenario', 'start_month' => '2026-03', 'duration_months' => 24, 'changes' => [],
        ]);
        $copy = app(PersonalPlanning::class)->duplicateScenario($this->project, $this->owner, $scenario->id, 'Otra alternativa');
        foreach ([
            'projects.show' => [], 'net-worth.history' => [], 'simulator.index' => [], 'simulator.create' => [],
            'simulator.edit' => [$scenario], 'simulator.show' => [$scenario], 'simulator.compare' => ['ids' => [$scenario->id, $copy->id]],
        ] as $route => $args) {
            $page = $this->get(route($route, [$this->project, ...$args]))->assertOk();
            $doc = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR, 'UTF-8');
            self::assertCount(1, $doc->querySelectorAll('main'), $route);
            self::assertCount(1, $doc->querySelectorAll('h1'), $route);
            $ids = [];
            foreach ($doc->querySelectorAll('[id]') as $element) {
                $ids[] = $element->id;
            }
            self::assertSame($ids, array_unique($ids), $route);
            if (in_array($route, ['simulator.show', 'simulator.compare'], true)) {
                $regions = $doc->querySelectorAll('[data-unit-table]');
                self::assertCount(2, $regions);
                foreach ($regions as $region) {
                    self::assertSame('0', $region->getAttribute('tabindex'));
                    self::assertSame('region', $region->getAttribute('role'));
                    self::assertSame($region->querySelector('caption')->id, $region->getAttribute('aria-labelledby'));
                    self::assertNotEmpty($region->querySelector('caption')->textContent);
                }
            }
        }
    }
}
