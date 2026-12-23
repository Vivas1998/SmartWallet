<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\FinancialScenario;
use App\Models\Project;
use Carbon\CarbonImmutable;

final class ScenarioForm
{
    public static function values(Project $project, ?FinancialScenario $saved, array $submitted): array
    {
        $current = CarbonImmutable::today($project->timezone)->startOfMonth();
        $start = $saved?->start_month ?? $current;
        $limit = $start->min($current);
        $base = $saved?->reference;
        $values = [
            'name' => $saved?->name ?? '',
            'start_month' => $start->format('Y-m'),
            'duration_months' => $saved?->duration_months ?? 12,
            'source' => $base['mode'] ?? 'recent',
            'from_month' => $base['from_month'] ?? $limit->subMonths(6)->format('Y-m'),
            'to_month' => $base['to_month'] ?? $limit->subMonth()->format('Y-m'),
        ];
        foreach (['income', 'expense', 'investment', 'other_cash_flow'] as $key) {
            $values[$key] = self::decimal($base[$key.'_cents'] ?? 0);
        }

        if (isset($submitted['intent'])) {
            // Una lista vacía al volver de la validación también puede ser una edición intencionada.
            $values = array_replace($values, array_intersect_key(array_filter($submitted, 'is_scalar'), $values));
            $values['changes'] = [];
            foreach ((array) ($submitted['changes'] ?? []) as $row) {
                if (is_array($row)) {
                    $values['changes'][] = array_filter($row, 'is_scalar');
                }
            }

            return $values;
        }

        $values['changes'] = [];
        foreach ($saved?->changes ?? [] as $change) {
            $row = $change + ['amount' => self::decimal($change['amount_cents'])];
            if (isset($change['rate_milli'])) {
                $row['rate'] = number_format($change['rate_milli'] / 1000, 3, ',', '');
            }
            $values['changes'][] = $row;
        }

        return $values;
    }

    // Conservar los céntimos también en importes que superan la precisión de un float.
    public static function decimal(int $cents): string
    {
        return ($cents < 0 ? '-' : '').abs(intdiv($cents, 100)).','.sprintf('%02d', abs($cents % 100));
    }
}
