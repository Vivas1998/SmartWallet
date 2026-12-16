<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Budgets\BuildMonthlyClosure;
use App\Actions\Calendar\BuildMonthlyCalendar;
use App\Actions\Movements\PersonalMovementItem;
use App\Actions\Movements\PersonalMovementItems;
use App\Actions\Reports\BuildNetWorth;
use App\Enums\PersonalMovementKind;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAdvanceScenario;
use Tests\TestCase;

class MovementDraftsTest extends TestCase
{
    use CreatesAdvanceScenario;
    use RefreshDatabase;

    private function url(string $action, ?int $id = null): string
    {
        return route('movements.drafts.'.$action, $id === null ? $this->project : [$this->project, $id]);
    }

    private function draft(): PersonalMovementItem
    {
        return app(PersonalMovementItems::class)->list($this->project, $this->owner, PersonalMovementKind::Draft)->sole();
    }

    private function purchase(): array
    {
        return [
            'type' => 'expense', 'concept' => 'Frutería', 'amount' => '8,00', 'occurred_on' => '2025-12-15',
            'category_id' => $this->category->id, 'financial_account_id' => $this->bank->id, 'paid_by_user_id' => $this->owner->id,
        ];
    }

    private function snapshot(): array
    {
        $month = CarbonImmutable::parse('2025-12-01', 'Europe/Madrid');

        return [
            'balance' => $this->bank->currentBalanceCents(),
            'report' => $this->reports->month($this->project, $month),
            'closure' => app(BuildMonthlyClosure::class)->handle($this->project, $month),
            'calendar' => app(BuildMonthlyCalendar::class)->handle($this->project, $month),
            'net' => app(BuildNetWorth::class)->handle($this->project, viewer: $this->owner)['net_cents'],
            'audit' => $this->project->auditLogs()->count(),
            'csv' => $this->get(route('movements.export', [$this->project, 'scope' => 'all']))->assertOk()->streamedContent(),
        ];
    }

    public function test_incomplete_purchase_keeps_private_details_and_can_be_completed_in_a_new_session(): void
    {
        $field = $this->project->customFieldDefinitions()->where('type', 'boolean')->firstOrFail();
        $tag = $this->project->tags()->create(['name' => 'Casa', 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id]);
        $before = $this->snapshot();
        $form = [
            'amount' => '', 'notes' => 'Nota privada', 'show_in_calendar' => 1,
            'has_advance' => 1, 'advance_party_id' => 'new', 'advance_party_name' => 'Tienda', 'advance_amount' => '3,00',
            'tag_ids' => [$tag->id], 'custom_fields' => [$field->id => '0'], 'allow_duplicate' => 1,
        ] + $this->purchase();
        $this->get(route('movements.create', $this->project))->assertOk()->assertSee($this->url('store'));
        $this->post($this->url('store'), $form)->assertSessionHasNoErrors()->assertRedirect($this->url('index'));
        $item = $this->draft();
        self::assertArrayNotHasKey('allow_duplicate', $item->payload);
        self::assertDatabaseCount('movements', 0);
        self::assertDatabaseCount('tags', 1);
        self::assertDatabaseCount('advance_parties', 1);
        self::assertDatabaseCount('advances', 0);
        self::assertEquals($before, $this->snapshot());

        $this->flushSession();
        $this->travelTo(CarbonImmutable::parse('2026-03-01 10:00', 'Europe/Madrid'));
        $this->actingAs($this->owner)->get(route('movements.index', $this->project))
            ->assertOk()->assertViewHas('draftCount', 1)->assertDontSee('Nota privada');
        $this->get($this->url('index'))->assertOk()->assertSee('Frutería')->assertSee('Falta el importe.')
            ->assertSee('15/12/2025')->assertSee('20/02/2026 · 12:00')->assertDontSee('Nota privada');
        $this->get($this->url('edit', $item->id))->assertOk()->assertSee('Nota privada')
            ->assertSee('value="2025-12-15"', false)->assertSee('value="Tienda"', false)
            ->assertSee('value="3,00"', false)->assertSee('name="show_in_calendar" type="checkbox" value="1" checked', false)
            ->assertViewHas('defaults', fn ($data) => $data['custom_fields'][$field->id] === '0' && $data['tag_ids'] === [$tag->id]);
        $this->post($this->url('confirm', $item->id), ['revision' => 1, 'amount' => '8'] + $item->payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('movements.index', [$this->project, 'month' => '2025-12']));
        self::assertDatabaseCount('movement_drafts', 0);
        $movement = $this->project->movements()->sole();
        self::assertSame('2025-12-15', $movement->occurred_on->toDateString());
        self::assertTrue($movement->show_in_calendar);
        self::assertSame('Nota privada', $movement->notes);
        self::assertTrue($tag->is($movement->tags()->sole()));
        self::assertFalse($movement->customFieldValues()->sole()->value_boolean);
        self::assertSame('Tienda', $movement->advance->party->name);
        self::assertSame(300, $movement->advance->amount_cents);
        self::assertSame(500, $movement->budget_amount_cents);
        self::assertSame(199200, $this->bank->currentBalanceCents());
    }

    public function test_income_can_be_saved_repeatedly_without_a_date_then_discarded_only_at_its_current_revision(): void
    {
        $this->post($this->url('store'), ['type' => 'income'])->assertSessionHasNoErrors();
        $item = $this->draft();
        $this->get($this->url('index'))->assertOk()->assertSeeText('Sin concepto')->assertSeeText('Sin fecha')
            ->assertSeeText('Faltan el concepto, el importe, la fecha, la cuenta y la categoría.');
        $this->get($this->url('edit', $item->id))->assertOk()->assertSee('value="income" selected', false)
            ->assertDontSee('value="2026-02-20"', false);
        $update = $this->url('update', $item->id);
        $data = ['type' => 'income', 'concept' => 'Extra', 'amount' => '152,30', 'revision' => 1];
        $this->post($update, $data)->assertSessionHasNoErrors();
        $this->post($update, ['amount' => '999'] + $data)->assertSessionHasErrors('revision');
        $this->delete($this->url('destroy', $item->id), ['revision' => 1])->assertSessionHasErrors('revision');
        $this->post($this->url('confirm', $item->id), ['revision' => 1] + $this->purchase())->assertSessionHasErrors('revision');
        self::assertSame('152,30', $this->draft()->payload['amount']);
        $this->delete($this->url('destroy', $item->id), ['revision' => 2])->assertSessionHasNoErrors();
        self::assertDatabaseCount('movement_drafts', 0);
        self::assertDatabaseCount('movements', 0);
        self::assertDatabaseCount('account_entries', 0);
    }

    public function test_duplicate_requires_explicit_confirmation_and_subsequent_posts_cannot_record_the_draft_twice(): void
    {
        $this->movement(800, '2025-12-15');
        $this->post($this->url('store'), $this->purchase() + ['allow_duplicate' => '1'])->assertSessionHasNoErrors();
        $item = $this->draft();
        $confirm = $this->url('confirm', $item->id);
        $payload = $item->payload + ['revision' => $item->revision];
        $this->post($confirm, $payload)->assertSessionHas('possible_duplicate')->assertRedirect($this->url('edit', $item->id));
        $this->get($this->url('edit', $item->id))->assertOk()->assertSee('Guardar igualmente');
        self::assertEquals($item, $this->draft());
        self::assertDatabaseCount('movements', 1);
        $this->post($confirm, $payload + ['allow_duplicate' => '1'])->assertSessionHasNoErrors();
        $this->post($confirm, $payload + ['allow_duplicate' => '1'])->assertSessionHasErrors('draft')->assertRedirect($this->url('index'));
        self::assertDatabaseCount('movements', 2);
        self::assertDatabaseCount('account_entries', 2);
        self::assertDatabaseCount('movement_drafts', 0);
        self::assertSame(198400, $this->bank->currentBalanceCents());
    }

    public function test_duplicate_approval_does_not_apply_to_a_different_amount_or_to_an_unreviewed_draft(): void
    {
        $this->movement(800, '2025-12-15');
        $this->movement(900, '2025-12-15');
        $this->post($this->url('store'), $this->purchase())->assertSessionHasNoErrors();
        $item = $this->draft();
        $url = $this->url('confirm', $item->id);
        $payload = $item->payload + ['revision' => $item->revision, 'allow_duplicate' => 1];
        foreach (['8', '9'] as $amount) {
            $this->post($url, ['amount' => $amount] + $payload)->assertSessionHas('possible_duplicate');
            $this->get($this->url('edit', $item->id))->assertOk()->assertSee('Guardar igualmente');
            self::assertDatabaseCount('movements', 2);
            self::assertEquals($item, $this->draft());
        }
        $this->post($url, ['amount' => '9'] + $payload)->assertSessionHasNoErrors();
        self::assertDatabaseCount('movements', 3);
        self::assertDatabaseCount('movement_drafts', 0);
    }

    public function test_validation_and_late_advance_failures_leave_the_original_draft_intact(): void
    {
        $data = $this->purchase() + ['has_advance' => '1', 'advance_party_id' => $this->party->id, 'advance_amount' => '2'];
        $this->post($this->url('store'), $data)->assertSessionHasNoErrors();
        $item = $this->draft();
        $confirm = $this->url('confirm', $item->id);
        $this->post($confirm, ['revision' => 1, 'amount' => ''] + $data)->assertSessionHasErrors('amount');
        $this->party->update(['archived_at' => now()]);
        // El libro de adelantos comprueba la ficha después de insertar el movimiento.
        $this->post($confirm, ['revision' => 1] + $data)->assertSessionHasErrors('advance_party_id');
        $this->get($this->url('edit', $item->id))->assertOk()->assertSee('Revisa el borrador')->assertSee('persona o entidad del adelanto');
        self::assertEquals($item, $this->draft());
        self::assertDatabaseCount('movements', 0);
        self::assertDatabaseCount('advances', 0);
        self::assertDatabaseCount('account_entries', 0);
    }

    public function test_drafts_do_not_cross_users_projects_or_current_permissions(): void
    {
        $user = User::factory()->create();
        $membership = $this->project->memberships()->create([
            'role' => 'member', 'user_id' => $user->id, 'joined_at' => now(), 'added_by_user_id' => $this->owner->id,
        ]);
        $this->actingAs($user)->post($this->url('store'), $this->purchase() + ['user_id' => $this->owner->id])->assertSessionHasNoErrors();
        $item = app(PersonalMovementItems::class)->list($this->project, $user, PersonalMovementKind::Draft)->sole();
        $edit = $this->url('edit', $item->id);
        $confirm = $this->url('confirm', $item->id);
        $data = $item->payload + ['revision' => 1];
        $this->actingAs($this->owner)->get($this->url('index'))->assertOk()->assertDontSee('Frutería');
        $this->get($edit)->assertNotFound();
        $this->post($confirm, $data)->assertSessionHasErrors('draft');
        $this->post($this->url('update', $item->id), $data)->assertNotFound();
        $this->delete($this->url('destroy', $item->id), ['revision' => 1])->assertNotFound();
        $other = Project::factory()->for($user, 'creator')->create();
        $other->memberships()->create(['user_id' => $user->id, 'role' => 'owner', 'joined_at' => now(), 'added_by_user_id' => $user->id]);
        $this->actingAs($user)->get(route('movements.drafts.edit', [$other, $item->id]))->assertNotFound();
        $this->post(route('movements.drafts.confirm', [$other, $item->id]), $data)->assertSessionHasErrors('draft');
        $this->post(route('movements.drafts.store', $other), $data)->assertSessionHasErrors(['category_id', 'financial_account_id']);
        $membership->update(['role' => 'reader']);
        $this->get($edit)->assertForbidden();
        $this->get(route('movements.index', $this->project))->assertOk()->assertDontSee('Borradores');
        $this->post($confirm, $data)->assertForbidden();
        $this->post($this->url('store'), $data)->assertForbidden();
        $membership->update(['role' => 'member', 'removed_at' => now()]);
        $this->get($this->url('index'))->assertForbidden();
        $this->post($confirm, $data)->assertForbidden();
        $membership->update(['removed_at' => null]);
        $this->project->update(['archived_at' => now()]);
        $this->post($confirm, $data)->assertForbidden();
        $this->delete($this->url('destroy', $item->id), ['revision' => 1])->assertForbidden();
        self::assertDatabaseCount('movement_drafts', 1);
        self::assertDatabaseCount('movements', 0);
    }
}
