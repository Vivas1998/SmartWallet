<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdvanceOperationKind;
use App\Enums\FinancialIndicator;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesBudgetPayments;
use Tests\TestCase;

class IndicatorDashboardTest extends TestCase
{
    use CreatesBudgetPayments;
    use RefreshDatabase;

    private function dashboard(array $params = []): TestResponse
    {
        return $this->get(route('reports.indicators', [$this->project, ...$params]));
    }

    private function save(array $input = []): TestResponse
    {
        return $this->put(route('reports.indicators.update', $this->project), $input + [
            'targets' => [], 'liquidity' => 'automatic',
        ]);
    }

    public function test_ten_monthly_indicators_use_own_amounts_and_cut_off_today(): void
    {
        $this->movement(100000, '2026-02-01', 'income');
        $this->movement(20000, '2026-02-04');
        $this->movement(3000, '2026-02-04');
        $this->movement(4000, '2026-02-10', 'refund');
        $this->advance(5000, '2026-02-11', 6000);
        $this->advance(8000, '2026-02-09');
        $this->movement(9000, '2026-02-22');
        $this->movement(7000, '2026-02-10')->update(['trashed_at' => now()]);
        $this->movement(60000, '2026-01-03');
        $this->save(['fixed_category_ids' => [(string) $this->category->id]])->assertSessionHasNoErrors();
        $page = $this->dashboard()->assertOk()->assertSee('Indicadores')->assertSee('Febrero 2026');
        $current = $page->viewData('current');
        self::assertSame(207000, $current['coverage']['liquid_cents']);
        self::assertSame([
            'savings_rate' => 8000, 'investment_rate' => 0, 'fixed_expense_share' => 10000,
            'loan_payment_rate' => 0, 'daily_expense' => 1000, 'average_purchase' => 8000,
            'months_covered' => 2070, 'days_without_spending' => 18, 'budget_used' => 2000, 'monthly_savings' => 80000,
        ], $current['values']);
        self::assertCount(6, $page->viewData('timeline'));
        foreach (FinancialIndicator::cases() as $indicator) {
            $page->assertSee($indicator->label());
        }
    }

    public function test_fixed_expenses_deduplicate_parent_child_and_series_and_match_original_refund(): void
    {
        $child = $this->project->categories()->whereNotNull('parent_id')->where('type', 'expense')->firstOrFail();
        $series = $this->project->recurrenceTemplates()->create([
            'type' => 'expense', 'amount_cents' => 1500, 'concept' => 'Serie pausada', 'paused_at' => now(),
            'financial_account_id' => $this->bank->id, 'category_id' => $child->parent_id,
            'frequency' => 'monthly', 'start_on' => '2026-01-01', 'anchor_day' => 1,
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        $payment = $this->movement(1500, '2026-02-02');
        $payment->update(['category_id' => $child->parent_id, 'subcategory_id' => $child->id, 'recurrence_template_id' => $series->id]);
        $this->movement(500, '2026-02-03', 'refund')->update(['category_id' => $child->parent_id, 'subcategory_id' => $child->id, 'original_movement_id' => $payment->id]);
        $this->movement(3000, '2026-02-07')->update(['category_id' => $child->parent_id]);
        $child->update(['archived_at' => now()]);
        $params = ['indicator' => 'fixed_expense_share', 'source' => 'fixed_cents'];
        $this->save(['fixed_category_ids' => [$child->id, $child->parent_id], 'fixed_recurrence_ids' => [$series->id]])->assertSessionHasNoErrors();
        $view = $this->dashboard($params)->assertOk()->assertSee('Serie pausada');
        self::assertSame(4000, $view->viewData('entries')->sum('amount'));
        self::assertSame(10000, $view->viewData('current')['values']['fixed_expense_share']);
        foreach ([['fixed_recurrence_ids' => [$series->id]], ['fixed_category_ids' => [$child->id]]] as $input) {
            $this->save($input)->assertSessionHasNoErrors();
            $filtered = $this->dashboard($params)->assertOk();
            self::assertSame(1000, $filtered->viewData('entries')->sum('amount'));
            self::assertSame(2500, $filtered->viewData('current')['values']['fixed_expense_share']);
        }
    }

    public function test_coverage_uses_month_end_liquidity_and_remaining_reserves_with_no_future_leakage(): void
    {
        $cycle = $this->cycle(48000);
        $event = $this->event($cycle);
        $payment = $this->pay($event, $cycle, ['amount' => '520', 'occurred_on' => '2026-01-15']);
        $this->post(route('movements.refund.store', [$this->project, $payment]), [
            'amount' => '50', 'occurred_on' => '2026-02-15', 'concept' => 'Devolución parcial',
        ])->assertSessionHasNoErrors();
        $this->movement(6000, '2025-12-20');
        $cash = $this->account('Caja', 'cash', '2026-02-10');
        $this->account('Tarjeta', 'credit_card');
        $this->account('Futura', 'cash', '2026-02-24');
        $this->movement(3000, '2026-02-25');
        $query = ['indicator' => 'months_covered'];
        $page = $this->dashboard($query)->assertOk()->assertSee('Saldo líquido')->assertSee('Caja')->assertSee('Vacaciones');
        $rows = $page->viewData('timeline');
        self::assertSame(142000, $rows['2026-01']['coverage']['liquid_cents']);
        self::assertSame(0, $rows['2026-01']['coverage']['reserved_cents']);
        self::assertSame(400, $rows['2026-01']['values']['budget_used']);
        $feb = $rows['2026-02'];
        self::assertSame(-400, $feb['values']['budget_used']);
        self::assertSame(157000, $feb['coverage']['liquid_cents']);
        self::assertSame(1000, $feb['coverage']['reserved_cents']);
        self::assertSame(156000, $feb['coverage']['free_cents']);
        self::assertSame(1614, $feb['values']['months_covered']);
        $this->save(['liquidity' => 'manual', 'liquid_account_ids' => [$cash->id]])->assertSessionHasNoErrors();
        $manual = $this->dashboard($query)->assertOk()->viewData('timeline');
        self::assertSame(9000, $manual['2026-02']['coverage']['free_cents']);
        self::assertNull($manual['2026-01']['values']['months_covered']);
        $cash->update(['archived_at' => now()]);
        $this->dashboard($query)->assertOk()->assertSee('No hay cuentas líquidas seleccionadas')
            ->assertViewHas('current', fn ($row) => $row['coverage']['free_cents'] === null);
    }

    public function test_budget_and_coverage_details_retain_the_selected_month_and_range(): void
    {
        $cycle = $this->cycle(48000);
        $this->pay($this->event($cycle), $cycle, ['amount' => '520', 'occurred_on' => '2026-01-15']);
        foreach (['budget_used' => 'consumed_cents', 'months_covered' => 'expense_cents'] as $indicator => $metric) {
            $origin = [
                'range' => 'custom', 'from_month' => '2025-12', 'to_month' => '2026-02',
                'at' => $indicator === 'budget_used' ? '2026-01' : '2026-02', 'indicator' => $indicator,
            ];
            $page = $this->dashboard($origin)->assertOk();
            $detail = route('reports.detail', [
                'project' => $this->project, 'source' => 'indicators', 'origin' => $origin, 'metric' => $metric,
                'item' => 0, 'mode' => 'custom', 'from' => '2026-01-01', 'to' => '2026-01-31',
                'reference_from' => '2025-12-01', 'reference_to' => '2025-12-31',
            ]);
            $page->assertSee($detail);
            $this->get($detail)->assertOk()->assertSee('Volver a Indicadores')
                ->assertSee(route('reports.indicators', [$this->project, ...$origin]).'#calculo')
                ->assertViewHas('values', fn ($values) => $values[0] === $page->viewData('timeline')['2026-01']['report'][$metric]);
        }
        $this->dashboard(['indicator' => 'budget_used', 'source' => 'consumed_cents'])->assertSessionHasErrors('source');
    }

    public function test_coverage_excludes_missing_months_keeps_zeroes_and_reports_deficits(): void
    {
        $this->bank->update(['initial_balance_date' => '2025-12-01', 'initial_balance_cents' => 1000]);
        $this->movement(11000, '2025-12-12');
        $page = $this->dashboard(['indicator' => 'months_covered'])->assertOk()
            ->assertSee('Estimación con 2 de 6 meses')->assertSee('08/2025, 09/2025, 10/2025, 11/2025')
            ->assertSee('déficit de 100,00 €');
        $rows = $page->viewData('timeline');
        self::assertSame(-10000, $rows['2026-02']['coverage']['free_cents']);
        self::assertSame(5500, $rows['2026-02']['coverage']['average_expense_cents']);
        self::assertSame(0, $rows['2026-02']['values']['months_covered']);
        self::assertSame(31, $rows['2026-01']['values']['days_without_spending']);
        self::assertNull($rows['2025-11']['values']['days_without_spending']);
        self::assertNull($rows['2025-12']['values']['months_covered']);
        self::assertNull($rows['2026-02']['values']['savings_rate']);
        $this->dashboard(['indicator' => 'average_purchase'])->assertOk()->assertSee('No hubo compras con parte propia.');
    }

    public function test_targets_support_spanish_decimals_zero_negative_and_removal_without_affecting_other_members(): void
    {
        $reader = $this->member('reader');
        $this->movement(2500, '2026-02-09');
        $this->actingAs($reader);
        $this->save(['targets' => [
            'monthly_savings' => ['direction' => 'min', 'value' => '-25,00'],
            'daily_expense' => ['direction' => 'max', 'value' => '1.24'],
            'days_without_spending' => ['direction' => 'min', 'value' => '0'],
            'investment_rate' => ['direction' => 'max', 'value' => '10,50'],
            'budget_used' => ['direction' => 'max', 'value' => ''],
        ], 'liquidity' => 'manual'])->assertRedirect()->assertSessionHasNoErrors();
        $page = $this->dashboard(['indicator' => 'monthly_savings'])->assertOk()->assertSee('Mín. -25,00 €')
            ->assertSee('Objetivo alcanzado')->assertSee('Fuera del objetivo')->assertSee('Sin evaluar');
        $row = $page->viewData('current');
        self::assertTrue($row['targets']['monthly_savings']);
        self::assertFalse($row['targets']['daily_expense']);
        self::assertTrue($row['targets']['days_without_spending']);
        self::assertNull($row['targets']['investment_rate']);
        self::assertArrayNotHasKey('budget_used', $row['targets']);
        self::assertFalse($page->viewData('settings')['automatic_liquidity']);
        $this->actingAs($this->owner);
        $this->dashboard()->assertOk()->assertDontSee('Mín. -25,00 €')->assertViewHas('settings', fn ($prefs) => $prefs['targets'] === []);
        $this->actingAs($reader);
        $this->save()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('statistics_preferences', 0);
    }

    public function test_periods_include_leap_years_and_cross_year_custom_ranges_without_per_month_queries(): void
    {
        $this->bank->update(['initial_balance_date' => '2023-01-01']);
        DB::enableQueryLog();
        $this->dashboard(['range' => '3'])->assertOk()->assertViewHas('timeline', fn ($rows) => $rows->count() === 3);
        $queries = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->dashboard(['range' => '12'])->assertOk()->assertViewHas('timeline', fn ($rows) => $rows->count() === 12);
        self::assertLessThanOrEqual($queries + 2, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $row = $this->dashboard(['range' => 'year', 'year' => '2024', 'at' => '2024-02'])->assertOk()->viewData('current');
        self::assertSame(29, $row['values']['days_without_spending']);
        $this->dashboard(['range' => 'year', 'year' => '2026'])->assertOk()
            ->assertViewHas('timeline', fn ($rows) => $rows->keys()->all() === ['2026-01', '2026-02']);
        $query = ['range' => 'custom', 'from_month' => '2024-12', 'to_month' => '2026-01'];
        $this->dashboard($query)->assertOk()->assertSee('Meses anteriores')->assertViewHas('earlier', '2025-01');
        $this->dashboard($query + ['at' => '2024-12'])->assertOk()->assertSee('Meses posteriores')->assertViewHas('later', '2026-01')
            ->assertViewHas('timeline', fn ($rows) => $rows->keys()->all() === ['2024-12', '2025-01']);
        $this->dashboard($query + ['at' => '2026-02'])->assertSessionHasErrors('at');
        $this->dashboard(['month' => '2026-03'])->assertSessionHasErrors('month');
        $this->dashboard(['range' => 'custom', 'from_month' => '2026-02', 'to_month' => '2026-01'])->assertSessionHasErrors('to_month');
    }

    public function test_shifted_advance_charges_affect_net_and_fixed_but_do_not_create_a_purchase_day(): void
    {
        $this->advance(4500);
        $this->record(AdvanceOperationKind::Contribution, 4500, budgetMonth: CarbonImmutable::parse('2026-02-01'), categoryId: $this->category->id);
        $this->save(['fixed_category_ids' => [$this->category->id]])->assertSessionHasNoErrors();
        $page = $this->dashboard(['indicator' => 'fixed_expense_share', 'source' => 'fixed_cents'])->assertOk()->assertSee('Imputado a 02/2026');
        $row = $page->viewData('current');
        self::assertSame(10000, $row['values']['fixed_expense_share']);
        self::assertSame(-4500, $row['values']['monthly_savings']);
        self::assertSame(20, $row['values']['days_without_spending']);
        self::assertNull($row['values']['average_purchase']);
        $this->dashboard(['indicator' => 'days_without_spending', 'source' => 'spending_days'])->assertOk()->assertSee('No hay operaciones');
    }

    public function test_invalid_selections_and_archived_or_removed_members_cannot_overwrite_preferences(): void
    {
        $reader = $this->member('reader');
        $this->actingAs($reader);
        $this->save(['targets' => ['days_without_spending' => ['direction' => 'min', 'value' => '32']]])->assertSessionHasErrors('targets.days_without_spending.value');
        $this->save(['targets' => ['daily_expense' => ['direction' => 'max', 'value' => '-10']]])->assertSessionHasErrors('targets.daily_expense.value');
        $this->save(['user_id' => $this->owner->id])->assertSessionHasErrors('user_id');
        $this->save(['liquidity' => 'manual', 'liquid_account_ids' => [999999]])->assertSessionHasErrors('liquid_account_ids');
        $this->dashboard(['source' => 'fixed_cents'])->assertSessionHasErrors('source');
        $this->project->update(['archived_at' => now()]);
        $this->dashboard()->assertOk()->assertSee('modo de lectura')->assertDontSee('Guardar mis preferencias');
        $this->save()->assertSessionHasErrors('project');
        $this->project->memberships()->where('user_id', $reader->id)->update(['removed_at' => now()]);
        $this->dashboard()->assertForbidden();
        $this->save()->assertForbidden();
        $this->actingAs(User::factory()->create());
        $this->dashboard()->assertForbidden();
        $this->assertDatabaseCount('statistics_preferences', 0);
    }
}
