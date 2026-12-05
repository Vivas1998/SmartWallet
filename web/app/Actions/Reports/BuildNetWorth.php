<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Enums\FinancialAccountType;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class BuildNetWorth
{
    private const POSITIVE = [
        'cash' => 'Cuentas corrientes y efectivo',
        'savings' => 'Ahorro',
        'investments' => 'Inversiones · capital aportado',
        'card_credit' => 'Tarjetas con saldo a favor',
    ];

    private const NEGATIVE = [
        'cards' => 'Deuda de tarjetas',
        'loans' => 'Capital pendiente de créditos',
        'overdrafts' => 'Cuentas con saldo negativo',
        'negative_investments' => 'Inversiones con aportación neta negativa',
    ];

    /**
     * Read bank entries and loan principal in the same MySQL snapshot. A payment
     * changes both, and mixing two snapshots would temporarily count it twice.
     *
     * @return array<string, mixed>
     */
    public function handle(Project $project, bool $includeArchived = false): array
    {
        $today = CarbonImmutable::today($project->timezone ?: 'Europe/Madrid');
        $date = $today->toDateString();

        [$accounts, $loans] = DB::transaction(fn () => [
            $project->financialAccounts()
                ->withSum(['entries as entries_total' => fn ($entries) => $entries
                    ->where('project_id', $project->id)
                    ->where('occurred_on', '<=', $date)], 'signed_amount_cents')
                ->orderBy('position')->orderBy('name')->get(),
            $project->loans()->where('remaining_cents', '>', 0)
                ->where('started_on', '<=', $date)->orderBy('name')
                ->get(['id', 'name', 'remaining_cents']),
        ]);

        $groups = array_fill_keys(array_keys(self::POSITIVE + self::NEGATIVE), []);
        $archivedCount = $futureCount = 0;
        foreach ($accounts as $account) {
            if ($account->initial_balance_date->toDateString() > $date) {
                if (! $account->archived_at || $includeArchived) {
                    $futureCount++;
                }

                continue;
            }

            $balance = $account->currentBalanceCents();
            if ($account->archived_at) {
                if ($balance === 0) {
                    continue;
                }
                $archivedCount++;
                if (! $includeArchived) {
                    continue;
                }
            }

            // Card balances represent the amount owed. An overpayment is an asset.
            $group = match ($account->type) {
                FinancialAccountType::CreditCard => $balance < 0 ? 'card_credit' : 'cards',
                FinancialAccountType::ExternalInvestment => $balance < 0 ? 'negative_investments' : 'investments',
                FinancialAccountType::Savings => $balance < 0 ? 'overdrafts' : 'savings',
                FinancialAccountType::Checking, FinancialAccountType::Cash => $balance < 0 ? 'overdrafts' : 'cash',
            };
            $groups[$group][] = [
                'name' => $account->name,
                'amount' => abs($balance),
                'archived' => $account->archived_at !== null,
            ];
        }
        foreach ($loans as $loan) {
            $groups['loans'][] = ['name' => $loan->name, 'amount' => $loan->remaining_cents, 'loan_id' => $loan->id];
        }

        $groups = array_filter($groups);
        $totals = array_map(fn (array $items): int => array_sum(array_column($items, 'amount')), $groups);
        $positive = array_sum(array_intersect_key($totals, self::POSITIVE));
        $negative = array_sum(array_intersect_key($totals, self::NEGATIVE));

        return [
            'today' => $today,
            'activeAccounts' => $accounts->whereNull('archived_at'),
            'positiveGroups' => array_intersect_key(self::POSITIVE, $groups),
            'negativeGroups' => array_intersect_key(self::NEGATIVE, $groups),
            'groups' => $groups,
            'totals' => $totals,
            'positive_cents' => $positive,
            'negative_cents' => $negative,
            'net_cents' => $positive - $negative,
            'archivedCount' => $archivedCount,
            'includeArchived' => $includeArchived,
            'futureCount' => $futureCount,
        ];
    }
}
