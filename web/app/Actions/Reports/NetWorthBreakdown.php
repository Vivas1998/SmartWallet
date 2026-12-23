<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Enums\FinancialAccountType;
use App\Models\FinancialAccount;
use App\Models\Loan;

/** Clasificación común al patrimonio actual y a cada cierre histórico. Importes en céntimos. */
final class NetWorthBreakdown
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

    private array $groups;

    private int $archivedCount = 0;

    private int $futureCount = 0;

    public function __construct(private readonly string $date, private readonly bool $includeArchived)
    {
        $this->groups = array_fill_keys(array_keys(self::POSITIVE + self::NEGATIVE), []);
    }

    public function account(FinancialAccount $account, int $balance): void
    {
        $archived = $account->getRawOriginal('archived_at') !== null;
        if ($account->getRawOriginal('initial_balance_date') > $this->date) {
            if (! $archived || $this->includeArchived) {
                $this->futureCount++;
            }

            return;
        }

        if ($archived) {
            if ($balance === 0) {
                return;
            }
            $this->archivedCount++;
            if (! $this->includeArchived) {
                return;
            }
        }

        // En una tarjeta el saldo positivo indica deuda y el negativo es saldo a favor.
        $group = match ($account->type) {
            FinancialAccountType::CreditCard => $balance < 0 ? 'card_credit' : 'cards',
            FinancialAccountType::ExternalInvestment => $balance < 0 ? 'negative_investments' : 'investments',
            FinancialAccountType::Savings => $balance < 0 ? 'overdrafts' : 'savings',
            FinancialAccountType::Checking, FinancialAccountType::Cash => $balance < 0 ? 'overdrafts' : 'cash',
        };
        $this->groups[$group][] = [
            'account_id' => $account->id,
            'name' => $account->name,
            'amount' => abs($balance),
            'archived' => $archived,
        ];
    }

    public function loan(Loan $loan, int $remaining): void
    {
        if ($remaining > 0) {
            $this->groups['loans'][] = ['name' => $loan->name, 'amount' => $remaining, 'loan_id' => $loan->id];
        }
    }

    public function result(int $pending, bool $includeAdvances): array
    {
        $groups = $this->groups;
        if ($includeAdvances && $pending > 0) {
            $groups['advances'][] = ['name' => 'Pendiente de recuperar', 'amount' => $pending];
        }
        $groups = array_filter($groups);
        $totals = array_map(fn (array $items): int => array_sum(array_column($items, 'amount')), $groups);
        $positive = array_sum(array_intersect_key($totals, self::POSITIVE));
        $negative = array_sum(array_intersect_key($totals, self::NEGATIVE));

        return [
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
            'archivedCount' => $this->archivedCount,
            'includeArchived' => $this->includeArchived,
            'futureCount' => $this->futureCount,
        ];
    }
}
