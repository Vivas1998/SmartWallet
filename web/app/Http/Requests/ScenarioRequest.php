<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\LoanInput;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ScenarioRequest extends FormRequest
{
    public const KINDS = [
        'income' => 'Ingresos', 'expense' => 'Gastos', 'investment' => 'Inversión',
        'savings' => 'Aportación a ahorro', 'loan' => 'Nueva financiación', 'repayment' => 'Amortización',
    ];

    public function authorize(): bool
    {
        return $this->user()->can('managePersonalPlanning', $this->route('project'));
    }

    public function rules(): array
    {
        $manual = ['exclude_unless:source,manual', 'required', 'string', Money::POSITIVE_AMOUNT_RULE];
        $history = 'exclude_unless:source,history|required|date_format:Y-m|after_or_equal:1900-01-01';

        return [
            'intent' => 'required|in:preview,save',
            'name' => 'required|string|max:100',
            'start_month' => 'bail|required|date_format:Y-m|after_or_equal:1900-01-01',
            'duration_months' => 'required|integer|between:1,120',
            'source' => 'required|in:recent,history,manual',
            'from_month' => $history,
            'to_month' => $history,
            'income' => $manual,
            'expense' => $manual,
            'investment' => $manual,
            'other_cash_flow' => ['exclude_unless:source,manual', 'nullable', 'string',
                'regex:/^-?(?:\d{1,3}(?:\.\d{3}){1,4}(?:,\d{1,2})?|\d{1,15}(?:[,.]\d{1,2})?)$/D'],
            'changes' => 'sometimes|array|list',
            'changes.*' => 'array:name,kind,start_on,amount,direction,frequency,end_on,rate,term_months,loan_id',
            'changes.*.name' => 'required|string|max:100',
            'changes.*.kind' => ['required', 'string', Rule::in(array_keys(self::KINDS))],
            'changes.*.start_on' => 'required|date_format:Y-m-d',
            'changes.*.amount' => ['bail', 'required', 'string', Money::POSITIVE_AMOUNT_RULE, 'regex:/[1-9]/'],
            'changes.*.direction' => 'required_unless:changes.*.kind,loan,repayment|nullable|in:increase,decrease',
            'changes.*.frequency' => 'required_unless:changes.*.kind,loan,repayment|nullable|in:once,monthly',
            'changes.*.end_on' => 'nullable|date_format:Y-m-d|after_or_equal:changes.*.start_on',
            'changes.*.term_months' => 'required_if:changes.*.kind,loan|nullable|integer|between:1,600',
            'changes.*.rate' => 'required_if:changes.*.kind,loan|nullable|string|max:7',
            'changes.*.loan_id' => 'required_if:changes.*.kind,repayment|nullable|integer|min:1',
        ];
    }

    public function messages(): array
    {
        return [
            'intent.*' => 'Elige si quieres calcular o guardar el escenario.',
            'name.*' => 'Indica un nombre de hasta 100 caracteres.',
            'start_month.*' => 'Elige un mes de inicio válido a partir de 1900.',
            'duration_months.*' => 'Elige una duración de 1 a 120 meses.',
            'source.*' => 'Selecciona la referencia de la simulación.',
            'from_month.*' => 'Revisa el primer mes de la referencia.',
            'to_month.*' => 'Revisa el último mes de la referencia.',
            'income.*' => 'Indica los ingresos mensuales en euros.',
            'expense.*' => 'Indica los gastos mensuales en euros.',
            'investment.*' => 'Indica la inversión mensual en euros.',
            'other_cash_flow.*' => 'Revisa el importe de los otros flujos.',
            'changes.*.name.*' => 'Cambio :position. Indica un nombre de hasta 100 caracteres.',
            'changes.*.amount.*' => 'Cambio :position. Indica un importe positivo con hasta dos decimales.',
            'changes.*.start_on.*' => 'Cambio :position. Indica una fecha válida.',
            'changes.*.end_on.*' => 'Cambio :position. El fin debe coincidir con el inicio o ser posterior.',
            'changes.*.term_months.*' => 'Cambio :position. El plazo debe estar entre 1 y 600 meses.',
            'changes.*.loan_id.*' => 'Cambio :position. Elige un crédito en curso del proyecto.',
            'changes.*.rate.*' => 'Cambio :position. Indica el tipo de interés anual.',
            'changes.*.*' => 'Revisa el tipo y la frecuencia de los cambios.',
            'changes.*' => 'Revisa los cambios del escenario.',
        ];
    }

    public function definition(): array
    {
        $data = $this->validated();
        $input = [
            'name' => $data['name'], 'start_month' => $data['start_month'],
            'duration_months' => (int) $data['duration_months'], 'changes' => [],
        ];
        if ($data['source'] === 'manual') {
            $input['reference'] = [
                'mode' => 'manual', 'income_cents' => Money::toCents($data['income']),
                'expense_cents' => Money::toCents($data['expense']), 'investment_cents' => Money::toCents($data['investment']),
                'other_cash_flow_cents' => Money::toCents($data['other_cash_flow'] ?? '0'),
            ];
        } elseif ($data['source'] === 'history') {
            $input['reference'] = ['mode' => 'history', 'from_month' => $data['from_month'], 'to_month' => $data['to_month']];
        }

        $start = CarbonImmutable::parse($data['start_month'].'-01', $this->route('project')->timezone);
        $end = $start->addMonths($input['duration_months'])->subDay();
        if ($end->year > 9999) {
            throw ValidationException::withMessages(['start_month' => 'Revisa el año de inicio y la duración del escenario.']);
        }

        foreach ($data['changes'] ?? [] as $index => $row) {
            $position = $index + 1;
            $until = $row['end_on'] ?? $row['start_on'];
            if ($row['start_on'] < $start->toDateString() || $until > $end->toDateString()) {
                throw ValidationException::withMessages(["changes.$index.start_on" => "Cambio $position. Elige fechas dentro del escenario."]);
            }

            $change = [
                'name' => $row['name'], 'kind' => $row['kind'], 'start_on' => $row['start_on'],
                'amount_cents' => in_array($row['kind'], ['loan', 'repayment'], true)
                    ? LoanInput::cents($row, 'amount', true) : Money::toCents($row['amount']),
            ];
            $change += match ($row['kind']) {
                'loan' => ['rate_milli' => LoanInput::rate($row['rate']), 'term_months' => (int) $row['term_months']],
                'repayment' => ['loan_id' => (int) $row['loan_id']],
                default => ['direction' => $row['direction'], 'frequency' => $row['frequency']]
                    + ($row['frequency'] === 'monthly' ? ['end_on' => $row['end_on'] ?? null] : []),
            };
            $input['changes'][] = $change;
        }

        return $input;
    }
}
