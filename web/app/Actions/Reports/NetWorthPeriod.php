<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use Carbon\CarbonImmutable;
use Generator;
use InvalidArgumentException;

/** Fechas de cierre inclusivas. Un periodo en curso termina en la fecha consultada. */
final readonly class NetWorthPeriod
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $through,
        public string $frequency,
    ) {
        if (! in_array($frequency, ['daily', 'monthly', 'yearly'], true)
            || $from->timezoneName !== $through->timezoneName
            || $from->startOfDay()->gt($through->startOfDay())
            || $through->startOfDay()->isAfter(CarbonImmutable::today($through->timezone))) {
            throw new InvalidArgumentException('El intervalo de patrimonio o su frecuencia no es válido.');
        }
    }

    /** Largo del prefijo de una fecha ISO que identifica a un cierre en PHP y MySQL. */
    public function keyLength(): int
    {
        return match ($this->frequency) {
            'daily' => 10,
            'monthly' => 7,
            'yearly' => 4,
        };
    }

    /** Los apuntes anteriores al intervalo forman parte del saldo del primer cierre. */
    public function key(string $date): string
    {
        return substr(max($this->from->toDateString(), $date), 0, $this->keyLength());
    }

    /** @return Generator<int, CarbonImmutable> */
    public function cutoffs(): Generator
    {
        $last = $this->through->startOfDay();
        for ($date = $this->from->startOfDay(); $date <= $last; $date = $cutoff->addDay()) {
            $cutoff = match ($this->frequency) {
                'daily' => $date,
                'monthly' => $date->endOfMonth()->startOfDay(),
                'yearly' => $date->endOfYear()->startOfDay(),
            };
            yield $cutoff->min($last);
        }
    }
}
