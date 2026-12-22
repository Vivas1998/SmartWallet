<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Intervalo inclusivo de días naturales. Nunca incluye fechas futuras. */
final readonly class StatisticsMonth
{
    private function __construct(public CarbonImmutable $start, public CarbonImmutable $end) {}

    public static function through(CarbonImmutable $month, int $day = 31): self
    {
        $today = CarbonImmutable::today('Europe/Madrid');
        $start = $month->setTimezone('Europe/Madrid')->startOfMonth();
        if ($day < 1 || $day > 31 || $start->isAfter($today)) {
            throw new InvalidArgumentException('El mes o el día de corte no es válido.');
        }

        $end = $start->day(min($day, $start->daysInMonth))->min($today)->endOfDay();

        return new self($start, $end);
    }

    /** @return list<self> Misma cantidad de días en todos los meses parciales. */
    public static function aligned(int $day, CarbonImmutable $first, CarbonImmutable ...$others): array
    {
        $months = array_map(fn ($month) => self::through($month, $day), [$first, ...$others]);
        $commonDay = min(array_map(fn (self $month) => $month->end->day, $months));

        return array_map(fn (self $month) => new self($month->start, $month->end->day($commonDay)), $months);
    }

    /** @return list<string> Seis meses completos anteriores, del más antiguo al más reciente. */
    public function coverageMonths(): array
    {
        return array_map(fn ($offset) => $this->start->subMonths($offset)->format('Y-m'), range(6, 1));
    }
}
