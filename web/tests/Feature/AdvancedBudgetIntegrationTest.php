<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\AdvancedBudgetBalances;
use App\Actions\Budgets\BudgetFundLedger;
use App\Actions\Movements\PersonalMovementItems;
use App\Actions\Projects\BuildProjectCardBudgetSummaries;
use App\Actions\Reports\BuildProjectMonthSummary;
use App\Enums\FundEntryKind;
use App\Enums\PersonalMovementKind as Kind;
use App\Models\BudgetFundCycle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesBudgetPayments;
use Tests\TestCase;

class AdvancedBudgetIntegrationTest extends TestCase
{
    use CreatesBudgetPayments, RefreshDatabase;

    public function test_month_cards_reports_calendar_and_closure_keep_actual_expenses_separate_from_consumption(): void
    {
        $cycle = $this->cycle(48000);
        $event = $this->event($cycle);
        $expense = $this->pay($event, $cycle, ['amount' => '520', 'occurred_on' => '2026-01-15', 'show_in_calendar' => 1]);
        $this->post(route('movements.refund.store', [$this->project, $expense]), [
            'amount' => '50', 'occurred_on' => '2026-02-15', 'concept' => 'Devolución parcial',
        ])->assertSessionHasNoErrors();
        $month = CarbonImmutable::parse('2026-01-01', 'Europe/Madrid');
        $params = [$this->project, 'month' => '2026-01'];
        $summary = app(BuildProjectMonthSummary::class)->handle($this->project, $month);
        self::assertSame(52000, $summary['expense_cents']);
        self::assertSame(4000, $summary['consumed_cents']);
        $card = app(BuildProjectCardBudgetSummaries::class)->handle(new Collection([$this->project]), $month)[$this->project->id];
        self::assertSame(96000, $card['remaining_cents']);
        $this->get(route('projects.show', $params))->assertOk();
        $calendar = $this->get(route('calendar.index', $params))->assertOk()->assertSeeText($event->name)->viewData('summary');
        self::assertSame(52000, $calendar['actual_expense_cents']);
        self::assertSame(96000, $calendar['actual_remaining_cents']);
        $closure = $this->get(route('budgets.closure', $params))->assertOk()->viewData('summary');
        self::assertSame(96000, $closure['remaining_cents']);
        self::assertSame(-52000, $closure['balance_cents']);
        $filters = ['fund' => $cycle->fund_id, 'event' => $event->id];
        $year = $this->get(route('reports.annual', [$this->project, 'year' => 2026] + $filters))->assertOk()->viewData('report');
        self::assertSame(47000, $year['expense_cents']);
        self::assertSame(0, $year['consumed_cents']);
        self::assertSame(4000, $year['months'][0]['consumed_cents']);
        self::assertSame(-4000, $year['months'][1]['consumed_cents']);
        self::assertSame(1000, $year['months'][1]['funds']['replenished_cents']);
        $range = $this->get(route('reports.compare', [$this->project, 'mode' => 'custom',
            'from' => '2026-01-16', 'to' => '2026-02-15', 'reference_from' => '2026-01-15', 'reference_to' => '2026-01-15',
        ] + $filters))->assertOk()->viewData('comparisons');
        self::assertSame([-5000, 52000], $range->pluck('expense_cents')->all());
        self::assertSame([-4000, 4000], $range->pluck('consumed_cents')->all());
        self::assertSame(0, $range[0]['funds']['covered_cents']);
        self::assertSame(1000, $range[0]['funds']['replenished_cents']);
        $summary = $this->get(route('reports.spending', [$this->project, 'mode' => 'custom',
            'from' => '2026-01-15', 'to' => '2026-02-15', 'reference_from' => '2025-12-01', 'reference_to' => '2025-12-31',
        ] + $filters))->assertOk()->viewData('analysis')['summary']['current'];
        self::assertSame(1, $summary['total_purchases']);
        self::assertSame(52000, $summary['ticket_cents']);
        self::assertSame(47000, $summary['net_cents']);
        $detail = $this->get(route('reports.detail', [$this->project, 'mode' => 'custom', 'source' => 'compare',
            'metric' => 'consumed_cents', 'item' => 0, 'from' => '2026-01-15', 'to' => '2026-02-15',
            'reference_from' => '2025-12-01', 'reference_to' => '2025-12-31',
        ] + $filters))->assertOk()->assertSee('Pago cubierto')->assertSee('Reposición');
        self::assertSame(47000, $detail->viewData('entries')->sum('amount'));
        self::assertSame(-47000, $detail->viewData('adjustments')->sum('amount'));
        self::assertSame(0, $detail->viewData('values')[0]);
        $this->get(route('reports.compare', [$this->project] + $filters))->assertOk();
    }

    public function test_reservations_consume_the_budget_only_once_and_only_with_applicable_filters(): void
    {
        $cycle = $this->cycle(0);
        $event = $this->event($cycle);
        $month = CarbonImmutable::parse('2026-02-01');
        app(BudgetFundLedger::class)->post($this->project, $this->owner, $cycle->id, FundEntryKind::Manual, $month, 4000, (string) Str::uuid());
        $this->pay($event, $cycle, ['amount' => '30']);
        $calendar = $this->get(route('calendar.index', [$this->project, 'month' => '2026-02']))->assertOk()->viewData('summary');
        self::assertSame(0, $calendar['calendar_expense_cents']);
        self::assertSame(96000, $calendar['actual_remaining_cents']);
        $report = fn (array $filters) => $this->get(route('reports.monthly', [$this->project, 'month' => '2026-02'] + $filters))
            ->assertOk()->viewData('report');
        self::assertSame(4000, $report([])['consumed_cents']);
        self::assertSame(4000, $report(['fund' => $cycle->fund_id])['consumed_cents']);
        self::assertSame(0, $report(['event' => $event->id])['consumed_cents']);
        self::assertSame(0, $report(['account' => $this->bank->id])['consumed_cents']);
        $card = app(BuildProjectCardBudgetSummaries::class)->handle(new Collection([$this->project]), $month)[$this->project->id];
        self::assertSame(3000, $card['expense_cents']);
        self::assertSame(96000, $card['remaining_cents']);
        $this->get(route('reports.monthly', [$this->project, 'event' => 99999]))->assertSessionHasErrors('event');
    }

    public function test_saved_filter_and_csv_follow_refunds_even_when_previous_refunds_are_outside_the_period(): void
    {
        $cycle = $this->cycle(48000);
        $event = $this->event($cycle);
        $payment = $this->pay($event, $cycle, ['amount' => '520', 'occurred_on' => '2026-01-12']);
        foreach (['2026-01-13' => '30', '2026-02-10' => '20'] as $date => $amount) {
            $this->post(route('movements.refund.store', [$this->project, $payment]), [
                'amount' => $amount, 'occurred_on' => $date, 'concept' => 'Devolución parcial',
            ])->assertSessionHasNoErrors();
        }
        $this->movement(500, '2026-02-11')->tags()->attach($event->tag_id);
        $filters = ['fund' => $cycle->fund_id, 'event' => $event->id];
        $this->post(route('movements.filters.store', $this->project), [
            'name' => 'Viaje', 'period' => 'last_30_days',
        ] + $filters)->assertSessionHasNoErrors();
        $filter = app(PersonalMovementItems::class)->list($this->project, $this->owner, Kind::Filter)->sole();
        $this->get(route('movements.filters.edit', [$this->project, $filter->id]))->assertOk()->assertSeeText($event->name);
        $this->get(route('movements.filters.apply', [$this->project, $filter->id]))->assertRedirect();
        $result = $this->get(route('movements.index', [$this->project, 'from' => '2026-02-01', 'to' => '2026-02-28'] + $filters))->assertOk();
        self::assertSame('Devolución parcial', $result->viewData('movements')->getCollection()->sole()->concept);
        $eventOnly = $this->get(route('movements.index', [$this->project, 'event' => $event->id, 'month' => '2026-02']))->assertOk();
        self::assertSame('Devolución parcial', $eventOnly->viewData('movements')->getCollection()->sole()->concept);
        $url = route('movements.export', [$this->project, 'scope' => 'filtered', 'from' => '2026-02-01', 'to' => '2026-02-28'] + $filters);
        $csv = $this->get($url)->assertOk()->streamedContent();
        $lines = preg_split('/\R/', trim($csv));
        self::assertCount(2, $lines);
        self::assertStringContainsString('Devuelto al fondo', $lines[0]);
        self::assertSame(['Viaje a Italia', 'Vacaciones', '12/2026', '0,00', '10,00', '', '10,00'],
            array_slice(str_getcsv($lines[1], ';', '"', ''), -7));
        $this->actingAs($this->member('reader'))->get($url)->assertForbidden();
    }

    public function test_closure_shares_a_single_remainder_between_funds_and_actual_transfers(): void
    {
        $cycle = $this->cycle(0);
        $url = route('budgets.closure.fund', $this->project);
        $page = route('budgets.closure', [$this->project, 'month' => '2026-01']);
        $request = ['month' => '2026-01', 'cycle_id' => $cycle->id, 'amount' => '600', 'request_id' => (string) Str::uuid()];
        $this->get($page)->assertOk()->assertSeeText('Reservar sobrante en un fondo');
        $this->actingAs($this->member('member'))->post($url, $request)->assertForbidden();
        $this->actingAs($this->member('administrator'))->post($url, ['month' => '2026-02'] + $request)->assertSessionHasErrors('amount');
        $this->post($url, $request)->assertSessionHasNoErrors();
        $this->post($url, $request)->assertSessionHasNoErrors();
        $this->post($url, ['request_id' => (string) Str::uuid()] + $request)->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('budget_fund_entries', 1);
        $this->assertDatabaseCount('movements', 0);
        $summary = $this->get($page)->assertOk()->assertSeeText('Ver ciclo')->viewData('summary');
        self::assertSame(60000, $summary['allocated_fund_cents']);
        self::assertSame(100000, $summary['remaining_cents']);
        self::assertSame(40000, $summary['available_to_allocate_cents']);
        $transfer = ['month' => '2026-01', 'financial_account_id' => $this->bank->id,
            'destination_account_id' => $this->account('Ahorro', 'savings')->id, 'occurred_on' => '2026-02-02'];
        $save = route('budgets.closure.store', $this->project);
        $this->post($save, ['amount' => '400,01'] + $transfer)->assertSessionHasErrors('amount');
        $this->post($save, ['amount' => '250'] + $transfer)->assertSessionHasNoErrors();
        $summary = $this->get($page)->assertOk()->viewData('summary');
        self::assertSame(85000, $summary['allocated_cents']);
        self::assertSame(15000, $summary['available_to_allocate_cents']);
        $this->post($url, ['request_id' => (string) Str::uuid(), 'amount' => '150,01'] + $request)->assertSessionHasErrors('amount');
        self::assertSame(175000, $this->bank->fresh()->currentBalanceCents());
    }

    private function renew(BudgetFundCycle $cycle): BudgetFundCycle
    {
        $cycle->update(['closed_at' => now(), 'due_on' => '2026-01-31']);

        return $cycle->fund->cycles()->create([
            'project_id' => $this->project->id, 'start_month' => '2026-02-01', 'due_on' => '2026-02-28',
            'target_cents' => 10000, 'opening_cents' => 2000,
        ]);
    }

    public function test_carry_is_paired_audited_limited_and_neutral_for_accounts_and_budgets(): void
    {
        $cycle = $this->cycle(12000);
        $next = $this->renew($cycle);
        $url = route('budgets.funds.carry', [$this->project, $cycle->fund_id]);
        $request = ['cycle_id' => $cycle->id, 'next_cycle_id' => $next->id, 'amount' => '70', 'request_id' => (string) Str::uuid()];
        $history = fn ($id) => route('budgets.funds.history', [$this->project, $cycle->fund_id, 'cycle' => $id]);
        $this->get($history($cycle->id))->assertOk()->assertSeeText('Pasar saldo al ciclo siguiente')->assertViewHas('carryLimit', 8000);
        $this->actingAs($this->member('reader'))->get($history($cycle->id))->assertOk()->assertDontSeeText('Pasar saldo al ciclo siguiente');
        $this->post($url, $request)->assertForbidden();
        $this->actingAs($this->owner)->post($url, ['amount' => '81'] + $request)->assertSessionHasErrors('amount');
        $other = $this->cycle(0, 'Otro fondo');
        $this->post($url, ['next_cycle_id' => $other->id] + $request)->assertSessionHasErrors('cycle_id');
        $this->assertDatabaseCount('budget_fund_entries', 0);
        $this->post($url, $request)->assertSessionHasNoErrors();
        $this->post($url, $request)->assertSessionHasNoErrors();
        $this->post($url, ['amount' => '5'] + $request)->assertSessionHasErrors('request_id');
        $this->assertDatabaseCount('budget_fund_entries', 2);
        $this->assertDatabaseCount('movements', 0);
        self::assertSame(2, $this->project->auditLogs()->where('subject_type', 'budget_fund_entry')->count());
        $balances = app(AdvancedBudgetBalances::class);
        self::assertSame(5000, $balances->cycle($cycle)['available_cents']);
        self::assertSame(9000, $balances->cycle($next)['available_cents']);
        self::assertSame(5000, $balances->releasable($cycle, CarbonImmutable::parse('2026-01-01')));
        self::assertSame(0, $balances->month($this->project, CarbonImmutable::parse('2026-02-01'))['spent_cents']);
        $this->get($history($next->id))->assertOk()->assertSeeText('El saldo inicial incluye 70,00 €');
        $this->get(route('budgets.funds.index', $this->project))->assertOk()->assertSee('<dt>Saldo inicial</dt><dd>90,00 €</dd>', false);
    }

    public function test_favorite_resolves_the_active_cycle_while_draft_keeps_its_original_selection(): void
    {
        $cycle = $this->cycle();
        $event = $this->event($cycle);
        $payment = $this->pay($event, $cycle, ['occurred_on' => '2026-01-15']);
        $seed = $this->get(route('movements.favorites.create', [$this->project, 'movement' => $payment->id]))->assertOk()->viewData('defaults');
        self::assertSame($cycle->fund_id, $seed['fund_id']);
        self::assertSame($event->id, $seed['event_id']);
        self::assertNotContains($event->tag_id, $seed['tag_ids']);
        $this->post(route('movements.favorites.store', $this->project), ['name' => 'Transporte'] + $seed)->assertSessionHasNoErrors();
        $favorite = $this->get(route('movements.favorites.index', $this->project))->assertOk()->assertSeeText($event->name)
            ->assertSeeText('Vacaciones')->viewData('favorites')->sole();
        $this->post(route('movements.drafts.store', $this->project), $this->data($event, $cycle, ['occurred_on' => '2026-01-16']))
            ->assertSessionHasNoErrors();
        $next = $this->renew($cycle);
        $draft = $this->get(route('movements.drafts.index', $this->project))->assertOk()->assertSeeText('Vacaciones')
            ->assertSeeText($event->name)->viewData('drafts')->sole();
        self::assertSame($cycle->id, (int) $draft->payload['fund_cycle_id']);
        $url = route('movements.create', [$this->project, 'favorite' => $favorite->id]);
        self::assertSame($next->id, $this->get($url)->assertOk()->viewData('defaults')['fund_cycle_id']);
        $cycle->fund->update(['archived_at' => now()]);
        $event->update(['finished_at' => now()]);
        $review = $this->get($url)->assertOk();
        self::assertArrayNotHasKey('fund_cycle_id', $review->viewData('defaults'));
        self::assertArrayNotHasKey('event_id', $review->viewData('defaults'));
        self::assertCount(2, $review->viewData('unavailable'));
        $this->assertDatabaseCount('movements', 1);
    }
}
