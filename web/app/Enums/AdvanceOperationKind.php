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
    case TransferSent = 'transfer_sent';
    case TransferReceived = 'transfer_received';

    public function isTransfer(): bool
    {
        return $this === self::TransferSent || $this === self::TransferReceived;
    }

    public function label(): string
    {
        return match ($this) {
            self::Reimbursement => 'Reembolso',
            self::LinkedIncome => 'Ingreso vinculado',
            self::Contribution => 'Aportación compensada',
            self::DifferencePayment => 'Pago de diferencia',
            self::AssumedExpense => 'Asumido como gasto',
            self::TransferSent => 'Reembolso enviado entre proyectos',
            self::TransferReceived => 'Reembolso recibido entre proyectos',
        };
    }
}
