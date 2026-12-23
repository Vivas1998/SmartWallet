<?php

declare(strict_types=1);

namespace App\Actions\Planning;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ScenarioDefinition
{
    private const MONTH = 'required|string|date_format:Y-m|after_or_equal:1900-01-01';

    // Los mismos límites de entrada que Money y LoanInput, expresados en céntimos.
    private const MAX_CENTS = 99_999_999_999_999_999;

    private const MAX_LOAN_CENTS = 99_999_999_999;

    public static function validated(Project $project, array $input): array
    {
        Validator::make(['scenario' => $input], [
            'scenario' => 'array:name,start_month,duration_months,reference,changes',
            'scenario.name' => 'required|string|max:100',
            'scenario.start_month' => self::MONTH,
            'scenario.duration_months' => 'required|integer:strict|between:1,120',
            'scenario.reference' => 'sometimes|required|array',
            'scenario.changes' => 'present|array|list',
            'scenario.changes.*' => 'required|array',
        ])->validate();

        $start = CarbonImmutable::parse($input['start_month'].'-01', $project->timezone);
        $end = $start->addMonths($input['duration_months'])->subDay();
        if ($end->year > 9999) {
            throw ValidationException::withMessages(['start_month' => 'El escenario supera la última fecha admitida.']);
        }

        $reference = self::reference($start, $input['reference'] ?? null);
        $loans = [];
        foreach ($input['changes'] as $index => $change) {
            self::validateChange($change, $index, $start, $end);
            if ($change['kind'] === 'repayment') {
                $loans[] = $change['loan_id'];
            }
        }
        if ($loans && $project->loans()->whereKey($loans)->count() !== count(array_unique($loans))) {
            throw ValidationException::withMessages(['changes' => 'El crédito no pertenece al proyecto.']);
        }

        return [
            'name' => trim($input['name']),
            'start_month' => $start->toDateString(),
            'duration_months' => $input['duration_months'],
            'reference' => $reference,
            'changes' => $input['changes'],
        ];
    }

    /** Al guardar se fijan las fechas de referencia. Los importes se vuelven a leer al calcular. */
    public static function reference(CarbonImmutable $start, ?array $reference): array
    {
        $limit = $start->min(CarbonImmutable::today($start->timezone))->startOfMonth();
        $reference ??= [
            'mode' => 'history',
            'from_month' => $limit->subMonths(6)->format('Y-m'),
            'to_month' => $limit->subMonth()->format('Y-m'),
        ];

        if (($reference['mode'] ?? null) === 'manual') {
            $amount = 'required|integer:strict|between:0,'.self::MAX_CENTS;
            Validator::make(['base' => $reference], [
                'base' => 'array:mode,income_cents,expense_cents,investment_cents,other_cash_flow_cents',
                'base.income_cents' => $amount,
                'base.expense_cents' => $amount,
                'base.investment_cents' => $amount,
                'base.other_cash_flow_cents' => 'sometimes|integer:strict|between:-'.self::MAX_CENTS.','.self::MAX_CENTS,
            ])->validate();

            return $reference + ['other_cash_flow_cents' => 0];
        }

        Validator::make(['base' => $reference], [
            'base' => 'array:mode,from_month,to_month',
            'base.mode' => 'required|string|in:history',
            'base.from_month' => self::MONTH,
            'base.to_month' => self::MONTH,
        ])->validate();
        if ($reference['from_month'] > $reference['to_month'] || $reference['to_month'] >= $limit->format('Y-m')) {
            throw ValidationException::withMessages(['reference' => 'Elige meses completos anteriores al escenario y al mes actual.']);
        }

        return $reference;
    }

    private static function validateChange(array $change, int $index, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $key = 'changes.'.$index;
        $loan = in_array($change['kind'] ?? null, ['loan', 'repayment'], true);
        $rules = [
            'kind' => 'required|string|in:income,expense,investment,savings,loan,repayment',
            'name' => 'required|string|max:100',
            'amount_cents' => 'required|integer:strict|between:1,'.($loan ? self::MAX_LOAN_CENTS : self::MAX_CENTS),
            'start_on' => 'required|date_format:Y-m-d|after_or_equal:'.$start->toDateString().'|before_or_equal:'.$end->toDateString(),
        ];
        $rules += match ($change['kind'] ?? null) {
            'loan' => [
                'term_months' => 'required|integer:strict|between:1,600',
                'rate_milli' => 'required|integer:strict|between:0,100000',
            ],
            'repayment' => ['loan_id' => 'required|integer:strict|min:1'],
            default => [
                'direction' => 'required|string|in:increase,decrease',
                'frequency' => 'required|string|in:once,monthly',
            ],
        };
        if (! $loan && ($change['frequency'] ?? null) === 'monthly') {
            $rules['end_on'] = 'sometimes|nullable|date_format:Y-m-d|after_or_equal:'.$key.'.start_on|before_or_equal:'.$end->toDateString();
        }

        $validation = [$key => 'array:'.implode(',', array_keys($rules))];
        foreach ($rules as $field => $rule) {
            $validation[$key.'.'.$field] = $rule;
        }
        Validator::make(['changes' => [$index => $change]], $validation)->validate();
    }
}
