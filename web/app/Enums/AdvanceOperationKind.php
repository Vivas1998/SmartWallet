<?php

declare(strict_types=1);

namespace App\Enums;

enum AdvanceOperationKind: string
{
    case Reimbursement = 'reimbursement';
    case LinkedIncome = 'linked_income';
    case Contribution = 'contribution';
    case DifferencePayment = 'difference_payment';
    case AssumedExpense = 'assumed_expense';

    public function label(): string
    {
        return match ($this) {
            self::Reimbursement => 'Reembolso',
            self::LinkedIncome => 'Ingreso vinculado',
            self::Contribution => 'Aportación compensada',
            self::DifferencePayment => 'Pago de diferencia',
            self::AssumedExpense => 'Asumido como gasto',
        };
    }
}
