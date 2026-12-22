<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdvanceOperationKind;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class ReportDetailTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function detail(array $query = []): TestResponse
    {
        return $this->get(route('reports.detail', ['project' => $this->project] + $query + [
            'metric' => 'expense_cents', 'item' => 0, 'source' => 'spending',
        ]));
    }

    public function test_change_is_explained_locally_and_links_to_its_actual_payments(): void
    {
        $this->movement(1000, '2026-01-03');
        $this->movement(1000, '2026-01-03');
        $this->movement(1400, '2026-02-02');
        $this->movement(1500, '2026-02-02');
        $payment = $this->movement(1600, '2026-02-02');
        $this->movement(42000, '2026-02-15');
        $this->movement(1000, '2026-02-02', account: $this->account());
        $this->movement(1000, '2026-02-02')->update(['trashed_at' => now()]);
        $this->movement(2000, '2026-02-02', 'income');
        $params = ['day' => 13, 'account' => $this->bank->id];
        $page = $this->get(route('reports.spending', [$this->project, ...$params]))->assertOk()
            ->assertSee('El gasto neto subió 25,00 €')->assertSee('El número de compras pasó de 2 a 3')
            ->assertSee('suma 10,00 €')->assertSee('El importe medio pasó de 10,00 € a 15,00 €')->assertSee('suma 15,00 €');
        $url = route('reports.detail', ['project' => $this->project, ...$page->viewData('detailQuery'),
            'source' => 'spending', 'focus' => 0, 'metric' => 'expense_cents', 'item' => 0, 'group' => $this->category->id]);
        $page->assertSee($url);
        $detail = $this->get($url)->assertOk()->assertSee('45,00 €')->assertSee('20,00 €')
            ->assertSee(route('movements.index', [$this->project, 'month' => '2026-02', 'movement' => $payment->id]).'#movement-'.$payment->id);
        self::assertSame([4500, 2000], $detail->viewData('values')->all());
        self::assertSame([1600, 1500, 1400], $detail->viewData('entries')->pluck('amount')->map(fn ($amount) => (int) $amount)->all());
        $this->get(route('reports.spending', [$this->project, ...$detail->viewData('backQuery')]))->assertOk()
            ->assertViewHas('filters', fn ($filters) => $filters['account'] === $this->bank->id);
    }

    public function test_net_payment_refunds_and_unassigned_children_have_separate_sources(): void
    {
        $child = $this->project->categories()->whereNotNull('parent_id')->where('type', 'expense')->firstOrFail();
        $scope = ['group' => $child->parent_id, 'child' => $child->id];
        $this->advance(5000, '2026-02-03', 8000);
        $this->project->movements()->sole()->update(['category_id' => $child->parent_id, 'subcategory_id' => $child->id]);
        $this->movement(1900, '2026-02-04', 'refund')->update(['category_id' => $child->parent_id, 'subcategory_id' => $child->id]);
        $this->movement(900, '2026-02-05', 'refund')->update(['category_id' => $child->parent_id]);
        $this->advance(6000, '2026-02-02');
        $child->update(['archived_at' => now()]);
        $view = $this->detail($scope)->assertOk()->assertSee($child->name)->assertSee('Movimiento original de 80,00 €')->assertSee('-19,00 €');
        self::assertSame(1100, $view->viewData('values')[0]);
        self::assertSame(1100, $view->viewData('entries')->sum('amount'));
        foreach (['refund_cents' => 1900, 'purchase_cents' => 3000] as $metric => $amount) {
            $page = $this->detail($scope + ['metric' => $metric])->assertOk();
            self::assertSame($amount, $page->viewData('values')[0]);
            self::assertSame($amount, (int) $page->viewData('entries')->sole()->amount);
        }
        $this->detail(['group' => $child->parent_id, 'child' => 0])->assertOk()->assertSee('Sin subcategoría')
            ->assertViewHas('entries', fn ($entries) => (int) $entries->sole()->amount === -900);
    }

    public function test_imputed_contribution_has_one_reference_even_when_paid_in_another_month(): void
    {
        $this->advance(4500);
        $this->advance(7500, '2025-12-10');
        $op = $this->record(AdvanceOperationKind::Contribution, 10000, budgetMonth: CarbonImmutable::parse('2026-02-01'), categoryId: $this->category->id);
        $page = $this->detail(['metric' => 'other_cents'])->assertOk()->assertSee('Ajuste #'.$op->id)
            ->assertSee('Imputado a 02/2026')->assertSee(route('advances.show', [$this->project, $this->party, 'contribution' => $op->id]).'#contributions');
        self::assertSame(10000, (int) $page->viewData('entries')->sole()->amount);
        $this->detail(['account' => $this->bank->id])->assertOk()->assertSee('No hay operaciones');
        $this->detail(['mode' => 'custom', 'from' => '2026-02-02', 'to' => '2026-02-08', 'reference_from' => '2026-01-01', 'reference_to' => '2026-01-31'])
            ->assertOk()->assertDontSee('Ajuste #'.$op->id);
        $this->detail(['metric' => 'balance_cents', 'source' => 'compare'])->assertOk()
            ->assertViewHas('entries', fn ($entries) => (int) $entries->sole()->amount === -10000);
    }

    public function test_average_explains_the_divisor_and_ticket_and_shows_only_one_actual_month_at_a_time(): void
    {
        $this->bank->update(['initial_balance_date' => '2025-11-01']);
        $this->movement(9000, '2026-01-02');
        foreach (range(1, 3) as $day) {
            $this->movement(1000, '2025-12-0'.$day);
        }
        $this->movement(8000, '2025-12-28');
        $query = ['mode' => 'average_6', 'metric' => 'purchase_cents', 'item' => 1, 'day' => 13];
        $page = $this->detail($query + ['sample' => 1])->assertOk()
            ->assertSee('120,00 € ÷ 3 =')->assertSee('40,00 €')->assertSee('120,00 € ÷ 4 =')->assertSee('30,00 €');
        self::assertSame(3000, $page->viewData('entries')->sum('amount'));
        self::assertSame([9000, 3000, 0], $page->viewData('sampleValues')->all());
        $this->detail($query + ['sample' => 2])->assertOk()->assertSee('No hay operaciones');
        $this->detail($query + ['sample' => 3])->assertNotFound();
        foreach (['ticket_cents' => 3000, 'count_hundredths' => 133, 'weekly_hundredths' => 72] as $metric => $expected) {
            $detail = $this->detail(['metric' => $metric] + $query)->assertOk();
            self::assertSame($expected, $detail->viewData('values')[1]);
            self::assertSame(9000, $detail->viewData('entries')->sum('amount'));
        }
    }

    public function test_card_explains_the_largest_change_even_when_other_payments_mask_it(): void
    {
        $other = $this->project->categories()->whereNull('parent_id')->where('type', 'expense')
            ->where('id', '!=', $this->category->id)->firstOrFail();
        $this->movement(58000, '2026-01-03');
        $this->movement(58000, '2026-02-03');
        foreach (['2026-01-04', '2026-01-05'] as $date) {
            $this->movement(1000, $date)->update(['category_id' => $other->id]);
        }
        foreach (['2026-02-04', '2026-02-05', '2026-02-06'] as $date) {
            $this->movement(1500, $date)->update(['category_id' => $other->id]);
        }
        $this->get(route('reports.spending', $this->project))->assertOk()
            ->assertSeeInOrder(['La mayor variación se produjo en', $other->name, 'pasó de 2 a 3', 'suma 10,00 €', 'suma 15,00 €'])
            ->assertDontSee('esto suma 200,00 €');
        $this->movement(2500, '2026-02-08', 'refund');
        $this->get(route('reports.spending', $this->project))->assertOk()
            ->assertSee('El gasto neto se mantiene.')->assertSee('redujeron el gasto en 25,00 €');
    }

    public function test_yearly_detail_excludes_future_limits_from_remaining_but_keeps_them_in_the_plan(): void
    {
        $this->movement(1000, '2026-01-04');
        $params = ['source' => 'compare', 'mode' => 'years', 'periods' => ['2025', '2026'], 'item' => 1];
        $plan = $this->detail($params + ['metric' => 'budget_cents'])->assertOk();
        self::assertCount(12, $plan->viewData('limits'));
        self::assertSame(array_sum($plan->viewData('limits')), $plan->viewData('values')[1]);
        $remaining = $this->detail($params + ['metric' => 'remaining_cents'])->assertOk();
        self::assertSame(['2026-01', '2026-02'], array_keys($remaining->viewData('limits')));
        self::assertSame(array_sum($remaining->viewData('limits')) - 1000, $remaining->viewData('values')[1]);
    }

    public function test_comparison_columns_reconcile_and_the_current_month_keeps_its_own_cutoff(): void
    {
        $this->movement(7000, '2026-02-02');
        $this->movement(2000, '2026-02-06', 'refund');
        $this->movement(12000, '2026-02-09', 'income')->update(['budget_amount_cents' => 9000]);
        $this->movement(3000, '2026-02-25');
        $params = ['mode' => 'months', 'periods' => ['2025-12', '2026-01', '2026-02'], 'focus' => 2, 'item' => 2];
        $analysis = $this->detail($params)->assertOk();
        self::assertSame(5000, $analysis->viewData('entries')->sum('amount'));
        self::assertEquals(2, $analysis->viewData('backQuery')['focus']);
        $other = $this->detail(['item' => 1] + $params)->assertOk();
        self::assertSame(1, $other->viewData('backQuery')['focus']);
        self::assertSame(0, $other->viewData('change')['change']['difference_cents']);
        foreach (['expense_cents' => 8000, 'consumed_cents' => 8000, 'income_cents' => 9000, 'balance_cents' => 1000,
            'budget_cents' => 100000, 'remaining_cents' => 92000, 'investment_contribution_cents' => 0] as $metric => $value) {
            $page = $this->detail($params + ['source' => 'compare', 'metric' => $metric])->assertOk();
            self::assertSame($value, $page->viewData('values')[2], $metric);
            self::assertSame($value, array_sum($page->viewData('limits')) + ($page->viewData('entries')?->sum('amount') ?? 0), $metric);
        }
    }

    public function test_pagination_is_stable_and_preserves_filters_for_ties(): void
    {
        foreach (range(1, 21) as $number) {
            $this->movement(500, '2026-02-02')->update(['concept' => 'Pago '.str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
        }
        $this->movement(500, '2026-02-02', account: $this->account())->update(['concept' => 'Excluir']);
        $first = $this->detail(['account' => $this->bank->id, 'day' => 3])->assertOk()
            ->assertSee('Pago 21')->assertDontSee('Pago 01')->assertDontSee('Excluir')->viewData('entries');
        self::assertCount(20, $first);
        $this->get($first->nextPageUrl())->assertOk()->assertSee('Pago 01')->assertDontSee('Pago 02')->assertDontSee('Excluir');
    }

    public function test_detail_is_read_only_scoped_and_rechecks_membership_on_every_request(): void
    {
        $this->movement(1400, '2026-02-01');
        $reader = $this->member('reader');
        $this->project->update(['archived_at' => now()]);
        $this->actingAs($reader);
        $this->detail()->assertOk()->assertSee('14,00 €');
        $this->detail(['group' => 999999])->assertNotFound();
        $this->detail(['child' => 0])->assertNotFound();
        $this->detail(['account' => 999999])->assertSessionHasErrors('account');
        $this->detail(['metric' => 'unknown'])->assertSessionHasErrors('metric');
        $this->detail(['item' => 3])->assertNotFound();
        $this->detail(['mode' => 'months', 'periods' => ['2026-02', '2026-03'], 'item' => 1])->assertNotFound();
        $this->project->memberships()->where('user_id', $reader->id)->update(['removed_at' => now()]);
        $this->detail()->assertForbidden();
        $this->actingAs(User::factory()->create());
        $this->detail()->assertForbidden();
        $this->assertDatabaseCount('movements', 1);
    }
}
