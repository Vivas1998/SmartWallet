<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

/** Solo describe diferencias observadas. No atribuye cambios de precio a productos concretos. */
final class ExplainSpending
{
    public function headline(array $summary): string
    {
        $delta = $summary['change']['difference_cents'];

        return match (true) {
            $delta === null => 'Falta histórico para explicar el cambio.',
            $delta === 0 => 'El gasto neto se mantiene.',
            default => 'El gasto neto '.($delta > 0 ? 'subió ' : 'bajó ').$this->money(abs($delta)).'.',
        };
    }

    public function describe(array $row): string
    {
        $effects = $row['effects'];
        if (! $effects) {
            return '';
        }
        $a = $row['current'];
        $b = $row['baseline'];
        $parts = [];
        if ($effects['frequency'] ?? 0) {
            $parts[] = 'El número de compras pasó de '.$this->number($b['count_hundredths']).' a '.$this->number($a['count_hundredths'])
                .'. Al importe medio anterior, esto '.$this->impact($effects['frequency']);
        }
        if ($effects['ticket'] ?? 0) {
            $parts[] = 'El importe medio pasó de '.$this->money($b['ticket_cents']).' a '.$this->money($a['ticket_cents'])
                .', lo que '.$this->impact($effects['ticket']);
        }
        if ($effects['unpaired'] ?? 0) {
            $parts[] = 'Solo hubo compras en '.($effects['unpaired'] > 0 ? 'el periodo elegido' : 'la referencia')
                .' por '.$this->money(abs($effects['unpaired'])).'.';
        }
        if ($effects['refunds'] ?? 0) {
            $parts[] = $effects['refunds'] < 0
                ? 'Las mayores devoluciones redujeron el gasto en '.$this->money(-$effects['refunds']).'.'
                : 'Se devolvieron '.$this->money($effects['refunds']).' menos, lo que aumenta el gasto neto.';
        }
        if ($effects['other'] ?? 0) {
            $parts[] = 'Los cargos de créditos o adelantos '.($effects['other'] > 0 ? 'subieron ' : 'bajaron ').$this->money(abs($effects['other'])).'.';
        }
        if ($effects['rounding'] ?? 0) {
            $parts[] = 'El redondeo de la media '.$this->impact($effects['rounding']);
        }

        return implode(' ', $parts);
    }

    private function impact(int $value): string
    {
        return ($value > 0 ? 'suma ' : 'resta ').$this->money(abs($value)).'.';
    }

    private function number(int $value): string
    {
        return number_format($value / 100, $value % 100 ? 2 : 0, ',', '.');
    }

    private function money(int $value): string
    {
        return number_format($value / 100, 2, ',', '.').' €';
    }
}
