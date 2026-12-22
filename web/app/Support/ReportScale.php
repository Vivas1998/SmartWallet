<?php

declare(strict_types=1);

namespace App\Support;

/** Escala lineal que incluye el cero y conserva las unidades enteras del informe. */
final readonly class ReportScale
{
    public int $minimum;

    public int $maximum;

    public function __construct(iterable $values)
    {
        $low = $high = 0;
        foreach ($values as $amount) {
            if ($amount !== null) {
                $low = min($low, $amount);
                $high = max($high, $amount);
            }
        }
        $this->minimum = $low;
        $this->maximum = $high;
    }

    /** Porcentaje desde la izquierda o desde la base de la gráfica. */
    public function position(int $value): float
    {
        $range = $this->maximum - $this->minimum;

        return $range ? round(100 * ($value - $this->minimum) / $range, 5) : 0;
    }

    /** No superponer la etiqueta del cero a otro extremo cuando está muy cerca. */
    public function ticks(): array
    {
        $labels = [$this->minimum, $this->maximum];
        if ($this->position(0) >= 15 && $this->position(0) <= 85) {
            $labels[] = 0;
        } elseif ($this->minimum === 0 || $this->maximum === 0) {
            $labels[] = intdiv($this->minimum + $this->maximum, 2);
        }

        return array_unique($labels);
    }
}
