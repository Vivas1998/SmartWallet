<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Projects\CreateProject;
use App\Models\BudgetEvent;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class BudgetEventManagementTest extends TestCase
{
    use CreatesMovementBatch, RefreshDatabase;

    private function definition(array $changes = []): array
    {
        return $changes + [
            'name' => 'Viaje a Italia', 'color' => '#147d68', 'icon' => 'travel',
            'starts_on' => '2026-02-18', 'ends_on' => '2026-02-23',
            'total_limit' => '1.500,00', 'limits' => [$this->category->id => '500'],
        ];
    }

    private function createEvent(array $changes = []): BudgetEvent
    {
        $this->post(route('budgets.events.store', $this->project), $this->definition($changes))
            ->assertRedirect()->assertSessionHasNoErrors();

        return $this->project->budgetEvents()->latest('id')->firstOrFail();
    }

    private function changeState(BudgetEvent $event, string $operation)
    {
        return $this->post(route('budgets.events.state', [$this->project, $event]), ['operation' => $operation]);
    }

    public function test_create_edit_and_remove_category_limits_with_audit_and_month_navigation(): void
    {
        $period = [$this->project, 'month' => '2025-11'];
        $this->get(route('budgets.index', $period))->assertOk()->assertSee(route('budgets.events.index', $period));
        $this->get(route('budgets.events.index', $period))->assertOk()->assertSee('No hay eventos activos');
        $this->get(route('budgets.events.create', $period))->assertOk()->assertSee('Crear evento');
        $event = $this->createEvent();
        self::assertSame(150000, $event->limit_cents);
        self::assertSame(50000, $event->limits()->sole()->limit_cents);
        self::assertSame('Viaje a Italia', $event->tag->name);
        $this->get(route('budgets.events.index', $period))->assertOk()->assertSee('En curso')->assertSee('1.500,00 €')
            ->assertSee($this->category->name)->assertSee(route('budgets.index', $period));
        $this->get(route('budgets.events.edit', [$this->project, $event]))->assertOk()->assertSee('500,00');
        $update = route('budgets.events.update', [$this->project, $event, 'month' => '2025-11']);
        $admin = $this->member('administrator');
        $this->actingAs($admin)->patch($update, $this->definition([
            'name' => '  Viaje   a Roma  ', 'icon' => 'gift', 'limits' => [$this->category->id => '1650,25'],
        ]))->assertRedirect(route('budgets.events.index', $period + ['group' => 'active']).'#evento-'.$event->id);
        $tagId = $event->tag_id;
        $event->refresh();
        self::assertSame($this->owner->id, $event->created_by_user_id);
        self::assertSame($admin->id, $event->updated_by_user_id);
        self::assertSame($tagId, $event->tag_id);
        self::assertSame('Viaje a Roma', $event->tag->name);
        self::assertSame('gift', $event->icon);
        self::assertSame(165025, $event->limits()->sole()->limit_cents);
        $log = $this->project->auditLogs()->where('subject_type', 'budget_event')->where('action', 'updated')->sole();
        self::assertSame($admin->id, $log->actor_user_id);
        self::assertSame(50000, $log->before_values['limits'][$this->category->id]);
        self::assertSame(165025, $log->after_values['limits'][$this->category->id]);
        $this->actingAs($this->owner)->get(route('audit-logs.index', [$this->project, 'type' => 'budget_event']))
            ->assertOk()->assertSee('Evento o viaje');
        $this->patch($update, $this->definition(['limits' => []]))->assertSessionHasNoErrors();
        self::assertSame(1, $event->limits()->count());
        $this->patch($update, $this->definition(['limits' => [$this->category->id => '']]))->assertSessionHasNoErrors();
        self::assertSame(0, $event->limits()->count());
    }

    public function test_single_day_event_uses_local_midnight_including_both_boundaries(): void
    {
        $event = $this->createEvent(['starts_on' => '2026-02-21', 'ends_on' => '2026-02-21']);
        $active = route('budgets.events.index', $this->project);
        $this->get($active)->assertOk()->assertSee('Planificado');
        $this->changeState($event, 'finish')->assertSessionHasErrors('event');
        foreach (['2026-02-20 23:00:00', '2026-02-21 22:59:59'] as $date) {
            $this->travelTo(CarbonImmutable::parse($date, 'UTC'));
            $this->get($active)->assertOk()->assertSee('En curso')->assertSee('Finalizar');
        }
        $this->travelTo(CarbonImmutable::parse('2026-02-21 23:00:00', 'UTC'));
        $this->get($active)->assertOk()->assertDontSee($event->name);
        $this->get(route('budgets.events.index', [$this->project, 'group' => 'finished']))
            ->assertOk()->assertSee($event->name)->assertSee('Editar')->assertDontSee('Reabrir');
        $this->patch(route('budgets.events.update', [$this->project, $event]), $this->definition())->assertSessionHasNoErrors();
        $this->get($active)->assertOk()->assertSee($event->name);
    }

    public function test_manual_completion_survives_archival_and_reopening_preserves_history(): void
    {
        $event = $this->createEvent();
        $this->changeState($event, 'finish')->assertSessionHasNoErrors();
        $this->changeState($event, 'finish')->assertSessionHasErrors('event');
        $this->patch(route('budgets.events.update', [$this->project, $event]), $this->definition())->assertSessionHasErrors('event');
        $this->changeState($event, 'archive')->assertSessionHasNoErrors();
        self::assertNotNull($event->fresh()->tag->archived_at);
        $this->get(route('budgets.events.index', [$this->project, 'group' => 'archived']))
            ->assertOk()->assertSee('Restaurar')->assertSee($event->name)->assertDontSee('Eliminar evento');
        $this->changeState($event, 'reopen')->assertSessionHasErrors('event');
        $this->changeState($event, 'restore')->assertSessionHasNoErrors();
        self::assertNull($event->fresh()->tag->archived_at);
        $this->get(route('budgets.events.index', [$this->project, 'group' => 'finished']))->assertOk()->assertSee('Reabrir');
        $this->changeState($event, 'reopen')->assertSessionHasNoErrors();
        self::assertNull($event->fresh()->finished_at);
        $this->delete(route('budgets.events.destroy', [$this->project, $event]))->assertForbidden();
        self::assertSame(['created', 'completed', 'archived', 'restored', 'reactivated'],
            $this->project->auditLogs()->where('subject_type', 'budget_event')->orderBy('id')->pluck('action')->all());
    }

    public function test_tag_is_unique_protected_and_only_removed_if_unused(): void
    {
        $normal = $this->project->tags()->create(['name' => 'Viaje a Italia', 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id]);
        $event = $this->createEvent();
        self::assertSame('Viaje a Italia (2)', $event->tag->name);
        $tag = [$this->project, $event->tag];
        $this->get(route('tags.index', $this->project))->assertOk()->assertSee('Ver evento');
        $this->patch(route('tags.update', $tag), ['name' => 'Otro'])->assertSessionHasErrors('tag');
        $this->post(route('tags.archive', $tag))->assertSessionHasErrors('tag');
        $this->post(route('tags.merge', $tag), ['target_tag_id' => $normal->id])->assertSessionHasErrors('tag');
        $this->post(route('tags.merge', [$this->project, $normal]), ['target_tag_id' => $event->tag_id])
            ->assertSessionHasErrors('target_tag_id');
        $this->delete(route('budgets.events.destroy', [$this->project, $event]))->assertSessionHasNoErrors();
        $this->assertModelMissing($event);
        $this->assertModelMissing($event->tag);
        $this->assertModelExists($normal);
        $this->assertDatabaseMissing('budget_event_limits', ['event_id' => $event->id]);
        $other = $this->createEvent(['name' => str_repeat('á', 120)]);
        self::assertSame(60, mb_strlen($other->tag->name));
        $this->movement(1000, '2026-02-12')->tags()->attach($other->tag_id);
        $this->delete(route('budgets.events.destroy', [$this->project, $other]))->assertSessionHasNoErrors();
        $this->assertModelMissing($other);
        $this->assertModelExists($other->tag);
    }

    public function test_totals_ignore_loose_tags_and_keep_events_separate_with_non_blocking_warnings(): void
    {
        $event = $this->createEvent(['total_limit' => '100', 'limits' => [$this->category->id => '80']]);
        $other = $this->createEvent(['name' => 'Boda', 'limits' => []]);
        $this->movement(9900, '2026-02-20')->tags()->attach($event->tag_id);
        $link = ['project_id' => $this->project->id, 'created_by_user_id' => $this->owner->id];
        $ticket = $this->movement(8000, '2026-01-17');
        $ticket->budgetLink()->create($link + ['event_id' => $event->id]);
        $this->movement(2900, '2026-02-18')->budgetLink()->create($link + ['event_id' => $other->id]);
        $url = route('budgets.events.index', $this->project);
        $totals = $this->get($url)->assertOk()->assertSee('80 % consumido')->assertSee('Quedan 20,00 €')
            ->assertSee('Límite alcanzado')->assertSee('Sin límite')->viewData('totals');
        self::assertSame(8000, $totals[$event->id]['spent_cents']);
        self::assertSame(2900, $totals[$other->id]['spent_cents']);
        $meal = $this->movement(3000, '2026-02-20');
        $meal->budgetLink()->create($link + ['event_id' => $event->id]);
        $this->get($url)->assertOk()->assertSee('110 % consumido')->assertSee('Exceso de 30,00 €')->assertSee('-10,00 €');
        $this->post(route('movements.refund.store', [$this->project, $ticket]), [
            'amount' => '16', 'occurred_on' => '2026-02-20', 'concept' => 'Devolución parcial',
        ])->assertSessionHasNoErrors();
        $meal->update(['trashed_at' => now()]);
        $this->get($url)->assertOk()->assertSee('64 % consumido')->assertSee('Quedan 16,00 €')->assertDontSee('Exceso de');
        $event->links()->delete();
        $this->delete(route('budgets.events.destroy', [$this->project, $event]))->assertForbidden();
    }

    public function test_validation_and_project_isolation_roll_back_partial_changes(): void
    {
        $other = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Hogar', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '2000', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $store = route('budgets.events.store', $this->project);
        $this->post($store, $this->definition(['total_limit' => '0', 'ends_on' => '2026-02-17', 'color' => 'red', 'icon' => 'unknown']))
            ->assertSessionHasErrors(['total_limit', 'ends_on', 'color', 'icon']);
        $this->post($store, $this->definition(['limits' => ['x' => '50']]))->assertSessionHasErrors('limits');
        $foreign = $other->categories()->whereNull('parent_id')->where('type', 'expense')->firstOrFail();
        $income = $this->project->categories()->where('type', 'income')->firstOrFail();
        $child = $this->project->categories()->whereNotNull('parent_id')->firstOrFail();
        foreach ([$foreign, $income, $child] as $category) {
            $this->post($store, $this->definition(['limits' => [$category->id => '50']]))->assertSessionHasErrors('limits');
        }
        self::assertFalse($this->project->tags()->where('name', 'Viaje a Italia')->exists());
        $event = $this->createEvent();
        $this->patch(route('budgets.events.update', [$this->project, $event]), $this->definition([
            'name' => 'Cambio', 'limits' => [$this->category->id => '100', $foreign->id => '200'],
        ]))->assertSessionHasErrors('limits');
        self::assertSame('Viaje a Italia', $event->fresh()->tag->name);
        self::assertSame(50000, $event->limits()->sole()->limit_cents);
        $this->get(route('budgets.events.index', $other))->assertOk()->assertDontSee($event->name);
        $this->get(route('budgets.events.edit', [$other, $event]))->assertNotFound();
        $this->patch(route('budgets.events.update', [$other, $event]), $this->definition())->assertNotFound();
        $this->post(route('budgets.events.state', [$other, $event]), ['operation' => 'archive'])->assertNotFound();
        $this->delete(route('budgets.events.destroy', [$other, $event]))->assertNotFound();
    }

    public function test_limit_for_an_archived_category_can_only_be_kept_or_removed(): void
    {
        $event = $this->createEvent();
        $this->category->update(['archived_at' => now()]);
        $params = [$this->project, $event];
        $this->get(route('budgets.events.edit', $params))->assertOk()->assertSee('Mantener 500,00 €');
        $url = route('budgets.events.update', $params);
        $this->patch($url, $this->definition())->assertSessionHasNoErrors();
        $this->patch($url, $this->definition(['limits' => [$this->category->id => '60']]))->assertSessionHasErrors('limits');
        $this->patch($url, $this->definition(['limits' => [$this->category->id => '0']]))->assertSessionHasNoErrors();
        self::assertSame(0, $event->limits()->count());
        $this->patch($url, $this->definition())->assertSessionHasErrors('limits');
    }

    public function test_roles_and_archived_projects_can_only_read_events(): void
    {
        $admin = $this->member('administrator');
        $event = $this->actingAs($admin)->createEvent();
        self::assertSame($admin->id, $event->created_by_user_id);
        $index = route('budgets.events.index', $this->project);
        $this->actingAs(User::factory()->create())->get($index)->assertForbidden();
        foreach ([$this->member('reader'), $this->member('member'), $this->owner] as $user) {
            if ($user->is($this->owner)) {
                Project::whereKey($this->project->id)->update(['archived_at' => now()]);
            }
            $this->actingAs($user)->get($index)->assertOk()->assertSee($event->name)
                ->assertDontSee('Nuevo evento')->assertDontSee('Eliminar evento')->assertDontSee('Finalizar');
            $this->get(route('budgets.events.create', $this->project))->assertForbidden();
            $this->post(route('budgets.events.store', $this->project), $this->definition())->assertForbidden();
            $this->get(route('budgets.events.edit', [$this->project, $event]))->assertForbidden();
            $this->patch(route('budgets.events.update', [$this->project, $event]), $this->definition())->assertForbidden();
            $this->changeState($event, 'archive')->assertForbidden();
            $this->delete(route('budgets.events.destroy', [$this->project, $event]))->assertForbidden();
        }
    }
}
