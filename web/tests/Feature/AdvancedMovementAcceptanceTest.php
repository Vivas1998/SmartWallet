<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\MonthlySpending;
use App\Actions\Movements\PersonalMovementItems;
use App\Enums\PersonalMovementKind as Kind;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class AdvancedMovementAcceptanceTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    public function test_a_favorite_can_be_resumed_as_a_draft_then_corrected_from_a_saved_search(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00', 'Europe/Madrid'));
        $cash = $this->account();
        $this->bank->update(['initial_balance_cents' => 50000]);
        $food = $this->project->categories()->whereNull('parent_id')->where('name', 'Alimentación')->sole();
        $items = app(PersonalMovementItems::class);
        $find = fn (Kind $kind) => $items->list($this->project, $this->owner, $kind)->sole();
        $this->post(route('movements.favorites.store', $this->project), [
            'name' => 'Fruta de temporada', 'type' => 'expense', 'concept' => 'Frutería',
            'financial_account_id' => $cash->id, 'paid_by_user_id' => $this->owner->id,
            'category_id' => $food->id, 'subcategory_id' => $food->children()->firstOrFail()->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $favorite = $find(Kind::Favorite);
        $defaults = $this->get(route('movements.create', [$this->project, 'favorite' => $favorite->id]))
            ->assertOk()->viewData('defaults');
        $this->post(route('movements.drafts.store', $this->project), ['occurred_on' => '2026-12-15'] + $defaults)
            ->assertSessionHasNoErrors()->assertRedirect();
        self::assertSame(10000, $cash->currentBalanceCents());
        self::assertDatabaseCount('movements', 0);

        $this->flushSession();
        $this->actingAs($this->owner);
        $draft = $find(Kind::Draft);
        $resumed = $this->get(route('movements.drafts.edit', [$this->project, $draft->id]))->assertOk()->viewData('defaults');
        $this->post(route('movements.drafts.confirm', [$this->project, $draft->id]), [
            'amount' => '8', 'revision' => $draft->revision,
        ] + $resumed)->assertSessionHasNoErrors()->assertRedirect();
        self::assertDatabaseCount('movement_drafts', 0);
        self::assertSame(9200, $cash->currentBalanceCents());
        $this->post(route('movements.store', $this->project), [
            'amount' => '12', 'concept' => 'Mercado', 'occurred_on' => '2026-12-16',
        ] + $defaults)->assertSessionHasNoErrors()->assertRedirect();
        self::assertSame(8000, $cash->currentBalanceCents());

        $this->post(route('movements.filters.store', $this->project), [
            'name' => 'Alimentación reciente', 'period' => 'last_30_days', 'category' => $food->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $filter = $find(Kind::Filter);
        $apply = route('movements.filters.apply', [$this->project, $filter->id]);
        $view = $this->followingRedirects()->get($apply)->assertOk();
        $selection = $this->requestFor($view->viewData('movements')->getCollection()->modelKeys(), $view->viewData('bulk'));
        $token = $this->preview($selection, ['financial_account_id' => $this->bank->id])->assertOk()->viewData('reviewToken');
        $this->postJson(route('movements.batch.confirm', $this->project), ['review' => $token])
            ->assertOk()->assertJson(['count' => 2, 'replayed' => false]);

        $query = ['category' => $food->id, 'from' => '2026-11-17', 'to' => '2026-12-16'];
        $export = route('movements.export', [$this->project, 'scope' => 'filtered'] + $query);
        $this->followingRedirects()->get($apply)->assertOk()->assertSee($export)->assertSee('492,00 €')->assertSee('480,00 €');
        $csv = $this->get($export)->assertOk()->streamedContent();
        self::assertSame(2, substr_count($csv, 'Banco'));
        self::assertStringNotContainsString('Efectivo', $csv);
        self::assertSame(10000, $cash->currentBalanceCents());
        self::assertSame(48000, $this->bank->currentBalanceCents());
        self::assertSame(2000, app(MonthlySpending::class)->handle($this->project, CarbonImmutable::parse('2026-12-01'))['spentCents']);
        self::assertDatabaseCount('account_entries', 2);
        self::assertEquals($favorite, $find(Kind::Favorite));
        self::assertEquals($filter, $find(Kind::Filter));
    }
}
