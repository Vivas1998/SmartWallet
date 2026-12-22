<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Projects\CreateProject;
use App\Actions\Reports\Statistics\StatisticsMonth;
use App\Enums\AdvanceOperationKind;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAdvanceScenario;
use Tests\TestCase;

class TransferReimbursementTest extends TestCase
{
    use CreatesAdvanceScenario;
    use RefreshDatabase;

    private Project $home;

    private function meals(): array
    {
        $this->home = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Hogar', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Cuenta conjunta', 'account_type' => 'checking',
            'initial_balance' => '1500', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $first = $this->advance(15000, '2026-02-01');
        $first->movement->update(['concept' => 'Restaurante privado']);
        $second = $this->advance(10000, '2026-02-02');

        return [$first, $second];
    }

    private function send(string $amount = '250', string $purpose = 'reimbursement')
    {
        return $this->post(route('project-transfers.store', $this->home), [
            'source_id' => $this->home->financialAccounts()->sole()->id, 'target_id' => $this->bank->id,
            'concept' => 'Dos comidas', 'amount' => $amount, 'start_on' => '2026-02-04', 'purpose' => $purpose,
        ]);
    }

    private function review(string $token, array $data = [])
    {
        return $this->post(route('project-transfers.review', $this->home), $data + [
            'token' => $token, 'party_id' => $this->party->id, 'distribution' => 'auto',
        ]);
    }

    private function confirm(string $token)
    {
        return $this->post(route('project-transfers.confirm', $this->home), ['token' => $token]);
    }

    public function test_two_meals_are_one_transfer_and_one_charge_with_two_allocations(): void
    {
        [$first, $second] = $this->meals();
        $child = $this->home->categories()->where('type', 'expense')->whereNotNull('parent_id')->firstOrFail();
        $form = $this->send()->assertOk()->assertSee('Restaurante privado')->assertSee('250,00 €');
        $preview = $this->review($form->viewData('token'), [
            'consume_budget' => '1', 'budget_month' => '2026-02', 'category_id' => $child->parent_id, 'subcategory_id' => $child->id,
        ])->assertOk()->assertSee('Confirmar reembolso')->assertSee('150,00 €')->assertSee('100,00 €');
        self::assertSame(0, $this->home->movements()->count());
        $this->confirm($preview->viewData('token'))->assertRedirect()->assertSessionHasNoErrors();

        $sent = $this->home->movements()->sole();
        $received = $this->project->movements()->whereNotNull('transfer_pair')->sole();
        self::assertSame($sent->transfer_pair, $received->transfer_pair);
        self::assertSame(200000, $this->bank->currentBalanceCents());
        self::assertSame(125000, $this->home->financialAccounts()->sole()->currentBalanceCents());
        self::assertSame([$first->id => 15000, $second->id => 10000],
            $received->advanceOperations()->sole()->allocations()->orderBy('id')->pluck('amount_cents', 'advance_id')->all());
        $personal = $this->reports->month($this->project, CarbonImmutable::today());
        self::assertSame(0, $personal['expense_cents']);
        self::assertSame(0, $personal['income_cents']);
        self::assertSame(0, $personal['advances']['closing']);
        self::assertSame(25000, $personal['advances']['collected']);
        self::assertSame(25000, $this->reports->year($this->home, 2026)['expense_cents']);
        $before = StatisticsMonth::through(CarbonImmutable::now(), 3);
        $after = StatisticsMonth::through(CarbonImmutable::now(), 4);
        self::assertSame(0, $this->reports->statistics($this->home, $this->owner, $before)['consumed_cents']);
        self::assertSame(25000, $this->reports->statistics($this->home, $this->owner, $after)['consumed_cents']);
        $paymentDate = CarbonImmutable::parse('2026-02-04', 'Europe/Madrid');
        self::assertSame(25000, $this->reports->interval($this->home, $this->owner, $paymentDate, $paymentDate)['consumed_cents']);
        self::assertSame(0, $this->reports->interval($this->home, $this->owner, $paymentDate->addDay(), CarbonImmutable::today('Europe/Madrid'))['consumed_cents']);
        self::assertSame(25000, $this->reports->statistics($this->project, $this->owner, $before)['advances']['closing']);
        $settled = $this->reports->statistics($this->project, $this->owner, $after);
        self::assertSame(0, $settled['advances']['closing']);
        self::assertSame(0, $settled['income_cents']);
        self::assertSame(0, $settled['expense_cents']);
        $flow = $this->get(route('reports.money-flow', [$this->home, 'group' => 'reimbursed']))->assertOk()
            ->assertViewHas('balanced', true)->assertSee('Dos comidas')->assertDontSee('Restaurante privado');
        self::assertSame(-25000, $flow->viewData('change'));
        self::assertSame(25000, $flow->viewData('rows')['reimbursed']['consumed']);
        self::assertCount(1, $flow->viewData('entries'));
        $this->get(route('reports.money-flow', [$this->project, 'group' => 'recovered']))->assertOk()
            ->assertViewHas('balanced', true)->assertViewHas('change', 0)
            ->assertViewHas('rows', fn ($rows) => $rows['recovered']['cash'] === 25000 && $rows['advances']['consumed'] === 0);
        $expense = $this->get(route('reports.spending', $this->home))->assertOk()
            ->assertDontSee('Restaurante privado')->viewData('analysis')['categories']->sole();
        self::assertSame(25000, $expense['current']['other_cents']);
        self::assertSame(0, $expense['current']['total_purchases']);
        self::assertSame(25000, $expense['subcategories']->sole()['current']['net_cents']);
        self::assertSame($child->name, $expense['subcategories']->sole()['name']);
        $detail = $this->get(route('reports.detail', [$this->home, 'metric' => 'other_cents', 'source' => 'spending',
            'item' => 0, 'group' => $child->parent_id, 'child' => $child->id,
        ]))->assertOk()->assertSee('Reembolso enviado entre proyectos')->assertDontSee('Restaurante privado');
        self::assertSame(25000, (int) $detail->viewData('entries')->sole()->amount);
        $this->get(route('reports.detail', [$this->project, 'source' => 'spending', 'metric' => 'expense_cents',
            'item' => 0, 'group' => $child->parent_id, 'child' => $child->id,
        ]))->assertNotFound();
        $repaid = $this->get(route('reports.spending', $this->project))->assertOk()->viewData('analysis')['summary']['current'];
        self::assertSame(0, $repaid['total_purchases']);
        self::assertSame(0, $repaid['net_cents']);
        $this->get(route('budgets.index', $this->home))->assertOk()->assertViewHas('spentCents', 25000)
            ->assertViewHas('spentBySubcategory', fn ($spent) => $spent[$child->id] === 25000);
        foreach ([$this->home, $this->project] as $project) {
            foreach (['reports.monthly', 'movements.index', 'project-transfers.index', 'advances.history', 'advances.index'] as $route) {
                $page = $this->get(route($route, $project))->assertOk();
                if ($project->is($this->home)) {
                    $page->assertDontSee('Restaurante privado');
                }
            }
        }
        $this->get(route('advances.show', [$this->project, $this->party]))->assertOk()->assertSee('250,00 €');
        $this->confirm($preview->viewData('token'))->assertSessionHasErrors();
        self::assertSame(1, $this->home->movements()->count());
    }

    public function test_link_and_unlink_existing_transfer_preserves_bank_entries_and_reopens_both(): void
    {
        $this->meals();
        $this->send('200', 'ordinary')->assertRedirect()->assertSessionHasNoErrors();
        $sent = $this->home->movements()->sole();
        $url = route('project-transfers.reimbursement', [$this->home, $sent]);
        $preview = $this->review($this->get($url)->assertOk()->viewData('token'))->assertSee('Quedará pendiente 50,00 €');
        $this->confirm($preview->viewData('token'))->assertSessionHasNoErrors();
        self::assertSame(5000, $this->reports->year($this->project, 2026)['advances']['closing']);
        self::assertSame(0, $this->reports->year($this->home, 2026)['expense_cents']);
        $change = route('project-transfers.change', [$this->home, $sent]);
        foreach (['updated', 'trashed'] as $action) {
            $this->patch($change, ['action' => $action, 'concept' => 'Cambio', 'amount' => '120'])->assertSessionHasErrors('movement');
        }
        $unlink = $this->get($url)->assertOk()->assertSee('Desvincular y conservar transferencia');
        $this->confirm($unlink->viewData('token'))->assertRedirect();
        self::assertSame(25000, $this->reports->year($this->project, 2026)['advances']['closing']);
        self::assertSame($sent->id, $this->home->movements()->sole()->id);
        self::assertSame(195000, $this->bank->currentBalanceCents());
        self::assertSame(130000, $this->home->financialAccounts()->sole()->currentBalanceCents());
        $this->patch($change, ['action' => 'trashed'])->assertRedirect();
        self::assertNotNull($sent->refresh()->trashed_at);
        $this->patch($change, ['action' => 'restored'])->assertRedirect();
        self::assertNull($sent->refresh()->trashed_at);
        self::assertSame(0, $sent->advanceOperations()->whereNull('voided_at')->count());
    }

    public function test_manual_split_and_another_budget_month_with_no_double_charge(): void
    {
        [$first, $second] = $this->meals();
        $category = $this->home->categories()->where('type', 'expense')->whereNull('parent_id')->firstOrFail();
        $form = $this->send('125,50');
        $preview = $this->review($form->viewData('token'), [
            'distribution' => 'manual', 'parts' => [$first->id => '25,50', $second->id => '100'],
            'consume_budget' => '1', 'budget_month' => '2026-01', 'category_id' => $category->id,
        ])->assertOk()->assertSee('Quedará pendiente 124,50 €');
        $this->confirm($preview->viewData('token'))->assertSessionHasNoErrors();
        $jan = CarbonImmutable::parse('2026-01-01');
        self::assertSame(12550, $this->reports->month($this->home, $jan)['expense_cents']);
        $adjusted = $this->reports->statistics($this->home, $this->owner, StatisticsMonth::through($jan, 13));
        self::assertSame(12550, $adjusted['consumed_cents']);
        self::assertSame(0, $adjusted['sent_cents']);
        self::assertSame(0, $this->reports->interval($this->home, $this->owner, $jan->addDay(), $jan->addDays(12))['consumed_cents']);
        $bank = $this->reports->statistics($this->home, $this->owner, StatisticsMonth::through(CarbonImmutable::today(), 4));
        self::assertSame(0, $bank['consumed_cents']);
        self::assertSame(12550, $bank['sent_cents']);
        $this->get(route('reports.money-flow', [$this->home, 'month' => '2026-01', 'group' => 'adjustments']))
            ->assertOk()->assertViewHas('balanced', true)->assertViewHas('change', 0)
            ->assertSee('Imputado a 01/2026')->assertViewHas('rows', fn ($rows) => $rows['adjustments']['consumed'] === 12550);
        $this->get(route('reports.money-flow', [$this->home, 'month' => '2026-02', 'group' => 'reimbursed']))
            ->assertOk()->assertViewHas('balanced', true)->assertViewHas('change', -12550)
            ->assertSee('Imputado a 01/2026')->assertViewHas('rows', fn ($rows) => $rows['reimbursed']['consumed'] === 0);
        self::assertSame(0, $this->reports->month($this->home, CarbonImmutable::today())['expense_cents']);
        self::assertSame(12450, $this->reports->year($this->project, 2026)['advances']['closing']);
        $this->get(route('reports.monthly', [$this->home, 'month' => '2026-01']))->assertOk()->assertSee('Dos comidas');
        $sent = $this->home->movements()->sole();
        $undo = $this->get(route('project-transfers.reimbursement', [$this->home, $sent]))->assertOk();
        $this->confirm($undo->viewData('token'))->assertSessionHasNoErrors();
        self::assertSame(0, $this->reports->month($this->home, $jan)['expense_cents']);
    }

    public function test_invalid_allocations_and_foreign_categories_are_rejected_before_writing(): void
    {
        [$first] = $this->meals();
        $token = $this->send()->viewData('token');
        foreach ([[$first->id => '150'], [$first->id => '250'], [123456 => '250']] as $parts) {
            $this->review($token, ['distribution' => 'manual', 'parts' => $parts])->assertViewIs('movements.reimbursement');
        }
        $this->review($token, ['consume_budget' => '1', 'budget_month' => '2026-02', 'category_id' => $this->category->id])
            ->assertViewIs('movements.reimbursement');
        $this->confirm($token)->assertStatus(419);
        self::assertSame(0, $this->home->movements()->count());
    }

    public function test_another_collection_after_review_prevents_the_entire_transfer(): void
    {
        $this->meals();
        $preview = $this->review($this->send()->viewData('token'));
        $this->record(AdvanceOperationKind::AssumedExpense, 100, '2026-02-03',
            budgetMonth: CarbonImmutable::today(), categoryId: $this->category->id);
        $this->confirm($preview->viewData('token'))->assertSessionHasErrors();
        self::assertSame(0, $this->home->movements()->count());
        self::assertSame(0, $this->project->movements()->whereNotNull('transfer_pair')->count());
    }

    public function test_member_with_access_only_to_sender_cannot_inspect_or_link_advances(): void
    {
        $this->meals();
        $this->send('250', 'ordinary');
        $member = User::factory()->create();
        $this->home->memberships()->create(['user_id' => $member->id, 'role' => 'member', 'joined_at' => now(), 'added_by_user_id' => $this->owner->id]);
        $this->actingAs($member);
        $this->get(route('project-transfers.index', $this->home))->assertOk()->assertDontSee('Vincular a adelantos')->assertDontSee('Restaurante privado');
        $this->get(route('project-transfers.reimbursement', [$this->home, $this->home->movements()->sole()]))->assertForbidden();
        $this->send()->assertForbidden();
    }

    public function test_competing_reviews_and_direct_cancellation_cannot_change_a_settled_pair(): void
    {
        $this->meals();
        $this->send('250', 'ordinary')->assertRedirect();
        $sent = $this->home->movements()->sole();
        $url = route('project-transfers.reimbursement', [$this->home, $sent]);
        $member = User::factory()->create();
        foreach ([$this->home, $this->project] as $project) {
            $project->memberships()->create(['user_id' => $member->id, 'role' => 'member', 'joined_at' => now(), 'added_by_user_id' => $this->owner->id]);
        }
        $first = $this->review($this->get($url)->viewData('token'))->viewData('token');
        $this->actingAs($member);
        $second = $this->review($this->get($url)->viewData('token'))->viewData('token');
        $this->actingAs($this->owner);
        $this->confirm($first)->assertSessionHasNoErrors();
        $this->actingAs($member);
        $this->confirm($second)->assertSessionHasErrors('movement');
        $charge = $sent->advanceOperations()->sole();
        $this->get(route('advances.review', [$this->home, $charge]))->assertSessionHasErrors('operation');
        $this->post(route('advances.cancel', [$this->home, $charge]), ['snapshot' => str_repeat('0', 64)])
            ->assertSessionHasErrors('operation');
        self::assertNull($charge->refresh()->voided_at);
        self::assertSame(2, $this->project->advanceOperations()->sole()->allocations()->count());
        $undo = $this->get($url)->assertOk()->viewData('token');
        $this->project->memberships()->where('user_id', $member->id)->update(['role' => 'reader']);
        $this->confirm($undo)->assertForbidden();
        self::assertSame(0, $this->reports->year($this->project, 2026)['advances']['closing']);
    }

    public function test_link_from_destination_and_reject_a_future_advance_or_replayed_review(): void
    {
        $this->meals();
        $future = $this->advance(25000, '2026-02-05');
        $this->send('250', 'ordinary')->assertRedirect();
        $received = $this->project->movements()->whereNotNull('transfer_pair')->sole();
        $token = $this->get(route('project-transfers.reimbursement', [$this->project, $received]))->assertOk()->viewData('token');
        $review = route('project-transfers.review', $this->project);
        $this->post($review, ['token' => $token, 'party_id' => $this->party->id, 'distribution' => 'manual',
            'parts' => [$future->id => '250']])->assertViewIs('movements.reimbursement');
        $preview = $this->post($review, ['token' => $token, 'party_id' => $this->party->id, 'distribution' => 'auto']);
        $data = ['token' => $preview->viewData('token')];
        $this->post(route('project-transfers.confirm', $this->home), $data)->assertStatus(419);
        $this->post(route('project-transfers.confirm', $this->project), $data)->assertSessionHasNoErrors();
        self::assertSame(0, $future->activeAllocations()->count());
        self::assertSame(25000, $this->reports->year($this->project, 2026)['advances']['closing']);
        self::assertSame(1, $this->home->movements()->count());
        $migration = require database_path('migrations/2026_12_20_000100_add_transfer_reimbursements.php');
        $this->assertThrows(fn () => $migration->down(), \RuntimeException::class);
    }
}
