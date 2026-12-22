<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class ComparisonPeriods
{
    public const MODES = [
        'partial' => 'Hasta el mismo día',
        'last_year' => 'Mismo mes del año anterior',
        'average_3' => 'Media de 3 meses anteriores',
        'average_6' => 'Media de 6 meses anteriores',
        'custom' => 'Intervalos personalizados',
        'months' => 'Meses completos',
        'years' => 'Años completos',
    ];

    /** Conserva los enlaces anteriores que enviaban periods[] sin mode. */
    public function resolve(array $input): array
    {
        $today = CarbonImmutable::today('Europe/Madrid');
        $mode = $input['mode'] ?? (isset($input['periods']) ? 'months' : 'partial');
        $month = isset($input['month']) ? $this->date($input['month'].'-01') : $today->startOfMonth();
        $previous = $month->subMonth();
        $day = (int) ($input['day'] ?? ($month->isSameMonth($today) ? $today->day : 31));
        $reference = isset($input['reference_month']) ? $this->date($input['reference_month'].'-01') : $previous;
        $months = collect([$month, $previous, $month->subYear()])->map(fn ($date) => $date->format('Y-m'));
        $years = collect([$today->year, $today->year - 1, $today->year - 2])->map(fn ($year) => (string) $year);
        $periods = collect($input['periods'] ?? [])->filter(fn ($period) => $period !== null)->values();
        if ($mode === 'months' && $periods->isNotEmpty()) {
            $months = $this->checkPeriods($periods, false);
        }
        if ($mode === 'years' && $periods->isNotEmpty()) {
            $years = $this->checkPeriods($periods, true);
        }

        $count = match ($mode) {
            'average_3' => 3,
            'average_6' => 6,
            default => 0,
        };
        $complete = in_array($mode, ['months', 'years'], true);
        $intervals = [];
        if ($mode === 'custom') {
            $intervals = [
                [$this->date($input['from']), $this->date($input['to'])],
                [$this->date($input['reference_from']), $this->date($input['reference_to'])],
            ];
        } elseif (! $complete) {
            if ($mode === 'partial' && $month->equalTo($reference)) {
                throw ValidationException::withMessages(['reference_month' => 'Elige dos meses diferentes.']);
            }
            $references = match ($mode) {
                'partial' => [$reference],
                'last_year' => [$month->subYear()],
                default => array_map(fn ($offset) => $month->subMonths($offset), range(1, $count)),
            };
            $intervals = StatisticsMonth::aligned($day, $month, ...$references);
        }

        // Al abrir el modo personalizado, partir de los cortes efectivos que se ven en pantalla.
        $custom = match (true) {
            $mode === 'custom' => $intervals,
            $complete => [[$month, $month->endOfMonth()->min($today)], [$previous, $previous->day(min($day, $previous->daysInMonth))]],
            default => [[$intervals[0]->start, $intervals[0]->end], [$intervals[1]->start, $intervals[1]->end]],
        };

        return [
            'mode' => $mode,
            'today' => $today,
            'month' => $month,
            'referenceMonth' => $reference,
            'day' => $day,
            'months' => $months,
            'years' => $years,
            'periods' => $mode === 'years' ? $years : $months,
            'intervals' => $intervals,
            'averageCount' => $count,
            'referenceIndex' => $complete ? 0 : 1,
            'customDates' => [
                'from' => $custom[0][0]->toDateString(),
                'to' => $custom[0][1]->toDateString(),
                'reference_from' => $custom[1][0]->toDateString(),
                'reference_to' => $custom[1][1]->toDateString(),
            ],
        ];
    }

    private function checkPeriods(Collection $periods, bool $years): Collection
    {
        $pattern = $years ? '/^(19|20|21)\d{2}$/' : '/^(19|20|21)\d{2}-(0[1-9]|1[0-2])$/';
        if ($periods->contains(fn ($period) => preg_match($pattern, $period) !== 1)) {
            throw ValidationException::withMessages(['periods' => $years ? 'Usa años entre 1900 y 2199.' : 'Usa meses válidos con formato AAAA-MM.']);
        }
        if ($periods->unique()->count() < 2) {
            throw ValidationException::withMessages(['periods' => 'Elige al menos dos periodos diferentes.']);
        }

        return $periods->unique()->values();
    }

    private function date(string $value): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Europe/Madrid');
    }
}
