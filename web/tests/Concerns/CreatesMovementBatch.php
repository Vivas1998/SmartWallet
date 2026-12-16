<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\FinancialAccount;
use App\Models\User;

trait CreatesMovementBatch
{
    use CreatesAdvanceScenario;

    private function account(string $name = 'Efectivo', string $type = 'cash', string $date = '2025-01-01'): FinancialAccount
    {
        return $this->project->financialAccounts()->create([
            'name' => $name, 'type' => $type, 'initial_balance_cents' => 10000, 'initial_balance_date' => $date,
            'position' => 3, 'color' => '#147d68', 'icon' => 'wallet',
            'created_by_user_id' => $this->owner->id, 'updated_by_user_id' => $this->owner->id,
        ]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $this->project->memberships()->create([
            'user_id' => $user->id, 'role' => $role, 'joined_at' => now(), 'added_by_user_id' => $this->owner->id,
        ]);

        return $user;
    }

    private function page(array $query = []): array
    {
        return $this->get(route('movements.index', [$this->project] + $query))->assertOk()->viewData('bulk');
    }

    private function requestFor(array $ids, ?array $page = null): array
    {
        return ['page_token' => ($page ?? $this->page())['token'], 'ids' => $ids];
    }

    private function preview(array $selection, array $changes)
    {
        return $this->postJson(route('movements.batch.preview', $this->project), $selection + ['changes' => $changes]);
    }
}
