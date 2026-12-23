<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Planning\DashboardLayout;
use App\Actions\Planning\PersonalPlanning;
use App\Actions\Projects\CreateProject;
use App\Models\Project;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesMovementBatch;
use Tests\TestCase;

class DashboardEditorTest extends TestCase
{
    use CreatesMovementBatch;
    use RefreshDatabase;

    private function form(Project $project, User $user): array
    {
        $response = $this->actingAs($user)->get(route('projects.show', $project))->assertOk();
        $html = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $editor = $html->getElementById('dashboard-editor');
        self::assertNotNull($editor);
        $input = ['revision' => $editor->querySelector('input[name=revision]')->getAttribute('value')];
        foreach ($editor->querySelectorAll('[data-editor-indicator][checked]') as $option) {
            $input['indicators'][] = $option->getAttribute('value');
        }
        foreach ($editor->querySelectorAll('li[data-key]') as $row) {
            $input['blocks'][$row->getAttribute('data-key')] = [
                'position' => $row->querySelector('[data-editor-position] option[selected]')->getAttribute('value'),
                'visible' => $row->querySelector('[data-editor-visible]')->hasAttribute('checked') ? '1' : '0',
                'width' => $row->querySelector('[data-editor-width] option[selected], input[data-editor-width]')->getAttribute('value'),
            ];
        }

        return $input;
    }

    private function arranged(array $form): array
    {
        $form['blocks']['month']['visible'] = '0';
        $form['blocks']['movements'] = ['visible' => '1', 'position' => '1', 'width' => 'half'];
        $form['blocks']['accounts'] = ['visible' => '1', 'position' => '2', 'width' => 'half'];
        $form['blocks']['net_worth']['position'] = '3';
        $form['blocks']['month']['position'] = '4';

        return $form;
    }

    public function test_a_single_save_applies_order_width_and_visibility_only_for_the_viewer(): void
    {
        $this->movement(800, '2026-02-14');
        $home = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Casa', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '100', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '500',
        ]);
        $update = route('projects.dashboard.update', $this->project);
        $show = route('projects.show', $this->project);
        $readers = [$this->member('reader'), $this->member('member'), $this->member('administrator'), $this->owner];
        $initial = $this->form($this->project, $this->owner);
        self::assertSame(array_keys(DashboardLayout::BLOCKS), array_keys($initial['blocks']));
        self::assertSame(['monthly_savings', 'savings_rate'], $initial['indicators']);
        $this->assertDatabaseCount('dashboard_preferences', 0);
        $budget = $this->project->monthlyBudgets()->get()->toArray();
        $audits = $this->project->auditLogs()->count();
        foreach ($readers as $user) {
            $form = $this->form($this->project, $user);
            self::assertSame($initial, $form);
            $this->post($update, ['_method' => 'PUT'] + $this->arranged($form))
                ->assertRedirect($show)->assertSessionHasNoErrors()->assertSessionHas('status');
            $page = $this->get($show)->assertOk()
                ->assertSeeInOrder(['data-dashboard-block="movements"', 'data-dashboard-block="accounts"', 'data-dashboard-block="net_worth"'], false)
                ->assertDontSee('data-dashboard-block="month"', false)
                ->assertDontSeeText('Así va el mes');
            self::assertSame(2, substr_count($page->getContent(), 'dashboard-layout__block--half'));
            $saved = $this->form($this->project, $user);
            self::assertSame(['movements', 'accounts', 'net_worth', 'month'], array_slice(array_keys($saved['blocks']), 0, 4));
            self::assertEquals($this->arranged($form)['blocks'], $saved['blocks']);
            if ($user->is($readers[0])) {
                $page->assertDontSee(route('movements.create', $this->project), false);
            } else {
                $page->assertSee(route('movements.create', $this->project), false);
            }
        }
        self::assertSame($initial, $this->form($home, $this->owner));
        $this->assertDatabaseCount('dashboard_preferences', 4);
        self::assertSame($audits, $this->project->auditLogs()->count());
        self::assertSame($budget, $this->project->monthlyBudgets()->get()->toArray());
        self::assertSame(199200, $this->bank->fresh()->currentBalanceCents());
        $this->assertDatabaseCount('account_entries', 1);
    }

    public function test_hidden_blocks_do_not_remove_notices_and_reset_restores_the_default_without_a_row(): void
    {
        $this->movement(800, '2026-02-14');
        $this->project->recoveryNotices()->create([
            'generated_count' => 1,
            'details' => [['type' => 'expense', 'date' => '2026-02-14', 'concept' => 'Cuota recuperada', 'amount_cents' => 800]],
        ]);
        $initial = $this->form($this->project, $this->owner);
        $empty = $initial;
        foreach (array_keys($empty['blocks']) as $key) {
            $empty['blocks'][$key]['visible'] = '0';
        }
        $url = route('projects.dashboard.update', $this->project);
        $this->put($url, $empty)->assertSessionHasNoErrors();
        $this->get(route('projects.show', $this->project))->assertOk()
            ->assertSeeText('Cuota recuperada')->assertSeeText('Elegir bloques')
            ->assertSeeText('No tienes bloques visibles')->assertSeeText('Añadir movimiento')
            ->assertDontSee('data-dashboard-block=', false)->assertDontSeeText('Patrimonio financiero neto')
            ->assertViewHas('worth', fn ($value) => $value === null)->assertViewMissing('incomeCents')
            ->assertViewHas('recentMovements', fn ($items) => $items->isEmpty());
        $fallback = $this->get(route('projects.show', [$this->project, 'personalizar' => 1]))->assertOk();
        self::assertNotNull(HTMLDocument::createFromString($fallback->getContent(), LIBXML_NOERROR, 'UTF-8')
            ->querySelector('dialog#dashboard-editor[open]'));
        $this->put($url, ['reset' => '1'] + $this->form($this->project, $this->owner))->assertSessionHasNoErrors();
        self::assertSame($initial, $this->form($this->project, $this->owner));
        $this->assertDatabaseCount('dashboard_preferences', 0);
    }

    public function test_the_editor_rejects_stale_saves_unknown_blocks_and_invalid_layouts_atomically(): void
    {
        $url = route('projects.dashboard.update', $this->project);
        $initial = $this->form($this->project, $this->owner);
        $this->put($url, $this->arranged($initial))->assertSessionHasNoErrors();
        $saved = $this->form($this->project, $this->owner);
        $this->put($url, $initial)->assertSessionHasErrors('revision');
        $this->put($url, ['reset' => '1'] + $initial)->assertSessionHasErrors('revision');
        foreach ([
            ['user_id' => 1], ['project_id' => 1], ['revision' => ''],
            ['blocks' => ['unknown' => $saved['blocks']['net_worth']]],
            ['blocks' => ['accounts' => ['position' => 1]]],
            ['blocks' => ['accounts' => ['position' => 13]]],
            ['blocks' => ['accounts' => ['visible' => 'yes']]],
            ['blocks' => ['accounts' => ['width' => 'huge']]],
            ['blocks' => ['month' => ['width' => 'half']]],
        ] as $invalid) {
            $this->put($url, array_replace_recursive($saved, $invalid))->assertSessionHasErrors();
        }
        $missing = $saved;
        unset($missing['blocks']['month']);
        $this->put($url, $missing)->assertSessionHasErrors();
        self::assertSame($saved, $this->form($this->project, $this->owner));
    }

    public function test_an_open_editor_cannot_outlive_project_access_or_archival(): void
    {
        $reader = $this->member('reader');
        $url = route('projects.dashboard.update', $this->project);
        $input = $this->arranged($this->form($this->project, $reader));
        $this->project->memberships()->where('user_id', $reader->id)->update(['removed_at' => now()]);
        $this->put($url, $input)->assertForbidden();
        $this->actingAs(User::factory()->create())->put($url, $input)->assertForbidden();
        $this->actingAs($this->owner)->put($url, $input)->assertSessionHasNoErrors();
        $this->project->update(['archived_at' => now()]);
        $this->get(route('projects.show', [$this->project, 'personalizar' => 1]))->assertOk()
            ->assertSeeText('modo de solo lectura')->assertDontSee('data-dashboard-open', false)
            ->assertDontSee('id="dashboard-editor"', false)->assertDontSee('data-dashboard-block="month"', false);
        $this->put($url, $input)->assertForbidden();
        $this->assertDatabaseCount('dashboard_preferences', 1);
    }

    public function test_the_editor_keeps_saved_cards_and_indicators_until_the_whole_layout_is_reset(): void
    {
        $layout = DashboardLayout::defaults();
        $layout['indicators'] = ['investment_rate'];
        $layout['blocks'][4]['width'] = 'half';
        $planning = new PersonalPlanning;
        $planning->saveLayout($this->project, $this->owner, $layout);
        $input = $this->arranged($this->form($this->project, $this->owner));
        $this->put(route('projects.dashboard.update', $this->project), $input)->assertSessionHasNoErrors();
        $saved = $planning->layout($this->project, $this->owner);
        self::assertEquals(array_slice($layout['blocks'], 4), array_slice($saved['blocks'], 4));
        self::assertSame(['investment_rate'], $saved['indicators']);

        $reset = ['reset' => '1'] + $this->form($this->project, $this->owner);
        $reset['blocks']['month']['position'] = '1';
        $this->put(route('projects.dashboard.update', $this->project), $reset)->assertSessionHasNoErrors();
        self::assertSame(DashboardLayout::defaults(), $planning->layout($this->project, $this->owner));
    }

    public function test_a_reader_can_select_indicators_but_cannot_submit_duplicates_unknown_or_empty_visible_sets(): void
    {
        $reader = $this->member('reader');
        $url = route('projects.dashboard.update', $this->project);
        $input = $this->form($this->project, $reader);
        $input['blocks']['indicators']['visible'] = '1';
        foreach ([[], ['unknown'], ['savings_rate', 'savings_rate'], ['bad' => 'savings_rate']] as $invalid) {
            $input['indicators'] = $invalid;
            $this->put($url, $input)->assertSessionHasErrors();
        }
        unset($input['indicators']);
        $this->put($url, $input)->assertSessionHasErrors('indicators');
        $this->assertDatabaseCount('dashboard_preferences', 0);
        $input['indicators'] = ['daily_expense', 'days_without_spending'];
        $this->put($url, $input)->assertSessionHasNoErrors();
        self::assertSame($input['indicators'], $this->form($this->project, $reader)['indicators']);
        self::assertSame(['monthly_savings', 'savings_rate'], $this->form($this->project, $this->owner)['indicators']);
        $this->assertDatabaseCount('statistics_preferences', 0);
    }
}
