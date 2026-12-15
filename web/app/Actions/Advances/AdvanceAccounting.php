<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use Illuminate\Validation\ValidationException;

final class AdvanceAccounting
{
    /** La parte propia nunca puede quedar por debajo de lo devuelto por el comercio. */
    public function ownShare(int $paid, int $advanced, int $applied = 0, int $refunded = 0): int
    {
        if ($advanced <= 0 || $advanced > $paid || $applied < 0 || $refunded < 0 || $advanced < $applied || $refunded > $paid - $advanced) {
            throw ValidationException::withMessages([
                'advance' => 'Revisa el importe pagado, las devoluciones y la parte del adelanto ya compensada.',
            ]);
        }

        return $paid - $advanced;
    }

    /**
     * Las claves son los identificadores de los adelantos y las cantidades están en céntimos.
     * El orden de entrada es fecha del pago e identificador. Un reparto manual es explícito.
     *
     * @param  array<int,int>  $available
     * @param  array<int,int>|null  $manual
     * @return array{allocations: array<int,int>, applied: int, difference: int}
     */
    public function distribute(int $amount, array $available, ?array $manual = null): array
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'El importe debe ser positivo.']);
        }

        $remaining = $amount;
        $allocations = [];
        foreach ($manual ?? $available as $id => $requested) {
            if ($manual === null && $remaining === 0) {
                break;
            }
            $part = $manual === null ? min($requested, $remaining) : $requested;
            if (! is_int($part) || $part <= 0 || $part > ($available[$id] ?? 0) || $part > $remaining) {
                throw ValidationException::withMessages(['allocations' => 'El reparto supera el importe o el saldo disponible del adelanto.']);
            }
            $allocations[$id] = $part;
            $remaining -= $part;
        }
        if ($allocations === []) {
            throw ValidationException::withMessages(['allocations' => 'Selecciona al menos un adelanto pendiente.']);
        }

        return ['allocations' => $allocations, 'applied' => $amount - $remaining, 'difference' => $remaining];
    }

    public function difference(int $contribution, int $applied, int $paid): int
    {
        if ($contribution <= 0 || $applied < 0 || $paid < 0 || $applied > $contribution || $paid > $contribution - $applied) {
            throw ValidationException::withMessages(['amount' => 'La compensación y los pagos exceden la aportación.']);
        }

        return $contribution - $applied - $paid;
    }
}
