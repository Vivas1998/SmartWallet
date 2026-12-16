<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\ResolveMonthlyBudget;
use App\Actions\Movements\RebuildMovementEntries;
use App\Actions\Projects\CreateProject;
use App\Enums\AdvanceOperationKind;
use App\Enums\CustomFieldType;
use App\Models\FinancialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class MovementBatchTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    public function test_preview_reassigns_twenty_euros_without_writes_or_creating_a_monthly_budget(): void
    {
        $cash = $this->account();
        $this->bank->update(['initial_balance_cents' => 50000]);
        $first = $this->movement(800, '2026-02-01', 'expense', $cash);
        $second = $this->movement(1200, '2026-02-02', 'expense', $cash);
        $selection = $this->requestFor([$first->id, $second->id]);
        $this->postJson(route('movements.batch.edit', $this->project), $selection)->assertOk()->assertSee('Elegir cambios');
        $audit = $this->project->auditLogs()->count();
        $budgets = $this->project->monthlyBudgets()->count();
        DB::enableQueryLog();
        $view = $this->preview($selection, ['financial_account_id' => $this->bank->id])->assertOk()
            ->assertSee('80,00 €')->assertSee('100,00 €')->assertSee('500,00 €')->assertSee('480,00 €')->assertSee('20,00 €');
        $writes = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => preg_match('/^\s*(update|insert|delete|replace)\b/i', $sql));
        DB::disableQueryLog();
        self::assertEmpty($writes->all());
        self::assertSame(2, $view->viewData('changed'));
        self::assertSame(2000, $view->viewData('budgets')['2026-02']['total']);
        self::assertSame([], $view->viewData('budgets')['2026-02']['categories']);
        self::assertSame(8000, $cash->currentBalanceCents());
        self::assertSame(50000, $this->bank->currentBalanceCents());
        self::assertSame($audit, $this->project->auditLogs()->count());
        self::assertSame($budgets, $this->project->monthlyBudgets()->count());
        self::assertDatabaseCount('account_entries', 2);
    }

    public function test_selection_is_limited_to_thirty_eligible_rows_of_the_rendered_page_and_filter(): void
    {
        $ids = [];
        for ($i = 1; $i <= 31; $i++) {
            $ids[] = $this->movement(100 + $i, '2026-02-01')->id;
        }
        $first = $this->page();
        $second = $this->page(['page' => 2]);
        self::assertSame(30, $first['count']);
        self::assertSame(1, $second['count']);
        $this->preview($this->requestFor(array_slice($ids, 1), $first), [])->assertOk()->assertViewHas('changed', 0);
        foreach ([$ids, [], [$ids[0]], [$ids[1], $ids[1]]] as $invalid) {
            $this->preview($this->requestFor($invalid, $first), [])->assertUnprocessable();
        }
        $this->preview($this->requestFor([$ids[1]], $second), [])->assertUnprocessable();
        $filtered = $this->page(['movement' => $ids[5]]);
        $this->preview($this->requestFor([$ids[4]], $filtered), [])->assertUnprocessable();
        $this->preview(['ids' => [$ids[5]], 'page_token' => 'incorrecto'], [])->assertUnprocessable();
        $this->preview($this->requestFor([$ids[5]], $filtered), ['amount' => 1])->assertUnprocessable();
    }

    public function test_reclassification_clears_an_incompatible_child_and_accounts_for_category_limits_and_duplicates(): void
    {
        $food = $this->project->categories()->where('name', 'Alimentación')->whereNull('parent_id')->sole();
        $child = $food->children()->firstOrFail();
        $target = $this->project->categories()->whereNull('parent_id')->where('type', 'expense')->whereKeyNot($food->id)->firstOrFail();
        $first = $this->movement(800, '2026-02-03');
        $first->update(['category_id' => $food->id, 'subcategory_id' => $child->id, 'concept' => 'Primera']);
        $second = $this->movement(800, '2026-02-03');
        $second->update(['category_id' => $target->id, 'concept' => 'Segunda']);
        $this->movement(800, '2026-02-03')->update(['category_id' => $target->id, 'concept' => 'Otra compra']);
        $this->movement(800, '2026-02-03')->update(['category_id' => $target->id, 'trashed_at' => now()]);
        $budget = app(ResolveMonthlyBudget::class)->handle($this->project, CarbonImmutable::parse('2026-02-01'));
        $budget->limits()->create(['category_id' => $target->id, 'limit_cents' => 2000]);
        $selection = $this->requestFor([$first->id, $second->id]);
        $view = $this->preview($selection, ['category_id' => $target->id])->assertOk()
            ->assertSee('Límite superado')->assertSee('En el lote coincide con')->assertSee('Fuera del lote coincide con')
            ->assertSee('Otra compra')->assertSee('Sin cambios')->assertViewHas('changed', 1)->assertViewHas('accounts', []);
        self::assertSame(1, $view->viewData('duplicates')[$first->id]['outside']);
        $impact = $view->viewData('budgets')['2026-02'];
        self::assertSame(2400, $impact['total']);
        self::assertSame(0, $impact['categories'][$child->id]['after']);
        self::assertSame(0, $impact['categories'][$food->id]['after']);
        self::assertSame(2400, $impact['categories'][$target->id]['after']);
        self::assertSame($child->id, $first->fresh()->subcategory_id);
        $this->preview($selection, ['category_id' => $target->id, 'subcategory_id' => (string) $child->id])->assertUnprocessable();
        $this->preview($selection, ['category_id' => $food->id, 'subcategory_id' => $child->id])
            ->assertOk()->assertViewHas('changed', 1)->assertSee($child->name);
    }

    public function test_mixed_selection_only_accepts_common_accounts_members_and_fields(): void
    {
        $card = $this->account('Tarjeta privada', 'credit_card');
        $late = $this->account('Cuenta reciente', 'checking', '2026-02-05');
        $cash = $this->account();
        $member = $this->member('member');
        $expense = $this->movement(800, '2026-02-02');
        $income = $this->movement(1200, '2026-02-06', 'income');
        $income->update(['category_id' => $this->project->categories()->where('type', 'income')->whereNull('parent_id')->firstOrFail()->id]);
        $field = $this->project->customFieldDefinitions()->where('type', CustomFieldType::Boolean)->firstOrFail();
        $field->update(['applicable_movement_types' => ['expense']]);
        $selection = $this->requestFor([$expense->id, $income->id]);
        $this->postJson(route('movements.batch.edit', $this->project), $selection)->assertOk()->assertSee('gastos e ingresos')
            ->assertDontSee('changes[category_id]')->assertDontSee('Tarjeta privada')->assertDontSee('Cuenta reciente')->assertDontSee($field->name);
        foreach ([
            ['category_id' => $expense->category_id], ['subcategory_id' => 'clear'],
            ['financial_account_id' => $card->id], ['financial_account_id' => $late->id],
            ['fields' => [$field->id => ['action' => 'clear']]], ['paid_by_user_id' => User::factory()->create()->id],
        ] as $changes) {
            $this->preview($selection, $changes)->assertUnprocessable();
        }
        $this->preview($selection, ['financial_account_id' => $cash->id, 'paid_by_user_id' => $member->id])
            ->assertOk()->assertSee($member->name)->assertSee('104,00 €')->assertViewHas('changed', 2);
        $this->preview($this->requestFor([$expense->id]), ['financial_account_id' => $card->id])
            ->assertOk()->assertSee('Deuda de tarjeta')->assertSee('108,00 €');
        $cash->update(['archived_at' => now()]);
        $this->preview($selection, ['financial_account_id' => $cash->id])->assertUnprocessable();
    }

    public function test_tags_and_typed_fields_are_changed_selectively_and_blank_does_not_mean_clear(): void
    {
        $row = $this->movement(500, '2026-02-01');
        $makeTag = fn ($name) => $this->project->tags()->create([
            'name' => $name, 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        $old = $makeTag('Antigua');
        $new = $makeTag('Nueva');
        $row->tags()->attach($old);
        $text = $this->project->customFieldDefinitions()->where('type', CustomFieldType::Text)->firstOrFail();
        $flag = $this->project->customFieldDefinitions()->where('type', CustomFieldType::Boolean)->firstOrFail();
        $date = $this->project->customFieldDefinitions()->where('type', CustomFieldType::Date)->firstOrFail();
        $row->customFieldValues()->create(['custom_field_definition_id' => $text->id, 'value_text' => 'Factura previa']);
        $selection = $this->requestFor([$row->id]);
        $changes = [
            'tags' => [$old->id => 'remove', $new->id => 'add'],
            'fields' => [$text->id => ['action' => 'clear'], $flag->id => ['action' => 'set', 'value' => '0']],
        ];
        $this->preview($selection, $changes)->assertOk()->assertSee('Antigua')->assertSee('Nueva')->assertSee('Factura previa')->assertSee('<b>No</b>', false);
        $this->preview($selection, ['fields' => [$text->id => ['action' => null]]])->assertOk()->assertViewHas('changed', 0);
        $this->preview($selection, ['tags' => [$old->id => 'add', $new->id => 'remove']])->assertOk()->assertViewHas('changed', 0);
        foreach ([[$text->id, ''], [$date->id, '2026-02-30'], [$flag->id, '2']] as [$id, $value]) {
            $this->preview($selection, ['fields' => [$id => ['action' => 'set', 'value' => $value]]])->assertUnprocessable();
        }
        self::assertSame('Factura previa', $row->customFieldValues()->sole()->value_text);
        self::assertSame($old->id, $row->tags()->sole()->id);
        $new->update(['archived_at' => now()]);
        $this->preview($selection, $changes)->assertUnprocessable();
    }

    public function test_links_are_explained_and_rechecked_even_after_rendering_the_selection(): void
    {
        $expense = $this->movement(900, '2026-02-01');
        $old = $this->requestFor([$expense->id]);
        $this->post(route('movements.refund.store', [$this->project, $expense]), [
            'amount' => '2', 'occurred_on' => '2026-02-03', 'concept' => 'Devolución parcial',
        ])->assertSessionHasNoErrors();
        $advance = $this->advance(300, '2026-02-02')->movement;
        $recurring = $this->movement(900, '2026-02-01');
        $recurring->update(['generated_automatically_at' => now()]);
        $page = $this->page();
        self::assertSame(0, $page['count']);
        self::assertSame('Adelanto', $page['blocked'][$advance->id]);
        self::assertSame('Gasto con devolución', $page['blocked'][$expense->id]);
        self::assertSame('Devolución', $page['blocked'][$expense->refunds()->sole()->id]);
        self::assertSame('Recurrencia', $page['blocked'][$recurring->id]);
        $this->preview($old, [])->assertUnprocessable();
        $this->preview($this->requestFor([$advance->id], $page), [])->assertUnprocessable();
        $expense->refunds()->update(['trashed_at' => now(), 'purge_at' => now()->addDays(30)]);
        self::assertSame('Devolución en la papelera', $this->page()['blocked'][$expense->id]);
        $this->preview($old, [])->assertUnprocessable();

        $receipt = $this->movement(100, '2026-02-04', 'income');
        $this->record(AdvanceOperationKind::Reimbursement, 100, '2026-02-04', movementId: $receipt->id);
        self::assertSame('Compensación de adelanto', $this->page()['blocked'][$receipt->id]);
    }

    public function test_loan_planning_investment_transfer_and_closing_links_prevent_selection(): void
    {
        $loan = $this->project->loans()->create([
            'created_by_user_id' => $this->owner->id, 'name' => 'Crédito', 'kind' => 'personal',
            'icon' => 'bank', 'color' => '#147d68', 'financial_account_id' => $this->bank->id,
            'category_id' => $this->category->id, 'started_on' => '2025-01-01', 'original_cents' => 100000,
            'opening_cents' => 100000, 'remaining_cents' => 95000, 'months' => 20, 'instalment_cents' => 5000,
            'anchor_day' => 1, 'rate_type' => 'fixed', 'rate_milli' => 0, 'budget_mode' => 'full',
        ]);
        $payment = $this->movement(5000, '2026-02-01');
        $payment->update(['loan_id' => $loan->id, 'loan_kind' => 'instalment', 'principal_cents' => 5000]);
        $planned = $this->movement(500, '2026-02-02');
        $this->project->plannedMovements()->create([
            'type' => 'expense', 'movement_id' => $planned->id, 'status' => 'completed',
            'concept' => 'Plan', 'amount_cents' => 500, 'due_on' => '2026-02-02',
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        $cash = $this->account();
        $fund = $this->account('Cartera', 'external_investment');
        $transfer = function (FinancialAccount $destination, string $type) {
            $movement = $this->project->movements()->create([
                'type' => $type, 'amount_cents' => 500, 'occurred_on' => '2026-02-07', 'concept' => 'Traspaso',
                'financial_account_id' => $this->bank->id, 'destination_account_id' => $destination->id,
                'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
            ]);
            app(RebuildMovementEntries::class)->handle($movement);

            return $movement;
        };
        $cashTransfer = $transfer($cash, 'transfer');
        $investment = $transfer($fund, 'investment_contribution');
        $closing = $transfer($fund, 'investment_contribution');
        $closing->leftoverAllocation()->create(['project_id' => $this->project->id, 'budget_month' => '2026-01-01']);
        $page = $this->page();
        self::assertSame(0, $page['count']);
        foreach ([
            $payment->id => 'Crédito', $planned->id => 'Planificación', $cashTransfer->id => 'Transferencia',
            $investment->id => 'Inversión', $closing->id => 'Cierre mensual',
        ] as $id => $reason) {
            self::assertSame($reason, $page['blocked'][$id]);
            $this->preview($this->requestFor([$id], $page), [])->assertUnprocessable();
        }
    }

    public function test_role_project_and_user_boundaries_are_rechecked_for_both_steps(): void
    {
        $row = $this->movement(900, '2026-02-01');
        $payload = $this->requestFor([$row->id]);
        $other = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Otro', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking', 'initial_balance' => '500',
            'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $member = $this->member('member');
        $reader = $this->member('reader');
        foreach (['edit', 'preview'] as $action) {
            $name = 'movements.batch.'.$action;
            $this->actingAs($this->owner)->postJson(route($name, $other), $payload)->assertUnprocessable();
            $this->actingAs($member)->postJson(route($name, $this->project), $payload)->assertUnprocessable();
            $this->actingAs($reader)->postJson(route($name, $this->project), $payload)->assertForbidden();
        }
        $this->get(route('movements.index', $this->project))->assertOk()->assertDontSee('data-batch-start');
        $this->actingAs($member);
        $own = $this->requestFor([$row->id]);
        $this->preview($own, [])->assertOk();
        $this->project->memberships()->where('user_id', $member->id)->update(['role' => 'reader']);
        $this->preview($own, [])->assertForbidden();
        $this->project->update(['archived_at' => now()]);
        $this->actingAs($this->owner);
        $this->preview($payload, [])->assertForbidden();
    }
}
