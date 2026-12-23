<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use Illuminate\Support\Collection;

/** Coordenadas en porcentajes. La escala y las etiquetas se calculan en céntimos. */
final class NetWorthChart
{
    public static function build(Collection $timeline): ?array
    {
        $values = $timeline->pluck('net_cents')->filter(fn ($value) => $value !== null);
        if ($values->isEmpty()) {
            return null;
        }

        $min = $values->min();
        $max = $values->max();
        // Redondear solo las marcas del eje. Los puntos conservan cada céntimo.
        $padding = $max === $min ? max(100, (int) ceil(abs($min) * 0.05)) : 0;
        $target = max(1, ($max - $min + 2 * $padding) / 4);
        $unit = 10 ** (int) floor(log10($target));
        $step = match (true) {
            $target <= $unit => $unit,
            $target <= 2 * $unit => 2 * $unit,
            $target <= 5 * $unit => 5 * $unit,
            default => 10 * $unit,
        };
        $bottom = (int) floor(($min - $padding) / $step) * $step;
        $top = (int) ceil(($max + $padding) / $step) * $step;
        $ticks = [];
        for ($value = $top; $value >= $bottom; $value -= $step) {
            $ticks[] = ['y' => round(100 * ($top - $value) / ($top - $bottom), 4), 'value' => $value];
        }

        $points = $segments = $line = [];
        $last = $timeline->count() - 1;
        foreach ($timeline->values() as $index => $row) {
            $x = $last ? round(100 * $index / $last, 4) : 50;
            $y = $row['net_cents'] === null ? null : round(100 * ($top - $row['net_cents']) / ($top - $bottom), 4);
            $points[$row['date']] = compact('x', 'y');
            if ($y === null && $line) {
                $segments[] = $line;
                $line = [];
            } elseif ($y !== null) {
                $line[$row['date']] = $x.','.$y;
            }
        }
        if ($line) {
            $segments[] = $line;
        }
        $zero = $bottom < 0 && $top > 0 ? round(100 * $top / ($top - $bottom), 4) : null;

        return compact('ticks', 'points', 'segments', 'zero');
    }
}
