<?php

declare(strict_types=1);

namespace App\Enums;

enum FundEntryKind: string
{
    case Scheduled = 'scheduled';
    case Manual = 'manual';
    case Release = 'release';
    case Leftover = 'leftover';
    case CarryOut = 'carry_out';
    case CarryIn = 'carry_in';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Cuota automática',
            self::Manual => 'Reserva manual',
            self::Release => 'Liberación',
            self::Leftover => 'Sobrante del cierre',
            self::CarryOut => 'Saldo enviado al ciclo siguiente',
            self::CarryIn => 'Saldo inicial del ciclo anterior',
        };
    }

    public function signedCents(int $amount): int
    {
        return in_array($this, [self::Release, self::CarryOut], true) ? -$amount : $amount;
    }
}
