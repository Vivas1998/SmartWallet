<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Actions\Advances\AdvanceLedger;
use App\Actions\Advances\AdvancePosting;
use App\Actions\Movements\RebuildMovementEntries;
use App\Actions\Projects\CreateProject;
use App\Actions\Reports\BuildFinancialReport;
use App\Enums\AdvanceOperationKind as Kind;
use App\Models\Advance;
use App\Models\AdvanceOperation;
use App\Models\AdvanceParty;
use App\Models\Category;
use App\Models\FinancialAccount;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

trait CreatesAdvanceScenario
{
    private Project $project;

    private User $owner;

    private AdvanceParty $party;

    private FinancialAccount $bank;

    private Category $category;

    private AdvanceLedger $ledger;

    private BuildFinancialReport $reports;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2025-12-01 12:00', 'Europe/Madrid'));
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
        $this->project = app(CreateProject::class)->handle($this->owner, [
            'name' => 'Personal', 'color' => '#147d68', 'icon' => 'home',
            'account_name' => 'Banco', 'account_type' => 'checking',
            'initial_balance' => '2000', 'initial_balance_date' => '2025-01-01', 'monthly_budget' => '1000',
        ]);
        $this->bank = $this->project->financialAccounts()->sole();
        $this->category = $this->project->categories()->where('type', 'expense')->whereNull('parent_id')->firstOrFail();
        $this->party = $this->project->advanceParties()->create(['name' => 'Cuenta común', 'created_by_user_id' => $this->owner->id]);
        $this->ledger = app(AdvanceLedger::class);
        $this->reports = app(BuildFinancialReport::class);
        $this->travelTo(CarbonImmutable::parse('2026-02-20 12:00', 'Europe/Madrid'));
    }

    private function movement(int $amount, string $date, string $type = 'expense', ?FinancialAccount $account = null): Movement
    {
        $movement = $this->project->movements()->create([
            'type' => $type, 'amount_cents' => $amount, 'occurred_on' => $date, 'concept' => 'Compra',
            'financial_account_id' => ($account ?? $this->bank)->id, 'category_id' => $this->category->id,
            'paid_by_user_id' => $this->owner->id, 'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
        app(RebuildMovementEntries::class)->handle($movement);

        return $movement;
    }

    private function advance(int $amount, string $date = '2025-12-01', ?int $paid = null): Advance
    {
        $expense = $this->movement($paid ?? $amount, $date);

        return $this->ledger->register($this->project, $this->owner, $this->party->id, $expense->id, $amount);
    }

    private function record(Kind $kind, int $amount, string $date = '2026-01-10', ...$options): AdvanceOperation
    {
        $post = new AdvancePosting($kind, $amount, CarbonImmutable::parse($date), 'Compensación', (string) Str::uuid(), ...$options);

        return $this->ledger->post($this->project, $this->owner, $this->party->id, $post);
    }
}
