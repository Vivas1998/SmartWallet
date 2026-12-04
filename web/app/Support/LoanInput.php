<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class LoanInput
{
    public static function cents(array $input, string $key, bool $positive = false): int
    {
        $value = (string) ($input[$key] ?? '0');
        if (! preg_match('/^(?:\d{1,9}(?:[.,]\d{1,2})?|\d{1,3}(?:\.\d{3}){1,2}(?:,\d{1,2})?)$/D', $value)) {
            throw ValidationException::withMessages([$key => 'Introduce un importe válido en euros, con un máximo de dos decimales.']);
        }
        $cents = Money::toCents($value);
        if ($positive && $cents === 0) {
            throw ValidationException::withMessages([$key => 'El importe debe ser mayor que cero.']);
        }

        return $cents;
    }

    public static function rate(string $value): int
    {
        if (! preg_match('/^\d{1,3}([.,]\d{1,3})?$/D', $value) || ($rate = (int) round((float) str_replace(',', '.', $value) * 1000)) > 100000) {
            throw ValidationException::withMessages(['rate' => 'El porcentaje debe estar entre 0 y 100, con hasta tres decimales.']);
        }

        return $rate;
    }
}
