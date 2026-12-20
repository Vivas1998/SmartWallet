<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\BudgetEvent;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BudgetEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageBudgetEvents', $this->route('project'));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'icon' => ['required', 'string', Rule::in(array_keys(BudgetEvent::ICONS))],
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'total_limit' => ['bail', 'required', 'string', Money::POSITIVE_AMOUNT_RULE, 'regex:/[1-9]/'],
            'fund_id' => ['nullable', 'integer', 'min:1'],
            'limits' => ['sometimes', 'array'],
            'limits.*' => ['bail', 'nullable', 'string', Money::POSITIVE_AMOUNT_RULE],
        ];
    }

    public function messages(): array
    {
        return [
            'name.*' => 'Indica un nombre de hasta 120 caracteres.',
            'icon.*' => 'Selecciona un icono de la lista.',
            'color.*' => 'Selecciona un color válido.',
            'starts_on.*' => 'Indica una fecha de inicio válida.',
            'ends_on.*' => 'La fecha de fin debe coincidir con el inicio o ser posterior.',
            'total_limit.*' => 'Indica un presupuesto positivo con hasta dos decimales.',
            'limits.*.*' => 'Revisa los importes por categoría. Admite hasta dos decimales.',
        ];
    }

    public function definition(): array
    {
        $data = $this->validated();
        $name = Str::squish($data['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Indica el nombre del evento.']);
        }
        $limits = [];
        foreach ($data['limits'] ?? [] as $id => $value) {
            if (! is_int($id) || $id < 1) {
                throw ValidationException::withMessages(['limits' => 'Revisa las categorías del evento.']);
            }
            $limits[$id] = Money::toCents($value ?? '0');
        }

        return [
            'event' => [
                'name' => $name, 'icon' => $data['icon'], 'color' => $data['color'],
                'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'limit_cents' => Money::toCents($data['total_limit']),
            ],
            'limits' => $limits,
            ...($this->has('fund_id') ? ['fund_id' => $this->integer('fund_id') ?: null] : []),
        ];
    }
}
