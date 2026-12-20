<?php

declare(strict_types=1);

namespace App\Actions\Budgets;

use App\Actions\Advances\AdvanceBalances;
use App\Enums\MovementType;
use App\Models\Project;
use Carbon\CarbonImmutable;

final readonly class MonthlySpending
{
    public function __construct(private AdvanceBalances $advances, private FundActivity $activity) {}

    public function handle(Project $project, CarbonImmutable $month): array
    {
        $expense = MovementType::Expense->value;
        $refund = MovementType::Refund->value;
        $spentRows = $project->movements()
            ->whereNull('trashed_at')
            ->whereIn('type', [$expense, $refund])
            ->whereBetween('occurred_on', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])
            ->selectRaw("category_id, subcategory_id, SUM(CASE WHEN type = '{$expense}' THEN COALESCE(budget_amount_cents, amount_cents) ELSE -amount_cents END) as total_cents")
            ->groupBy('category_id', 'subcategory_id')
            ->get();

        $charges = $this->advances->charges([$project->id], $month, $month)
            ->selectRaw('op.category_id, op.subcategory_id, SUM(op.amount_cents) as total_cents')
            ->groupBy('op.category_id', 'op.subcategory_id')->get();
        [$adjustments, $funds] = $this->activity->month($project, $month);
        $ordinary = $spentRows->concat($charges);
        $spentByCategory = collect();
        $spentBySubcategory = collect();
        $spentWithoutSubcategory = collect();
        $spentCents = 0;

        foreach ($ordinary->concat($adjustments) as $row) {
            $value = (int) $row->total_cents;
            $spentCents += $value;

            if ($row->category_id === null) {
                continue;
            }

            $categoryId = (int) $row->category_id;
            $spentByCategory[$categoryId] = (int) ($spentByCategory[$categoryId] ?? 0) + $value;

            if ($row->subcategory_id === null) {
                $spentWithoutSubcategory[$categoryId] = (int) ($spentWithoutSubcategory[$categoryId] ?? 0) + $value;
            } else {
                $subcategoryId = (int) $row->subcategory_id;
                $spentBySubcategory[$subcategoryId] = (int) ($spentBySubcategory[$subcategoryId] ?? 0) + $value;
            }
        }

        return [
            'spentByCategory' => $spentByCategory,
            'spentBySubcategory' => $spentBySubcategory,
            'spentWithoutSubcategory' => $spentWithoutSubcategory,
            'baseCents' => (int) $ordinary->sum('total_cents'),
            'funds' => $funds,
            'spentCents' => $spentCents,
            'advanceCharges' => (int) $charges->sum('total_cents'),
        ];
    }
}
