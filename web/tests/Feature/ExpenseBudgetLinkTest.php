<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\AdvancedBudgetBalances;
use App\Actions\Budgets\BudgetFundLedger;
use App\Actions\Projects\CreateProject;
use App\Enums\FundEntryKind;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesBudgetPayments;
use Tests\TestCase;

class ExpenseBudgetLinkTest extends TestCase
{
    use CreatesBudgetPayments, RefreshDatabase;

    private function confirm(string $token): TestResponse
    {
        return $this->postJson(route('movements.batch.confirm', $this->project), ['review' => $token]);
    }

    public function test_february_tickets_for_july_count_once_and_keep_their_coverage_when_the_suggestion_changes(): void
    {
        $cycle = $this->cycle();
        $event = $this->event($cycle);
        self::assertSame($cycle->fund_id, $event->fund_id);
        $this->get(route('budgets.events.index', $this->project))->assertOk()->assertSeeText('Fondo · Vacaciones');
        $this->get(route('budgets.events.edit', [$this->project, $event]))->assertOk()->assertSee('Fondo asociado');
        $member = $this->member('member');
        $this->actingAs($member)->get(route('movements.create', $this->project))->assertOk()->assertSee('Evento o viaje')->assertSee($event->name);
        $expense = $this->pay($event, $cycle);
        $this->assertDatabaseCount('budget_movement_links', 1);
        self::assertSame($event->tag_id, $expense->tags()->sole()->id);
        self::assertSame($member->id, $expense->budgetLink->created_by_user_id);
        self::assertSame(60000, $expense->budgetLink->covered_cents);
        $balances = app(AdvancedBudgetBalances::class);
        self::assertSame(90000, $balances->event($event)['remaining_cents']);
        self::assertSame(30000, $balances->cycle($cycle)['available_cents']);
        self::assertSame(60000, $balances->cycle($cycle)['pending_cents']);
        self::assertSame(0, $balances->month($this->project, CarbonImmutable::parse('2026-02-01'))['spent_cents']);
        $this->get(route('movements.index', $this->project))->assertOk()->assertSeeText('Evento · Viaje a Italia');
        $this->assertDatabaseHas('audit_logs', [
            'subject_type' => 'movement', 'subject_id' => $expense->id, 'actor_user_id' => $member->id,
            'after_values->event_id' => $event->id, 'after_values->covered_cents' => 60000,
        ]);
        $this->actingAs($this->owner)->patch(route('budgets.events.update', [$this->project, $event]), $this->definition())->assertSessionHasNoErrors();
        self::assertNull($event->fresh()->fund_id);
        self::assertSame($cycle->id, $expense->fresh()->budgetLink->cycle_id);
        $this->assertDatabaseCount('movements', 1);
        $history = route('budgets.events.payments', [$this->project, $event]);
        $this->get($history)->assertOk()->assertSee('Añadir gasto')->assertSee('Billetes')->assertSee('600,00 € de gasto neto');
        $this->get(route('movements.create', [$this->project, 'event' => $event->id]))->assertOk()
            ->assertViewHas('defaults', fn ($defaults) => $defaults['event_id'] === $event->id);
        $this->actingAs($this->member('reader'))->get($history)->assertOk()->assertSee('Billetes')->assertDontSee('Añadir gasto');
    }

    public function test_change_event_and_unlink_each_destination_independently_preserving_other_tags(): void
    {
        $cycle = $this->cycle();
        $a = $this->event($cycle);
        $b = $this->event(null, 'Escapada');
        $other = $this->project->tags()->create(['name' => 'Tren', 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id]);
        $expense = $this->pay($a, null, ['tag_ids' => [$a->tag_id, $other->id]]);
        self::assertNull($expense->budgetLink->cycle_id);
        self::assertSame(2, $expense->tags()->count());
        $url = route('movements.update', [$this->project, $expense]);
        $tags = ['tag_ids' => [$a->tag_id, $other->id], 'event_original' => (string) $a->id];
        $this->patch($url, $this->data($b, $cycle, $tags))->assertSessionHasNoErrors();
        self::assertEqualsCanonicalizing([$other->id, $b->tag_id], $expense->tags()->pluck('tags.id')->all());
        $this->patch($url, $this->data(null, null, $tags))->assertSessionHasErrors('event_id');
        self::assertSame($cycle->id, $expense->fresh()->budgetLink->cycle_id);
        $this->patch($url, $this->data(null, $cycle, ['tag_ids' => [$other->id]]))->assertSessionHasNoErrors();
        self::assertNull($expense->fresh()->budgetLink->event_id);
        self::assertSame($other->id, $expense->tags()->sole()->id);
        $this->patch($url, $this->data($a))->assertSessionHasNoErrors();
        self::assertNull($expense->fresh()->budgetLink->cycle_id);
        self::assertSame($a->id, $expense->fresh()->budgetLink->event_id);
        $this->patch($url, $this->data(null))->assertSessionHasNoErrors();
        self::assertNull($expense->fresh()->budgetLink);
        $this->delete(route('budgets.events.destroy', [$this->project, $a]))->assertForbidden();
    }

    public function test_refund_and_trash_follow_the_original_without_duplicate_links(): void
    {
        $cycle = $this->cycle(48000);
        $event = $this->event($cycle);
        $expense = $this->pay($event, $cycle, ['amount' => '520']);
        $this->post(route('movements.refund.store', [$this->project, $expense]), [
            'amount' => '50', 'occurred_on' => '2026-02-15', 'concept' => 'Devolución parcial',
        ])->assertSessionHasNoErrors();
        $balances = app(AdvancedBudgetBalances::class);
        self::assertSame(47000, $balances->event($event)['spent_cents']);
        self::assertSame(1000, $balances->cycle($cycle)['available_cents']);
        $this->assertDatabaseCount('budget_movement_links', 1);
        $this->delete(route('movements.destroy', [$this->project, $expense->refunds()->sole()]))->assertSessionHasNoErrors();
        $this->delete(route('movements.destroy', [$this->project, $expense]))->assertSessionHasNoErrors();
        self::assertSame(0, $balances->event($event)['spent_cents']);
        $this->get(route('movements.trash', $this->project))->assertOk()->assertSeeText('Evento · Viaje a Italia');
        $this->post(route('movements.restore', [$this->project, $expense]))->assertSessionHasNoErrors();
        self::assertSame(52000, $balances->event($event)['spent_cents']);
    }

    public function test_inactive_destinations_cross_project_ids_and_an_extra_tag_fail_without_partial_changes(): void
    {
        $other = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Otro', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '2000', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $cycle = $this->cycle();
        $event = $this->event();
        $this->post(route('budgets.events.store', $other), $this->definition($cycle))->assertSessionHasErrors('fund_id');
        $this->post(route('budgets.events.store', $other), $this->definition())->assertSessionHasNoErrors();
        $foreign = $other->budgetEvents()->sole();
        $this->get(route('budgets.events.payments', [$this->project, $foreign]))->assertNotFound();
        $store = route('movements.store', $this->project);
        $this->post($store, $this->data($foreign, $cycle))->assertSessionHasErrors('event_id');
        $this->post($store, $this->data($event, null, [
            'type' => 'income', 'category_id' => $this->project->categories()->whereNull('parent_id')->where('type', 'income')->firstOrFail()->id,
        ]))->assertSessionHasErrors('event_id');
        $tags = collect(range(1, 20))->map(fn ($n) => $this->project->tags()->create([
            'name' => 'Etiqueta '.$n, 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ])->id);
        $this->post($store, $this->data($event, $cycle, ['tag_ids' => $tags->all()]))->assertSessionHasErrors('tag_ids');
        $this->assertDatabaseCount('movements', 0);
        $this->assertDatabaseCount('budget_movement_links', 0);
        self::assertNull($cycle->fund->fresh()->first_used_at);
        $expense = $this->pay($event);
        $this->post(route('budgets.events.state', [$this->project, $event]), ['operation' => 'archive'])->assertSessionHasNoErrors();
        $this->post($store, $this->data($event, null, ['amount' => '20']))->assertSessionHasErrors('event_id');
        $this->patch(route('movements.update', [$this->project, $expense]), $this->data($event))->assertSessionHasNoErrors();
        self::assertSame($event->tag_id, $expense->tags()->sole()->id);
        $this->actingAs($this->member('reader'))->post($store, $this->data($event))->assertForbidden();
    }

    public function test_draft_does_not_spend_and_rechecks_the_event_before_confirmation(): void
    {
        $event = $this->event();
        $data = $this->data($event);
        $this->post(route('movements.drafts.store', $this->project), $data)->assertSessionHasNoErrors();
        $draft = $this->get(route('movements.drafts.index', $this->project))->assertOk()->viewData('drafts')->sole();
        self::assertSame($event->id, (int) $draft->payload['event_id']);
        $params = [$this->project, $draft->id];
        $this->get(route('movements.drafts.edit', $params))->assertOk()->assertSeeText($event->name);
        $event->update(['finished_at' => now()]);
        $this->get(route('movements.drafts.edit', $params))->assertOk()->assertSeeText('Revisa el borrador');
        $this->post(route('movements.drafts.confirm', $params), $data + ['revision' => $draft->revision])->assertSessionHasErrors('event_id');
        $this->assertDatabaseCount('movements', 0);
        $event->update(['finished_at' => null]);
        $this->post(route('movements.drafts.confirm', $params), $data + ['revision' => $draft->revision])->assertSessionHasNoErrors();
        self::assertSame($event->id, $this->project->movements()->sole()->budgetLink->event_id);
    }

    public function test_batch_preview_splits_the_fund_chronologically_and_charges_the_event_exactly_once(): void
    {
        $cycle = $this->cycle(90000);
        $event = $this->event($cycle);
        $late = $this->movement(50000, '2026-02-13');
        $early = $this->movement(60000, '2026-02-02');
        $this->actingAs($this->member('member'));
        $ids = [$late->id, $early->id];
        $selection = $this->requestFor($ids);
        $this->postJson(route('movements.batch.edit', $this->project), $selection)->assertOk()
            ->assertSeeText('Fondo sugerido')->assertSeeText('Evento o viaje');
        $changes = ['event_id' => $event->id, 'fund_cycle_id' => $cycle->id];
        $preview = $this->preview($selection, $changes)->assertOk()->assertSeeText('Eventos y fondos')
            ->assertSeeText('El fondo cubre 300,00 €')->assertViewHas('changed', 2);
        $this->assertDatabaseCount('budget_movement_links', 0);
        self::assertSame(20000, $preview->viewData('budgets')['2026-02']['after']);
        self::assertSame(110000, $preview->viewData('destinations')[0]['after']);
        self::assertSame(0, $preview->viewData('destinations')[1]['after']);
        $token = $preview->viewData('reviewToken');
        $this->confirm($token)->assertOk()->assertJson(['count' => 2]);
        $this->confirm($token)->assertOk()->assertJson(['replayed' => true]);
        $this->assertDatabaseCount('budget_movement_links', 2);
        self::assertSame(60000, $early->fresh()->budgetLink->covered_cents);
        self::assertSame(30000, $late->fresh()->budgetLink->covered_cents);
        self::assertSame($event->tag_id, $early->tags()->sole()->id);
        $balances = app(AdvancedBudgetBalances::class);
        self::assertSame(110000, $balances->event($event)['spent_cents']);
        self::assertSame(20000, $balances->month($this->project, CarbonImmutable::parse('2026-02-01'))['spent_cents']);
        $this->preview($this->requestFor($ids), $changes)->assertOk()->assertViewHas('changed', 0);
        $clear = $this->preview($this->requestFor($ids), ['event_id' => 'clear'])->assertOk();
        $this->confirm($clear->viewData('reviewToken'))->assertOk();
        self::assertSame(30000, $late->fresh()->budgetLink->covered_cents);
        self::assertSame(0, $balances->event($event)['spent_cents']);
        self::assertSame(0, $early->tags()->count());
        $release = $this->preview($this->requestFor($ids), ['fund_cycle_id' => 'clear'])->assertOk();
        self::assertSame(110000, $release->viewData('budgets')['2026-02']['after']);
        $this->confirm($release->viewData('reviewToken'))->assertOk();
        $this->assertDatabaseCount('budget_movement_links', 0);
    }

    public function test_reclassifying_loose_tags_and_partial_advances_uses_only_the_personal_share(): void
    {
        $event = $this->event();
        $cycle = $this->cycle();
        $advance = $this->pay($event, $cycle, [
            'has_advance' => 1, 'advance_party_id' => $this->party->id, 'advance_amount' => '125',
        ]);
        $balances = app(AdvancedBudgetBalances::class);
        self::assertSame(47500, $advance->budgetLink->covered_cents);
        self::assertSame(47500, $balances->event($event)['spent_cents']);
        $loose = $this->movement(2750, '2026-02-02');
        $loose->tags()->attach($event->tag_id);
        $history = route('budgets.events.payments', [$this->project, $event]);
        $this->get($history)->assertOk()->assertSeeText('475,00 € de gasto neto')->assertDontSeeText('Compra');
        $page = $this->page();
        self::assertArrayHasKey($advance->id, $page['blocked']);
        $preview = $this->preview($this->requestFor([$loose->id], $page), ['event_id' => $event->id])->assertOk();
        $this->confirm($preview->viewData('reviewToken'))->assertOk();
        self::assertSame(50250, $balances->event($event)['spent_cents']);
        self::assertSame($event->tag_id, $loose->tags()->sole()->id);
        $this->get($history)->assertOk()->assertSeeText('Compra');
    }

    public function test_reassigning_a_batch_leaves_existing_coverage_and_never_uses_reserves_from_a_later_month(): void
    {
        $cycle = $this->cycle(3000);
        $source = $this->cycle(10000, 'Transporte');
        $event = $this->event($cycle);
        $fixed = $this->pay($event, $cycle, ['amount' => '20', 'occurred_on' => '2026-02-11']);
        $other = $this->pay($event, $source, ['amount' => '80', 'occurred_on' => '2026-02-12']);
        app(BudgetFundLedger::class)->post($this->project, $this->owner, $cycle->id, FundEntryKind::Manual,
            CarbonImmutable::parse('2026-02-01'), 4000, (string) Str::uuid());
        $january = $this->movement(6000, '2026-01-19');
        $ids = [$fixed->id, $other->id, $january->id];
        $selection = $this->requestFor($ids, $this->page(['from' => '2026-01-01', 'to' => '2026-02-20']));
        $preview = $this->preview($selection, ['event_id' => $event->id, 'fund_cycle_id' => $cycle->id])->assertOk();
        self::assertSame(3000, $preview->viewData('budgets')['2026-01']['after']);
        $this->confirm($preview->viewData('reviewToken'))->assertOk();
        self::assertSame(3000, $january->fresh()->budgetLink->covered_cents);
        self::assertSame(2000, $fixed->fresh()->budgetLink->covered_cents);
        self::assertSame(2000, $other->fresh()->budgetLink->covered_cents);
        $balances = app(AdvancedBudgetBalances::class);
        self::assertSame(0, $balances->cycle($cycle)['available_cents']);
        self::assertSame(10000, $balances->cycle($source)['available_cents']);
        self::assertSame(16000, $balances->event($event)['spent_cents']);
    }

    public function test_batch_rejects_mixed_selections_conflicting_tags_and_stale_reviews(): void
    {
        $cycle = $this->cycle();
        $event = $this->event($cycle);
        $row = $this->movement(5000, '2026-02-12');
        $income = $this->movement(8000, '2026-02-13', 'income');
        $mixed = $this->requestFor([$row->id, $income->id]);
        $this->preview($mixed, ['event_id' => $event->id])->assertUnprocessable();
        $this->preview($mixed, ['fund_cycle_id' => $cycle->id])->assertUnprocessable();
        $selection = $this->requestFor([$row->id]);
        $this->preview($selection, ['event_id' => $event->id, 'tags' => [$event->tag_id => 'remove']])->assertUnprocessable();
        $choice = ['event_id' => $event->id, 'fund_cycle_id' => $cycle->id];
        $first = $this->preview($selection, $choice)->assertOk()->viewData('reviewToken');
        $cycle->update(['opening_cents' => 7000]);
        $this->confirm($first)->assertConflict();
        $second = $this->preview($selection, $choice)->assertOk()->viewData('reviewToken');
        $event->update(['archived_at' => now()]);
        $this->confirm($second)->assertConflict();
        $this->assertDatabaseCount('budget_movement_links', 0);
        self::assertSame(0, $row->tags()->count());
        $event->update(['archived_at' => null]);
        $third = $this->preview($selection, $choice)->assertOk()->viewData('reviewToken');
        Project::whereKey($this->project->id)->update(['archived_at' => now()]);
        $this->confirm($third)->assertForbidden();
    }
}
