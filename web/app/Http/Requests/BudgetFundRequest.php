<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\BudgetFund;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BudgetFundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageBudgetFunds', $this->route('project'));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'icon' => ['required', 'string', Rule::in(array_keys(BudgetFund::ICONS))],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'subcategory_id' => ['nullable', 'integer', 'min:1'],
            'frequency' => ['required', Rule::in(['once', ...array_keys(BudgetFund::INTERVALS), 'custom'])],
            'interval_months' => ['exclude_unless:frequency,custom', 'required', 'integer', 'between:1,65535'],
            'auto_renew' => ['sometimes', 'boolean'],
            'start_month' => ['required', 'date_format:Y-m', 'regex:/^[1-9]\d{3}-\d{2}$/D'],
            'due_on' => ['required', 'date_format:Y-m-d'],
            'target' => ['required', Money::POSITIVE_AMOUNT_RULE],
            'opening' => ['nullable', Money::POSITIVE_AMOUNT_RULE],
            'monthly' => ['nullable', Money::POSITIVE_AMOUNT_RULE],
            'cycle_id' => [Rule::requiredIf($this->isMethod('patch')), 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.*' => 'Indica un nombre de hasta 120 caracteres.',
            'color.*' => 'Selecciona un color válido.',
            'icon.*' => 'Selecciona un icono de la lista.',
            'frequency.*' => 'Selecciona una periodicidad válida.',
            'interval_months.*' => 'Indica los meses entre vencimientos, de 1 a 65.535.',
            'start_month.*' => 'Indica un mes de inicio válido.',
            'due_on.*' => 'Indica una fecha de vencimiento válida.',
            'target.*' => 'Indica un objetivo positivo con hasta dos decimales.',
            'opening.*' => 'Indica un saldo inicial válido, sin signo negativo.',
            'monthly.*' => 'Indica una cuota positiva o deja el campo vacío para calcularla.',
        ];
    }

    public function definition(): array
    {
        $data = $this->validated();
        $target = Money::toCents((string) $data['target']);
        $opening = Money::toCents((string) ($data['opening'] ?? '0'));
        $monthly = isset($data['monthly']) ? Money::toCents((string) $data['monthly']) : null;
        $interval = match ((string) $data['frequency']) {
            'once' => null,
            'custom' => (int) $data['interval_months'],
            default => (int) $data['frequency'],
        };

        $errors = [];
        if ($target < 1) {
            $errors['target'] = 'El objetivo debe ser mayor que cero.';
        }
        if ($opening > $target) {
            $errors['opening'] = 'El saldo inicial no puede superar el objetivo.';
        }
        if ($monthly === 0) {
            $errors['monthly'] = 'La cuota debe ser positiva. Déjala vacía para calcularla.';
        }
        if ($data['due_on'] < $data['start_month'].'-01') {
            $errors['due_on'] = 'El vencimiento debe estar en el mes de inicio o en uno posterior.';
        }
        if ($interval === null && $this->boolean('auto_renew')) {
            $errors['auto_renew'] = 'Solo se pueden renovar los fondos periódicos.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'fund' => [
                'name' => $data['name'], 'color' => $data['color'], 'icon' => $data['icon'],
                'category_id' => $this->integer('category_id') ?: null,
                'subcategory_id' => $this->integer('subcategory_id') ?: null,
                'interval_months' => $interval, 'auto_renew' => $this->boolean('auto_renew'),
            ],
            'cycle' => [
                'start_month' => $data['start_month'].'-01', 'due_on' => $data['due_on'],
                'target_cents' => $target, 'opening_cents' => $opening, 'monthly_cents' => $monthly,
            ],
        ];
    }
}
