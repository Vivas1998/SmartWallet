<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Audit\MinimizeMovementHistory;
use App\Actions\Budgets\MonthlySpending;
use App\Actions\Budgets\ResolveMonthlyBudget;
use App\Actions\Movements\ConfirmMovementBatch;
use App\Actions\Projects\CreateProject;
use App\Enums\CustomFieldType;
use App\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class ConfirmMovementBatchTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function review(array $ids, array $changes): string
    {
        return $this->preview($this->requestFor($ids), $changes)->assertOk()
            ->assertSee('Confirmar cambios')->viewData('reviewToken');
    }

    private function confirm(string $token, array $extra = []): TestResponse
    {
        return $this->postJson(route('movements.batch.confirm', $this->project), ['review' => $token] + $extra);
    }

    public function test_confirm_twenty_euros_rebuilds_balances_once_and_groups_the_history(): void
    {
        $cash = $this->account();
        $this->bank->update(['initial_balance_cents' => 50000]);
        $first = $this->movement(800, '2026-02-01', 'expense', $cash);
        $second = $this->movement(1200, '2026-02-02', 'expense', $cash);
        $member = $this->member('member');
        $this->actingAs($member);
        $token = $this->review([$second->id, $first->id], ['financial_account_id' => $this->bank->id]);

        $response = $this->confirm($token)->assertOk()->assertJson(['count' => 2, 'replayed' => false]);
        $batch = $response->json('batch');
        $page = $this->get(route('movements.index', $this->project))->assertOk()->assertSee('2 movimientos actualizados')
            ->assertSee(route('audit-logs.index', [$this->project, 'batch' => $batch]));
        $balances = $page->viewData('movementBalances');
        self::assertSame(49200, $balances[$first->id][$this->bank->id]);
        self::assertSame(48000, $balances[$second->id][$this->bank->id]);
        self::assertSame(10000, $cash->currentBalanceCents());
        self::assertSame(48000, $this->bank->currentBalanceCents());
        self::assertSame(2000, app(MonthlySpending::class)->handle($this->project, CarbonImmutable::parse('2026-02-01'))['spentCents']);
        self::assertSame($member->id, $first->fresh()->updated_by_user_id);

        $entryIds = $this->bank->entries()->orderBy('id')->pluck('id')->all();
        $this->confirm($token)->assertOk()->assertJson(['count' => 2, 'batch' => $batch, 'replayed' => true]);
        self::assertSame($entryIds, $this->bank->entries()->orderBy('id')->pluck('id')->all());
        self::assertDatabaseCount('account_entries', 2);
        $logs = $this->project->auditLogs()->where('action', 'batch_updated')->orderBy('id')->get();
        self::assertSame([$first->id, $second->id], $logs->pluck('subject_id')->all());
        foreach ($logs as $log) {
            self::assertSame($member->id, $log->actor_user_id);
            self::assertSame($batch, $log->after_values['batch_id']);
            self::assertSame($cash->id, $log->before_values['financial_account_id']);
            self::assertSame($this->bank->id, $log->after_values['financial_account_id']);
        }
        $this->get(route('audit-logs.index', [$this->project, 'batch' => $batch]))->assertOk()
            ->assertSee('Edición en lote')->assertSee('Efectivo')->assertSee('Banco')
            ->assertViewHas('logs', fn ($list) => $list->total() === 2);
        app(MinimizeMovementHistory::class)->handle($this->project->id, $first->id);
        self::assertSame(['amount_cents' => 800], $logs->first()->fresh()->after_values);
    }

    public function test_only_changed_rows_are_audited_and_classification_preserves_entries_and_other_attributes(): void
    {
        $food = $this->project->categories()->whereNull('parent_id')->where('name', 'Alimentación')->sole();
        $target = $this->project->categories()->whereNull('parent_id')->where('type', 'expense')->whereKeyNot($food->id)->firstOrFail();
        $row = $this->movement(800, '2026-02-01');
        $row->update(['category_id' => $food->id, 'subcategory_id' => $food->children()->firstOrFail()->id, 'notes' => 'Conservar', 'show_in_calendar' => true]);
        $other = $this->movement(900, '2026-02-02');
        $other->update(['category_id' => $target->id]);
        $initial = $other->fresh()->getRawOriginal();
        $entries = $this->bank->entries()->orderBy('id')->pluck('id')->all();
        $this->actingAs($this->member('administrator'));
        $token = $this->review([$row->id, $other->id], ['category_id' => $target->id]);
        $this->confirm($token)->assertOk()->assertJson(['count' => 1]);
        self::assertSame($initial, $other->fresh()->getRawOriginal());
        $row->refresh();
        self::assertNull($row->subcategory_id);
        self::assertSame($target->id, $row->category_id);
        self::assertTrue($row->show_in_calendar);
        self::assertSame('Conservar', $row->notes);
        self::assertSame($entries, $this->bank->entries()->orderBy('id')->pluck('id')->all());
        self::assertSame($row->id, $this->project->auditLogs()->where('action', 'batch_updated')->sole()->subject_id);
        $spent = app(MonthlySpending::class)->handle($this->project, CarbonImmutable::parse('2026-02-01'));
        self::assertSame(1700, $spent['spentByCategory'][$target->id]);
        self::assertFalse($spent['spentByCategory']->has($food->id));
        $this->preview($this->requestFor([$row->id]), ['category_id' => $target->id])->assertOk()
            ->assertDontSee('Confirmar cambios')->assertViewHas('reviewToken', null);
    }

    public function test_tags_payer_and_custom_fields_are_saved_selectively_including_false(): void
    {
        $row = $this->movement(800, '2026-02-01');
        $payer = $this->member('member');
        $tag = fn ($name) => $this->project->tags()->create([
            'name' => $name, 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        $first = $tag('Antes');
        $new = $tag('Nueva');
        $kept = $tag('Conservar');
        $row->tags()->attach([$first->id, $kept->id]);
        $fields = $this->project->customFieldDefinitions();
        $text = (clone $fields)->where('type', CustomFieldType::Text)->firstOrFail();
        $flag = (clone $fields)->where('type', CustomFieldType::Boolean)->firstOrFail();
        $date = (clone $fields)->where('type', CustomFieldType::Date)->firstOrFail();
        $row->customFieldValues()->create(['custom_field_definition_id' => $text->id, 'value_text' => 'Borrar']);
        $token = $this->review([$row->id], [
            'paid_by_user_id' => $payer->id, 'tags' => [$first->id => 'remove', $new->id => 'add'],
            'fields' => [
                $text->id => ['action' => 'clear'],
                $flag->id => ['action' => 'set', 'value' => '0'],
                $date->id => ['action' => 'set', 'value' => '2027-01-01'],
            ],
        ]);
        $this->confirm($token)->assertOk();
        $row->refresh();
        self::assertSame($payer->id, $row->paid_by_user_id);
        self::assertEqualsCanonicalizing([$new->id, $kept->id], $row->tags->modelKeys());
        $values = $row->customFieldValues->keyBy('custom_field_definition_id');
        self::assertFalse($values->has($text->id));
        self::assertFalse($values[$flag->id]->rawValue());
        self::assertSame('2027-01-01', $values[$date->id]->rawValue());
        $audit = $this->project->auditLogs()->where('action', 'batch_updated')->sole();
        self::assertEquals($row->auditSnapshot()['custom_fields'], $audit->after_values['custom_fields']);
    }

    public function test_review_is_bound_to_the_person_project_and_proposed_values_and_needs_duplicate_acknowledgement(): void
    {
        $cash = $this->account();
        $row = $this->movement(800, '2026-02-01');
        $this->movement(800, '2026-02-01');
        $token = $this->review([$row->id], ['financial_account_id' => $cash->id]);
        $this->confirm('invalid')->assertUnprocessable();
        $this->confirm($token, ['changes' => ['category_id' => $row->category_id]])->assertUnprocessable();
        $this->confirm($token)->assertUnprocessable()->assertJsonValidationErrors('accept_duplicates');
        $other = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Otro', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking', 'initial_balance' => '500',
            'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $this->postJson(route('movements.batch.confirm', $other), ['review' => $token, 'accept_duplicates' => 1])->assertUnprocessable();
        $this->actingAs($this->member('member'));
        $this->confirm($token, ['accept_duplicates' => 1])->assertUnprocessable();
        self::assertSame(10000, $cash->currentBalanceCents());
        $this->actingAs($this->owner);
        $this->confirm($token, ['accept_duplicates' => 1])->assertOk();
        self::assertSame(9200, $cash->currentBalanceCents());
    }

    public function test_another_edit_or_a_new_link_invalidates_the_whole_batch_even_in_the_same_second(): void
    {
        $a = $this->movement(800, '2026-02-01');
        $b = $this->movement(500, '2026-02-01');
        $cash = $this->account();
        $next = fn () => $this->review([$a->id, $b->id], ['financial_account_id' => $cash->id]);
        $stale = $next();
        $b->update(['concept' => 'Revisado por otra persona', 'updated_by_user_id' => $this->member('member')->id]);
        $this->confirm($stale)->assertConflict();
        $stale = $next();
        $this->post(route('movements.refund.store', [$this->project, $b]), [
            'amount' => '2', 'occurred_on' => '2026-02-03', 'concept' => 'Devolución parcial',
        ])->assertSessionHasNoErrors();
        $this->confirm($stale)->assertConflict();
        self::assertSame(10000, $cash->currentBalanceCents());
        self::assertSame($this->bank->id, $a->fresh()->financial_account_id);
        self::assertSame('Revisado por otra persona', $b->fresh()->concept);
        self::assertSame(0, $this->project->auditLogs()->where('action', 'batch_updated')->count());
    }

    public function test_balance_budget_and_archived_reference_changes_require_a_new_review(): void
    {
        $row = $this->movement(800, '2026-02-01');
        $cash = $this->account();
        $next = fn () => $this->review([$row->id], ['financial_account_id' => $cash->id]);
        $stale = $next();
        $this->movement(1000, '2026-02-02', 'income', $cash);
        $this->confirm($stale)->assertConflict();
        $stale = $next();
        $budget = app(ResolveMonthlyBudget::class)->handle($this->project, CarbonImmutable::parse('2026-02-01'));
        $budget->update(['total_limit_cents' => 54321]);
        $this->confirm($stale)->assertConflict();
        $stale = $next();
        $cash->update(['archived_at' => now()]);
        $this->confirm($stale)->assertConflict();
        self::assertSame($this->bank->id, $row->fresh()->financial_account_id);
        self::assertSame(11000, $cash->currentBalanceCents());
    }

    public function test_balance_change_requires_review_even_when_only_changing_the_payer(): void
    {
        $row = $this->movement(800, '2026-02-01');
        $payer = $this->member('member');
        $next = fn () => $this->review([$row->id], ['paid_by_user_id' => $payer->id]);
        $token = $next();
        $this->movement(1000, '2026-02-02', 'income');
        $this->confirm($token)->assertConflict();
        self::assertSame($row->paid_by_user_id, $row->fresh()->paid_by_user_id);
        $this->confirm($next())->assertOk();
        self::assertSame($payer->id, $row->fresh()->paid_by_user_id);
    }

    public function test_custom_field_type_change_requires_review_even_when_the_displayed_value_is_identical(): void
    {
        $row = $this->movement(800, '2026-02-01');
        $field = $this->project->customFieldDefinitions()->where('type', CustomFieldType::Text)->firstOrFail();
        $token = $this->review([$row->id], ['fields' => [$field->id => ['action' => 'set', 'value' => '1']]]);
        $field->update(['type' => CustomFieldType::Number]);
        $this->confirm($token)->assertConflict();
        self::assertFalse($row->customFieldValues()->exists());
    }

    public function test_reader_removal_and_archive_block_an_already_reviewed_batch(): void
    {
        $row = $this->movement(800, '2026-02-01');
        $cash = $this->account();
        $ownerToken = $this->review([$row->id], ['financial_account_id' => $cash->id]);
        $this->actingAs($member = $this->member('member'));
        $token = $this->review([$row->id], ['financial_account_id' => $cash->id]);
        $membership = $this->project->memberships()->where('user_id', $member->id)->sole();
        $membership->update(['role' => 'reader']);
        $this->confirm($token)->assertForbidden();
        $this->get(route('audit-logs.index', $this->project))->assertForbidden();
        $membership->update(['removed_at' => now()]);
        $this->confirm($token)->assertForbidden();
        $this->actingAs($this->owner);
        $this->project->update(['archived_at' => now()]);
        $this->confirm($ownerToken)->assertForbidden();
        self::assertSame($this->bank->id, $row->fresh()->financial_account_id);
    }

    public function test_failure_during_second_audit_rolls_back_both_rows_entries_and_history(): void
    {
        $a = $this->movement(800, '2026-02-01');
        $b = $this->movement(500, '2026-02-01');
        $cash = $this->account();
        $token = $this->review([$a->id, $b->id], ['financial_account_id' => $cash->id]);
        $attempts = 0;
        AuditLog::creating(function ($log) use (&$attempts) {
            if ($log->action === 'batch_updated' && ++$attempts === 2) {
                throw new RuntimeException('Fallo de prueba en auditoría');
            }
        });
        $this->assertThrows(
            fn () => app(ConfirmMovementBatch::class)->handle($this->project, $this->owner, $token, false),
            RuntimeException::class, 'Fallo de prueba en auditoría',
        );
        self::assertSame(2, $attempts);
        self::assertSame($this->bank->id, $a->fresh()->financial_account_id);
        self::assertSame($this->bank->id, $b->fresh()->financial_account_id);
        self::assertSame(10000, $cash->currentBalanceCents());
        self::assertSame(198700, $this->bank->currentBalanceCents());
        self::assertSame(0, $this->project->auditLogs()->where('action', 'batch_updated')->count());
    }
}
