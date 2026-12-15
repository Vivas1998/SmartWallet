<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Actions\Advances\AdvanceBalances;
use App\Enums\FinancialAccountType;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class BuildNetWorth
{
    private const POSITIVE = [
        'cash' => 'Cuentas corrientes y efectivo',
        'savings' => 'Ahorro',
        'investments' => 'Inversiones · capital aportado',
        'card_credit' => 'Tarjetas con saldo a favor',
        'advances' => 'Adelantos por recuperar',
    ];

    private const NEGATIVE = [
        'cards' => 'Deuda de tarjetas',
        'loans' => 'Capital pendiente de créditos',
        'overdrafts' => 'Cuentas con saldo negativo',
        'negative_investments' => 'Inversiones con aportación neta negativa',
    ];

    public function __construct(private AdvanceBalances $advances) {}

    /**
     * Leer cuentas, créditos y adelantos en la misma instantánea. Un cobro reduce
     * el pendiente al mismo tiempo que aumenta la cuenta.
     *
     * @return array<string, mixed>
     */
    public function handle(Project $project, bool $includeArchived = false, ?User $viewer = null): array
    {
        $today = CarbonImmutable::today($project->timezone ?: 'Europe/Madrid');
        $date = $today->toDateString();

        [$accounts, $loans, $pending, $includeAdvances] = DB::transaction(fn () => [
            $project->financialAccounts()
                ->withSum(['entries as entries_total' => fn ($entries) => $entries
                    ->where('project_id', $project->id)
                    ->where('occurred_on', '<=', $date)], 'signed_amount_cents')
                ->orderBy('position')->orderBy('name')->get(),
            $project->loans()->where('remaining_cents', '>', 0)
                ->where('started_on', '<=', $date)->orderBy('name')
                ->get(['id', 'name', 'remaining_cents']),
            $this->advances->outstanding($project, $today),
            $viewer && $this->advances->includedInNetWorth($project, $viewer),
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

        if ($includeAdvances && $pending > 0) {
            $groups['advances'][] = ['name' => 'Pendiente de recuperar', 'amount' => $pending];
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
            'without_advances_cents' => $positive - $negative - ($includeAdvances ? $pending : 0),
            'pending_cents' => $pending,
            'includeAdvances' => $includeAdvances,
            'archivedCount' => $archivedCount,
            'includeArchived' => $includeArchived,
            'futureCount' => $futureCount,
        ];
    }
}
