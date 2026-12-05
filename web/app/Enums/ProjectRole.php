<?php

declare(strict_types=1);

namespace App\Enums;

enum ProjectRole: string
{
    case Owner = 'owner';
    case Administrator = 'administrator';
    case Member = 'member';
    case Reader = 'reader';

    /** @return list<self> */
    public static function assignable(): array
    {
        return [self::Member, self::Reader, self::Administrator];
    }

    public function canAdminister(): bool
    {
        return in_array($this, [self::Owner, self::Administrator], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Propietario',
            self::Administrator => 'Administrador',
            self::Member => 'Miembro',
            self::Reader => 'Lector',
        };
    }
}
