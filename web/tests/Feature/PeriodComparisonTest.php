<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Projects\CreateProject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class PeriodComparisonTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function compare(array $parameters = []): TestResponse
    {
        return $this->get(route('reports.compare', ['project' => $this->project, ...$parameters]));
    }

    public function test_default_compares_through_today_in_madrid_against_previous_month_in_the_right_direction(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-12 23:05', 'UTC'));
        $this->movement(8000, '2026-01-13');
        $this->movement(5000, '2025-12-13');
        $this->movement(24000, '2025-12-14');
        $this->movement(7000, '2026-01-14');
        $this->movement(4000, '2026-01-08')->update(['trashed_at' => now()]);
        $page = $this->compare()->assertOk()->assertViewHas('mode', 'partial')
            ->assertSee('01/01/2026 – 13/01/2026')->assertSee('01/12/2025 – 13/12/2025')
            ->assertSee('+30,00 € · +60,0 %')
            ->assertSee(route('movements.index', [$this->project, 'from' => '2025-12-01', 'to' => '2025-12-13']));
        $items = $page->viewData('comparisons');
        self::assertSame([8000, 5000], $items->pluck('expense_cents')->all());
        self::assertSame([false, true], $items->pluck('reference')->all());
        self::assertSame(100000, $items[0]['budget_cents']);
        self::assertSame(6000, $items[0]['change']['change_basis_points']);
        $this->get(route('reports.monthly', $this->project))->assertOk()
            ->assertSee('Frente a Diciembre 2025 · del 1 al 13')
            ->assertSee('+30,00 € · +60,0 %')
            ->assertSee(route('reports.compare', [$this->project, 'mode' => 'partial', 'month' => '2026-01']));
    }

    public function test_short_month_and_leap_year_use_the_same_real_day_count_with_no_month_overflow(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-31 12:00', 'Europe/Madrid'));
        $this->movement(3000, '2026-03-28');
        $this->movement(5000, '2026-03-29');
        $this->movement(4000, '2026-02-28');
        $this->compare()->assertOk()->assertSee('Del 1 al 28')->assertSee('01/02/2026 – 28/02/2026')
            ->assertSee('-10,00 € · -25,0 %')->assertSee('El corte se ha ajustado');
        $this->compare(['mode' => 'partial', 'month' => '2026-03', 'reference_month' => '2026-01', 'day' => 31])
            ->assertOk()->assertSee('Del 1 al 31')->assertSee('01/01/2026 – 31/01/2026');
        $this->compare(['mode' => 'last_year', 'month' => '2024-02', 'day' => 29])
            ->assertOk()->assertSee('01/02/2024 – 28/02/2024')->assertSee('01/02/2023 – 28/02/2023');
        $this->compare(['mode' => 'partial', 'month' => '2026-03', 'reference_month' => '2025-09', 'day' => 15])
            ->assertOk()->assertSee('01/09/2025 – 15/09/2025')->assertSee('sin base porcentual');
    }

    public function test_average_includes_known_zero_months_and_applies_cutoff_and_filters_to_categories_and_links(): void
    {
        $cash = $this->account();
        $this->movement(4000, '2026-02-12');
        $this->movement(3000, '2026-01-13');
        $this->movement(6000, '2025-12-13');
        $this->movement(50000, '2025-11-14');
        $this->movement(40000, '2025-11-01', account: $cash);
        $page = $this->compare(['mode' => 'average_3', 'day' => 13, 'account' => $this->bank->id])
            ->assertOk()->assertSee('3 de 3 meses con histórico')->assertSee('+10,00 € · +33,33 %');
        $items = $page->viewData('comparisons');
        self::assertSame([4000, 3000], $items->pluck('expense_cents')->all());
        self::assertSame([3000, 6000, 0], $page->viewData('samples')->pluck('expense_cents')->all());
        self::assertSame([
            'from' => '2026-02-01', 'to' => '2026-02-13', 'reference_from' => '2026-01-01', 'reference_to' => '2026-01-13',
        ], $page->viewData('customDates'));
        self::assertSame([4000, 3000], $page->viewData('comparisonCategories')->sole()['values']->all());
        $link = route('movements.index', [$this->project, 'from' => '2025-11-01', 'to' => '2025-11-13', 'account' => $this->bank->id]);
        $page->assertSee($link);
        $this->get($link)->assertOk()->assertViewHas('movements', fn ($list) => $list->total() === 0);
    }

    public function test_missing_history_is_excluded_from_the_six_month_mean_instead_of_being_treated_as_zero(): void
    {
        $this->bank->update(['initial_balance_date' => '2025-12-01']);
        $this->movement(15000, '2026-01-01');
        $this->movement(10000, '2026-02-01');
        $page = $this->compare(['mode' => 'average_6'])->assertOk()
            ->assertSee('Media calculada con 2 de 6 meses')->assertSee('Histórico parcial')->assertSee('75,00 €');
        self::assertSame([10000, 7500], $page->viewData('comparisons')->pluck('expense_cents')->all());
        $this->bank->update(['initial_balance_date' => '2026-02-01']);
        $this->project->movements()->where('occurred_on', '2026-01-01')->update(['trashed_at' => now()]);
        $empty = $this->compare(['mode' => 'average_6'])->assertOk()
            ->assertSee('No hay meses disponibles')->assertSee('Sin histórico para comparar')->assertDontSee('sin base porcentual');
        self::assertNull($empty->viewData('comparisons')->first()['change']['difference_cents']);
        self::assertNull($empty->viewData('reference')['expense_cents']);
    }

    public function test_average_does_not_round_each_category_or_reference_before_the_percentage(): void
    {
        $this->movement(100, '2026-02-01');
        $this->movement(100, '2026-01-01');
        $items = $this->compare(['mode' => 'average_3'])->assertOk()->viewData('comparisons');
        self::assertSame(33, $items[1]['expense_cents']);
        self::assertSame(['difference_cents' => 67, 'change_basis_points' => 20000], $items[0]['change']);
    }

    public function test_custom_ranges_include_both_endpoints_across_years_and_keep_the_whole_limit_of_each_month(): void
    {
        $this->advance(1000, '2025-12-30');
        $this->movement(7500, '2025-12-30');
        $this->movement(2000, '2025-12-31');
        $this->movement(3000, '2026-01-01');
        $this->movement(4000, '2026-01-02');
        $page = $this->compare([
            'mode' => 'custom', 'from' => '2025-12-31', 'to' => '2026-01-01',
            'reference_from' => '2026-01-02', 'reference_to' => '2026-01-02',
        ])->assertOk()->assertSee('31/12/2025 – 01/01/2026')->assertSee('distinta duración')
            ->assertSee('+10,00 € · +25,0 %');
        [$first, $second] = $page->viewData('comparisons');
        self::assertSame(200000, $first['budget_cents']);
        self::assertSame(100000, $second['budget_cents']);
        self::assertSame(1000, $first['advances']['opening']);
        self::assertSame(1000, $first['advances']['closing']);
        self::assertSame(195000, $first['remaining_cents']);
        self::assertSame(2, $first['movement_count']);
    }

    public function test_existing_months_and_years_compare_against_the_first_complete_period(): void
    {
        $this->movement(8000, '2026-01-31');
        $this->movement(3000, '2025-01-30');
        $this->compare(['periods' => ['2026-01', '2025-01']])
            ->assertOk()->assertViewHas('mode', 'months')->assertSee('-50,00 € · -62,5 %');
        $this->compare(['mode' => 'years', 'periods' => ['2025', '2026']])
            ->assertOk()->assertSee('01/01/2025 – 31/12/2025')->assertSee('+50,00 € · +166,67 %');
        $this->compare(['mode' => 'months', 'periods' => ['2026-04', '2026-01']])
            ->assertOk()->assertSee('Planificación');
    }

    public function test_dates_modes_and_filter_scope_are_validated_before_building_comparisons(): void
    {
        $custom = ['mode' => 'custom', 'from' => '2026-02-01', 'to' => '2026-02-20', 'reference_from' => '2026-01-01', 'reference_to' => '2026-01-20'];
        $other = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Otro', 'color' => '#147d68', 'icon' => 'home', 'account_name' => 'Banco',
            'account_type' => 'checking', 'initial_balance' => '0', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '500',
        ]);
        foreach ([
            [['mode' => 'unknown'], 'mode'],
            [['mode' => 'custom'], 'reference_from'],
            [['reference_to' => '2025-12-31'] + $custom, 'reference_to'],
            [['to' => '2026-02-21'] + $custom, 'to'],
            [['from' => '2026-02-30'] + $custom, 'from'],
            [['month' => '2026-03'], 'month'],
            [['day' => '32'], 'day'],
            [['day' => '0'], 'day'],
            [['reference_month' => '2026-02'], 'reference_month'],
            [['account' => $other->financialAccounts()->sole()->id], 'account'],
            [['category' => $other->categories()->firstOrFail()->id], 'category'],
            [['mode' => 'months', 'periods' => ['2026-01', '2026-01']], 'periods'],
        ] as [$options, $field]) {
            $this->compare($options)->assertSessionHasErrors($field);
        }
    }

    public function test_reader_can_compare_an_archived_project_until_membership_is_revoked(): void
    {
        $reader = $this->member('reader');
        $this->project->update(['archived_at' => now()]);
        $this->actingAs($reader);
        $this->compare(['mode' => 'last_year'])->assertOk();
        $this->project->memberships()->where('user_id', $reader->id)->update(['removed_at' => now()]);
        $this->compare(['mode' => 'last_year'])->assertForbidden();
        $this->actingAs(User::factory()->create());
        $this->compare(['mode' => 'average_6'])->assertForbidden();
    }
}
