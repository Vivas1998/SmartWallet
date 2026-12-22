<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class SpendingAnalysisTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function spending(array $options = []): TestResponse
    {
        return $this->get(route('reports.spending', ['project' => $this->project, ...$options]));
    }

    public function test_two_purchases_of_ten_then_three_of_fifteen_separate_frequency_and_ticket(): void
    {
        foreach ([1000, 1000] as $amount) {
            $this->movement($amount, '2026-01-03');
        }
        foreach ([1400, 1500, 1600] as $amount) {
            $this->movement($amount, '2026-02-02');
        }
        $this->movement(30000, '2026-01-14');
        $this->movement(40000, '2026-02-14');
        $this->movement(50000, '2026-02-01', 'income');
        $this->movement(60000, '2026-02-01')->update(['trashed_at' => now()]);
        $page = $this->spending(['day' => 13])->assertOk()
            ->assertSee('Análisis del gasto')->assertSee('Importe medio por compra')
            ->assertSee('01/01/2026 – 13/01/2026')->assertSee('+25,00 € · +125,0 %');
        $data = $page->viewData('analysis');
        $row = $data['categories']->sole();
        self::assertSame($data['summary']['change'], $row['change']);
        self::assertSame(300, $row['current']['count_hundredths']);
        self::assertSame(162, $row['current']['weekly_hundredths']);
        self::assertSame(1500, $row['current']['ticket_cents']);
        self::assertSame(1000, $row['baseline']['ticket_cents']);
        self::assertSame(1000, $row['effects']['frequency']);
        self::assertSame(1500, $row['effects']['ticket']);
        self::assertSame(2500, array_sum($row['effects']));
        self::assertDatabaseCount('movements', 9);
        self::assertDatabaseCount('statistics_preferences', 0);
    }

    public function test_refunds_reduce_net_expense_without_rewriting_purchase_values_or_creating_tickets(): void
    {
        $this->movement(8000, '2026-01-12');
        $this->movement(3000, '2026-02-05', 'refund');
        $data = $this->spending()->assertOk()->viewData('analysis')['summary'];
        self::assertSame(-3000, $data['current']['net_cents']);
        self::assertSame(0, $data['current']['total_purchases']);
        self::assertNull($data['current']['ticket_cents']);
        self::assertSame(8000, $data['baseline']['ticket_cents']);
        self::assertSame(-8000, $data['effects']['unpaired']);
        self::assertSame(-3000, $data['effects']['refunds']);
        self::assertSame(-11000, $data['change']['difference_cents']);
        self::assertArrayNotHasKey('ticket', $data['effects']);
    }

    public function test_only_own_amount_of_partial_advances_counts_and_completely_recoverable_expenses_are_excluded(): void
    {
        $this->advance(15000, '2026-02-01');
        $this->advance(10000, '2026-02-02', 13500);
        $data = $this->spending()->assertOk()->viewData('analysis');
        $summary = $data['summary'];
        self::assertSame(3500, $summary['current']['net_cents']);
        self::assertSame(1, $summary['current']['total_purchases']);
        self::assertSame(3500, $summary['current']['ticket_cents']);
        self::assertSame(3500, $summary['effects']['unpaired']);
        self::assertNull($summary['change']['change_basis_points']);
    }

    public function test_subcategories_and_unassigned_payments_are_counted_once_and_sorted_by_magnitude_of_change(): void
    {
        $child = $this->project->categories()->whereNotNull('parent_id')->where('type', 'expense')->firstOrFail();
        $other = $this->project->categories()->whereNull('parent_id')->where('type', 'expense')->where('id', '!=', $child->parent_id)->firstOrFail();
        $this->movement(1200, '2026-02-01')->update(['category_id' => $child->parent_id, 'subcategory_id' => $child->id]);
        $this->movement(1300, '2026-02-01')->update(['category_id' => $child->parent_id]);
        $this->movement(2800, '2026-01-02')->update(['category_id' => $other->id]);
        $child->update(['archived_at' => now()]);
        $page = $this->spending()->assertOk()->assertSee($child->name)->assertSee('Sin subcategoría');
        $rows = $page->viewData('analysis')['categories'];
        self::assertSame([$other->id, $child->parent_id], $rows->pluck('category_id')->all());
        self::assertSame(-2800, $rows[0]['change']['difference_cents']);
        self::assertSame(2500, $rows[1]['current']['net_cents']);
        self::assertSame(1250, $rows[1]['current']['ticket_cents']);
        self::assertSame(2500, $rows[1]['subcategories']->sum('current.net_cents'));
        self::assertSame(2, $rows[1]['subcategories']->sum('current.total_purchases'));
    }

    public function test_three_month_reference_weights_by_purchases_and_includes_a_known_zero_month(): void
    {
        $this->movement(9000, '2026-01-02');
        foreach (range(1, 3) as $day) {
            $this->movement(1000, '2025-12-0'.$day);
        }
        $this->movement(3500, '2026-02-01');
        $this->movement(3500, '2026-02-02');
        $data = $this->spending(['mode' => 'average_3', 'day' => 14])->assertOk()->viewData('analysis');
        $summary = $data['summary'];
        self::assertSame(3, $data['periods']);
        self::assertSame(133, $summary['baseline']['count_hundredths']);
        self::assertSame(4000, $summary['baseline']['net_cents']);
        self::assertSame(3000, $summary['baseline']['ticket_cents']);
        self::assertSame(2000, $summary['effects']['frequency']);
        self::assertSame(1000, $summary['effects']['ticket']);
        self::assertSame(3000, $summary['change']['difference_cents']);
    }

    public function test_missing_reference_is_not_a_zero_and_a_partial_average_skips_missing_months(): void
    {
        $this->bank->update(['initial_balance_date' => '2026-02-01']);
        $this->movement(6000, '2026-02-03');
        $page = $this->spending(['mode' => 'average_6'])->assertOk()->assertSee('Sin histórico para comparar');
        $summary = $page->viewData('analysis')['summary'];
        self::assertNull($summary['baseline']['net_cents']);
        self::assertNull($summary['change']['difference_cents']);
        self::assertSame([], $summary['effects']);
        $this->movement(2500, '2025-12-01');
        $data = $this->spending(['mode' => 'average_6'])->assertOk()->viewData('analysis');
        self::assertSame(2, $data['periods']);
        self::assertSame(1250, $data['summary']['baseline']['net_cents']);
        self::assertSame(2500, $data['summary']['baseline']['ticket_cents']);
    }

    public function test_different_custom_dates_normalize_weekly_counts_and_preserve_project_filters_between_tabs(): void
    {
        $this->movement(1000, '2026-02-04');
        $this->movement(2000, '2025-12-31');
        $this->movement(3000, '2026-01-03');
        $this->movement(4000, '2026-02-04', account: $this->account());
        $params = [
            'mode' => 'custom', 'from' => '2026-02-01', 'to' => '2026-02-07',
            'reference_from' => '2025-12-25', 'reference_to' => '2026-01-07', 'account' => $this->bank->id,
        ];
        $page = $this->spending($params)->assertOk()->assertSee('distinta duración');
        $data = $page->viewData('analysis')['summary'];
        self::assertSame(100, $data['current']['weekly_hundredths']);
        self::assertSame(100, $data['baseline']['weekly_hundredths']);
        self::assertSame(1000, $data['current']['purchase_cents']);
        $query = $page->viewData('periodQuery');
        $page->assertSee(route('reports.compare', [$this->project, ...$query]));
        $this->get(route('reports.compare', [$this->project, ...$query]))->assertOk()
            ->assertSee(route('reports.spending', [$this->project, ...$query]));
    }

    public function test_complete_periods_support_multiple_comparisons_and_exclude_future_movements(): void
    {
        $this->movement(1000, '2025-12-03');
        $this->movement(2000, '2026-01-04');
        $this->movement(3000, '2026-02-05');
        $this->movement(8000, '2026-02-22');
        $months = ['mode' => 'months', 'periods' => ['2025-12', '2026-01', '2026-02']];
        $page = $this->spending($months)->assertOk();
        self::assertSame(1000, $page->viewData('analysis')['summary']['change']['difference_cents']);
        $focused = $this->spending($months + ['focus' => 2])->assertOk();
        self::assertSame(2000, $focused->viewData('analysis')['summary']['change']['difference_cents']);
        $years = $this->spending(['mode' => 'years', 'periods' => ['2025', '2026']])->assertOk();
        self::assertSame(5000, $years->viewData('analysis')['summary']['current']['net_cents']);
        $this->spending(['mode' => 'months', 'periods' => ['2026-02', '2026-03']])->assertOk()->assertSee('todavía no ha empezado');
    }

    public function test_reader_keeps_access_to_an_archived_project_until_removed_and_invalid_filters_are_rejected(): void
    {
        $reader = $this->member('reader');
        $this->project->update(['archived_at' => now()]);
        $this->actingAs($reader);
        $this->spending()->assertOk()->assertSee('No hay gastos ni devoluciones');
        $this->spending(['category' => 999999])->assertSessionHasErrors('category');
        $this->spending(['day' => 32])->assertSessionHasErrors('day');
        $this->project->memberships()->where('user_id', $reader->id)->update(['removed_at' => CarbonImmutable::now()]);
        $this->spending()->assertForbidden();
        $this->actingAs(User::factory()->create());
        $this->spending()->assertForbidden();
    }
}
