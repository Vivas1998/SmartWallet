<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use App\Enums\FinancialIndicator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class IndicatorPeriod
{
    public const RANGES = ['3' => '3 meses', '6' => '6 meses', '12' => '12 meses', 'year' => 'Año natural', 'custom' => 'Intervalo personalizado'];

    public function resolve(array $params): array
    {
        $today = CarbonImmutable::today('Europe/Madrid')->startOfMonth();
        $month = ['bail', 'date_format:Y-m', 'after_or_equal:1900-01', 'before_or_equal:'.$today->format('Y-m')];
        $input = Validator::make($params, [
            'range' => ['string', Rule::in(array_keys(self::RANGES))],
            'month' => $month, 'at' => $month,
            'year' => ['required_if:range,year', 'integer', 'between:1900,'.$today->year],
            'from_month' => ['required_if:range,custom', ...$month],
            'to_month' => ['required_if:range,custom', ...$month, 'after_or_equal:from_month'],
            'indicator' => ['string', Rule::enum(FinancialIndicator::class)],
        ], [
            'range.*' => 'Selecciona un intervalo de evolución válido.',
            'indicator.*' => 'Selecciona uno de los diez indicadores.',
            'required_if' => 'Completa el periodo elegido.',
            'date_format' => 'Introduce un mes válido.',
            'before_or_equal' => 'El periodo no puede incluir meses futuros.',
            'after_or_equal' => 'Revisa el orden y las fechas del intervalo.',
            'year.*' => 'Elige un año entre 1900 y el actual.',
        ])->validate();

        $date = fn (string $month) => CarbonImmutable::createFromFormat('!Y-m-d', $month.'-01', 'Europe/Madrid');
        $range = $input['range'] ?? '6';
        $indicator = FinancialIndicator::from($input['indicator'] ?? FinancialIndicator::SavingsRate->value);
        $until = isset($input['month']) ? $date($input['month']) : $today;
        if ($range === 'year') {
            $from = $date($input['year'].'-01');
            $until = $from->addMonths(11)->min($today);
            $query = ['year' => $from->year];
        } elseif ($range === 'custom') {
            $from = $date($input['from_month']);
            $until = $date($input['to_month']);
            $query = ['from_month' => $input['from_month'], 'to_month' => $input['to_month']];
        } else {
            $from = $until->subMonths((int) $range - 1)->max($date('1900-01'));
            $query = ['month' => $until->format('Y-m')];
        }

        $active = isset($input['at']) ? $date($input['at']) : $until;
        if (! $active->betweenIncluded($from, $until)) {
            throw ValidationException::withMessages(['at' => 'El mes elegido está fuera del intervalo.']);
        }

        // Los intervalos largos se recorren en tramos de doce meses desde el final.
        $offset = intdiv((int) $active->diffInMonths($until), 12) * 12;
        $last = $until->subMonths($offset);
        $first = $last->subMonths(11)->max($from);

        return [
            'range' => $range, 'indicator' => $indicator, 'from' => $from, 'until' => $until, 'today' => $today,
            'first' => $first, 'last' => $last, 'active' => $active->format('Y-m'),
            'earlier' => $first->gt($from) ? $first->subMonth()->format('Y-m') : null,
            'later' => $last->lt($until) ? $last->addMonths(12)->format('Y-m') : null,
            'query' => ['range' => $range, ...$query, 'at' => $active->format('Y-m'), 'indicator' => $indicator->value],
        ];
    }
}
