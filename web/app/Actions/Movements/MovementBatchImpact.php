<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Actions\Budgets\MonthlySpending;
use App\Actions\Budgets\ResolveMonthlyBudget;
use App\Enums\FinancialAccountType;
use App\Enums\MovementType;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final readonly class MovementBatchImpact
{
    public function __construct(
        private RebuildMovementEntries $entries,
        private MonthlySpending $spending,
        private ResolveMonthlyBudget $budgets,
    ) {}

    public function accounts(Project $project, Collection $changes): array
    {
        $deltas = [];
        foreach ($changes as $row) {
            $movement = $row['movement'];
            $from = $movement->account;
            $to = $row['account'];
            if ($from->is($to)) {
                continue;
            }

            $deltas[$from->id] = ($deltas[$from->id] ?? 0) - $this->entries->manualAmount($movement, $from);
            $deltas[$to->id] = ($deltas[$to->id] ?? 0) + $this->entries->manualAmount($movement, $to);
        }

        $balances = [];
        $accounts = $project->financialAccounts()->whereKey(array_keys($deltas))
            ->withSum('entries as entries_total', 'signed_amount_cents')->orderBy('position')->get();
        foreach ($accounts as $account) {
            $before = $account->currentBalanceCents();
            $balances[] = [
                'name' => $account->name, 'debt' => $account->type === FinancialAccountType::CreditCard,
                'before' => $before, 'after' => $before + $deltas[$account->id],
            ];
        }

        return $balances;
    }

    /** Las categorías y el total mensual solo reciben la parte sin cubrir. */
    public function budgets(Project $project, Collection $changes): array
    {
        $expenses = $changes->filter(fn ($row) => $row['movement']->type === MovementType::Expense)
            ->groupBy(fn ($row) => $row['movement']->occurred_on->format('Y-m'));
        $months = [];
        foreach ($expenses as $key => $rows) {
            $month = CarbonImmutable::parse($key.'-01', 'Europe/Madrid');
            $budget = $this->budgets->preview($project, $month);
            $limits = $budget->limits->pluck('limit_cents', 'category_id');
            $usage = $this->spending->handle($project, $month);
            $deltas = [];
            $selected = 0;
            $after = 0;
            foreach ($rows as $row) {
                $movement = $row['movement'];
                $amount = $movement->budget_amount_cents ?? $movement->amount_cents;
                $oldAmount = $amount - ($movement->budgetLink?->covered_cents ?? 0);
                $newAmount = $amount - $row['covered'];
                $selected += $oldAmount;
                $after += $newAmount;
                foreach ([[$movement->category, $movement->subcategory, -$oldAmount], [$row['category'], $row['subcategory'], $newAmount]] as [$parent, $child, $delta]) {
                    foreach (array_filter([$parent, $child]) as $category) {
                        $id = $category->id;
                        $spent = $category->parent_id ? $usage['spentBySubcategory'] : $usage['spentByCategory'];
                        $before = $spent[$id] ?? 0;
                        $deltas[$id] ??= [
                            'name' => $category->parent_id ? $parent->name.' / '.$category->name : $category->name,
                            'before' => $before, 'after' => $before, 'limit' => $limits[$id] ?? null,
                        ];
                        $deltas[$id]['after'] += $delta;
                    }
                }
            }
            $months[$key] = [
                'month' => $month->format('m/Y'), 'selected' => $selected,
                'total' => $usage['spentCents'], 'limit' => $budget->total_limit_cents,
                'after' => $usage['spentCents'] + $after - $selected, 'selectedAfter' => $after,
                'categories' => array_filter($deltas, fn ($item) => $item['before'] !== $item['after']),
            ];
        }

        return $months;
    }

    /** Compara entre sí los valores finales y excluye del histórico el estado previo del lote. */
    public function duplicates(Project $project, Collection $proposals): array
    {
        $groups = $proposals->groupBy(fn ($row) => $this->key(
            $row['category']->id, $row['subcategory']?->id, $row['movement']->occurred_on->toDateString(), $row['movement']->amount_cents,
        ));
        $outside = $project->movements()->whereNull('trashed_at')->whereIn('type', [MovementType::Expense, MovementType::Income])
            ->whereNotIn('id', $proposals->pluck('movement.id'))
            ->where(function ($query) use ($groups) {
                foreach ($groups as $group) {
                    $row = $group->first();
                    $query->orWhere(fn ($q) => $q->where('occurred_on', $row['movement']->occurred_on->toDateString())
                        ->where('amount_cents', $row['movement']->amount_cents)
                        ->where('category_id', $row['category']->id)->where('subcategory_id', $row['subcategory']?->id));
                }
            })
            ->selectRaw('category_id, subcategory_id, occurred_on, amount_cents, COUNT(*) as matches_count, MIN(concept) as example')
            ->groupBy('category_id', 'subcategory_id', 'occurred_on', 'amount_cents')->toBase()->get()
            ->keyBy(fn ($row) => $this->key($row->category_id, $row->subcategory_id, $row->occurred_on, $row->amount_cents));

        $duplicates = [];
        foreach ($groups as $key => $group) {
            if ($group->count() === 1 && ! isset($outside[$key])) {
                continue;
            }
            foreach ($group as $row) {
                $duplicates[$row['movement']->id] = [
                    'inside' => $group->pluck('movement')->reject(fn ($m) => $m->is($row['movement']))->pluck('concept')->all(),
                    'outside' => (int) ($outside[$key]->matches_count ?? 0),
                    'example' => $outside[$key]->example ?? null,
                ];
            }
        }

        return $duplicates;
    }

    private function key(int $category, ?int $subcategory, string $date, int $cents): string
    {
        return implode('|', [$category, $subcategory, $date, $cents]);
    }
}
