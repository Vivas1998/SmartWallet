<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\BudgetFundLedger;
use App\Actions\Movements\ProjectTransfers;
use App\Actions\Movements\RebuildMovementEntries;
use App\Actions\Projects\CreateProject;
use App\Enums\FundEntryKind;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesBudgetPayments;
use Tests\TestCase;

class StatisticsAcceptanceTest extends TestCase
{
    use CreatesBudgetPayments;
    use RefreshDatabase;

    public function test_report_landmarks_have_distinct_names_and_chart_links_lead_to_tables(): void
    {
        $this->movement(3000, '2026-01-03');
        $this->movement(4500, '2026-02-03');
        foreach (['monthly', 'annual', 'compare', 'spending', 'indicators', 'money-flow'] as $name) {
            $html = $this->get(route('reports.'.$name, $this->project))->assertOk()->getContent();
            $doc = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            self::assertCount(1, $doc->querySelectorAll('main h1'), $name);
            self::assertCount(1, $doc->querySelectorAll('[data-report-tabs] [aria-current="page"]'), $name);
            $names = [];
            foreach ($doc->querySelectorAll('main section[aria-labelledby], main [role="region"]') as $region) {
                $label = $region->getAttribute('aria-label');
                if (! $label) {
                    $ids = explode(' ', $region->getAttribute('aria-labelledby'));
                    $label = implode(' ', array_map(fn ($id) => trim($doc->getElementById($id)->textContent), $ids));
                }
                self::assertNotEmpty($label);
                self::assertNotContains($label, $names, $name);
                $names[] = $label;
            }
            if (in_array($name, ['annual', 'indicators'], true)) {
                $link = $doc->querySelector('figure figcaption a');
                $anchor = $doc->getElementById(substr($link->getAttribute('href'), 1));
                self::assertSame('0', $anchor->getAttribute('tabindex'));
                self::assertNotNull($anchor->querySelector('table tbody tr'));
            }
        }
    }

    public function test_all_six_reports_reconcile_the_same_month_with_an_advance_investment_shared_transfer_and_reserve(): void
    {
        $home = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Casa', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco compartido', 'account_type' => 'checking',
            'initial_balance' => '0', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $external = $this->account('Cartera', 'external_investment');
        $this->movement(200000, '2026-02-01', 'income');
        $this->movement(45000, '2026-02-02');
        $this->advance(5500, '2026-02-03');
        $investment = $this->project->movements()->create([
            'type' => 'investment_contribution', 'amount_cents' => 10000, 'occurred_on' => '2026-02-04',
            'concept' => 'Aportación', 'financial_account_id' => $this->bank->id, 'destination_account_id' => $external->id,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        app(RebuildMovementEntries::class)->handle($investment);
        app(ProjectTransfers::class)->post($this->bank, $home->financialAccounts()->sole(), $this->owner,
            '2026-02-05', ['amount_cents' => 80000, 'concept' => 'Aportación a casa']);
        app(BudgetFundLedger::class)->post($this->project, $this->owner, $this->cycle(0)->id, FundEntryKind::Manual,
            CarbonImmutable::parse('2026-02-01'), 4000, (string) Str::uuid());

        $initial = $this->bank->currentBalanceCents();
        $entries = DB::table('account_entries')->count();
        $pages = [];
        foreach (['monthly', 'annual', 'compare', 'spending', 'indicators', 'money-flow'] as $name) {
            $pages[$name] = $this->get(route('reports.'.$name, $this->project))
                ->assertOk()->assertDontSee('Banco compartido')->assertSee('aria-label="Tipos de informe"', false);
        }
        $current = $pages['indicators']->viewData('current');
        foreach ([
            $pages['monthly']->viewData('report'),
            $pages['annual']->viewData('report')['months']->firstWhere('key', '2026-02'),
            $pages['compare']->viewData('comparisons')->first(),
            $pages['spending']->viewData('selected'),
            $current['report'],
            $pages['money-flow']->viewData('report'),
        ] as $report) {
            self::assertSame(200000, $report['income_cents']);
            self::assertSame(45000, $report['expense_cents']);
            self::assertSame(49000, $report['consumed_cents']);
            self::assertSame(51000, $report['budget_cents'] - $report['consumed_cents']);
        }

        self::assertSame(51000, $pages['monthly']->viewData('report')['remaining_cents']);
        self::assertSame(45000, $pages['spending']->viewData('analysis')['summary']['current']['net_cents']);
        self::assertSame(155000, $current['values']['monthly_savings']);
        self::assertSame(7750, $current['values']['savings_rate']);
        self::assertSame(500, $current['values']['investment_rate']);
        self::assertSame(4900, $current['values']['budget_used']);
        $pages['money-flow']->assertViewHas('change', 59500)->assertViewHas('closing', 259500)
            ->assertViewHas('outsideBudget', 95500)->assertViewHas('balanced', true);

        $detail = $this->get(route('reports.detail', [
            $this->project, ...$pages['compare']->viewData('detailQuery'),
            'source' => 'compare', 'metric' => 'consumed_cents', 'item' => 0,
        ]))->assertOk()->assertSee('490,00 €');
        self::assertSame(49000, $detail->viewData('values')[0]);
        self::assertSame(4000, (int) $detail->viewData('adjustments')->sum('amount'));
        self::assertSame(259500, $initial);
        self::assertSame($initial, $this->bank->fresh()->currentBalanceCents());
        self::assertSame(80000, $home->financialAccounts()->sole()->currentBalanceCents());
        $this->assertDatabaseCount('account_entries', $entries);
        $this->assertDatabaseCount('statistics_preferences', 0);
    }
}
