<?php

declare(strict_types=1);

namespace App\Services\Recurrences;

use App\Enums\RecurrenceFrequency;
use App\Models\ProjectTransferSeries;
use App\Models\RecurrenceTemplate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

final class RecurrenceSchedule
{
    public function nextDate(RecurrenceTemplate|ProjectTransferSeries $template, CarbonInterface $current): CarbonImmutable
    {
        $current = $this->date($current);

        return match ($template->frequency) {
            RecurrenceFrequency::Daily => $current->addDay(),
            RecurrenceFrequency::Weekly => $current->addWeek(),
            RecurrenceFrequency::Monthly => $this->dateWithAnchor(
                $current->startOfMonth()->addMonth(),
                (int) $template->anchor_day,
            ),
            RecurrenceFrequency::Annual => $this->dateWithAnchor(
                CarbonImmutable::create(
                    $current->year + 1,
                    $template->start_on->month,
                    1,
                    0,
                    0,
                    0,
                    'Europe/Madrid',
                ),
                (int) $template->anchor_day,
            ),
        };
    }

    public function firstOnOrAfter(RecurrenceTemplate|ProjectTransferSeries $template, CarbonInterface $from): ?CarbonImmutable
    {
        if ($template->next_occurrence_on === null) {
            return null;
        }
        $cursor = $this->date($template->next_occurrence_on);
        $from = $this->date($from);
        if ($cursor->lessThan($from)) {
            $cursor = match ($template->frequency) {
                RecurrenceFrequency::Daily => $from,
                RecurrenceFrequency::Weekly => $from->addDays(($cursor->dayOfWeek - $from->dayOfWeek + 7) % 7),
                RecurrenceFrequency::Monthly => $this->dateWithAnchor($from->startOfMonth(), (int) $template->anchor_day),
                RecurrenceFrequency::Annual => $this->dateWithAnchor($from->startOfYear()->month($template->start_on->month), (int) $template->anchor_day),
            };
            if ($cursor->lessThan($from)) {
                $cursor = $this->nextDate($template, $cursor);
            }
        }

        return $template->ends_on && $cursor->toDateString() > $template->ends_on->toDateString() ? null : $cursor;
    }

    /** @return list<CarbonImmutable> */
    public function datesBetween(
        RecurrenceTemplate|ProjectTransferSeries $template,
        CarbonInterface $from,
        CarbonInterface $through,
    ): array {
        $from = $this->date($from);
        $through = $this->date($through);

        if ($through->lessThan($from)) {
            throw new InvalidArgumentException('La fecha final no puede ser anterior a la inicial.');
        }

        $cursor = $this->firstOnOrAfter($template, $from);
        if ($cursor === null) {
            return [];
        }
        $endsOn = $template->ends_on ? $this->date($template->ends_on) : null;
        $dates = [];
        while ($cursor->lessThanOrEqualTo($through) && ($endsOn === null || $cursor->lessThanOrEqualTo($endsOn))) {
            $dates[] = $cursor;
            $cursor = $this->nextDate($template, $cursor);
        }

        return $dates;
    }

    private function date(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->toDateString(), 'Europe/Madrid')->startOfDay();
    }

    private function dateWithAnchor(CarbonImmutable $month, int $anchorDay): CarbonImmutable
    {
        return $month->day(min($anchorDay, $month->daysInMonth));
    }
}
