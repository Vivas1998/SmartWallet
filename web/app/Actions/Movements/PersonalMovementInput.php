<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Enums\FinancialAccountType;
use App\Enums\MovementType;
use App\Enums\PersonalMovementKind as Kind;
use App\Models\Project;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Valida datos provisionales. Al utilizarlos se vuelven a validar las referencias y la operación completa. */
final class PersonalMovementInput
{
    public function __construct(private readonly MovementFilters $filters) {}

    public function attributes(Project $project, Kind $kind, array $payload, ?string $name): array
    {
        $named = $kind !== Kind::Draft;
        $name = trim($name ?? '');
        Validator::make(['name' => $name], ['name' => [$named ? 'required' : 'prohibited', 'max:120']])->validate();

        $data = $kind === Kind::Filter
            ? $this->filters->validate($project, $payload)
            : $this->validateForm($project, $kind, $payload);

        return [
            ...($named ? ['name' => $name] : []),
            'payload' => json_encode($data, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ];
    }

    private function validateForm(Project $project, Kind $kind, array $payload): array
    {
        $rules = $this->formRules($project, $kind, $payload);
        // Los borradores pueden recordar el ciclo elegido, sin guardar importes de cobertura ni autorizaciones.
        $allowed = array_filter(array_keys($rules), fn ($key) => ! str_contains($key, '.'));
        if (array_diff(array_keys($payload), $allowed)) {
            throw ValidationException::withMessages(['payload' => 'Hay campos que no se pueden guardar.']);
        }

        return Validator::make($payload, $rules)->validate();
    }

    private function formRules(Project $project, Kind $kind, array $payload): array
    {
        $active = fn (string $table) => Rule::exists($table, 'id')->where('project_id', $project->id)->whereNull('archived_at');
        $type = is_string($payload['type'] ?? null) ? $payload['type'] : '';
        $allowedAccounts = FinancialAccountType::forManualMovement(MovementType::tryFrom($type) ?? MovementType::Expense);
        $category = is_scalar($payload['category_id'] ?? null) ? (int) $payload['category_id'] : 0;
        $rules = [
            'type' => ['required', Rule::in(['expense', 'income'])],
            'concept' => [$kind === Kind::Favorite ? 'required' : 'nullable', 'string', 'max:180'],
            'amount' => ['nullable', 'string', Money::POSITIVE_AMOUNT_RULE],
            'financial_account_id' => ['bail', 'nullable', 'integer', $active('financial_accounts')
                ->whereIn('type', array_column($allowedAccounts, 'value'))],
            'category_id' => ['bail', 'nullable', 'integer', $active('categories')->whereNull('parent_id')->where('type', $type)],
            'subcategory_id' => ['bail', 'nullable', 'integer', $active('categories')->where('parent_id', $category)],
            'paid_by_user_id' => $this->memberRules($project),
            'tag_ids' => ['bail', 'nullable', 'array', 'list', 'max:20'],
            'tag_ids.*' => ['bail', 'integer', 'distinct', $active('tags')],
            'notes' => ['nullable', 'string', 'max:5000'],
            'custom_fields' => $this->customKeys($project, $type),
            'custom_fields.*' => ['nullable', 'string', 'max:255'],
        ];
        if ($type === 'expense') {
            $rules['event_id'] = ['bail', 'nullable', 'integer', $active('budget_events')->whereNull('finished_at')];
            if ($kind === Kind::Favorite) {
                $rules['fund_id'] = ['bail', 'nullable', 'integer', $active('budget_funds')];
            }
        }
        if ($kind === Kind::Draft) {
            $rules['occurred_on'] = ['nullable', 'date_format:Y-m-d'];
            $rules['show_in_calendar'] = ['nullable', 'boolean'];
            if ($type === 'expense') {
                $rules['fund_cycle_id'] = ['bail', 'nullable', 'integer',
                    Rule::exists('budget_fund_cycles', 'id')->where('project_id', $project->id)];
                $rules['has_advance'] = ['nullable', 'boolean'];
                $rules['advance_amount'] = ['nullable', 'string', Money::POSITIVE_AMOUNT_RULE];
                $rules['advance_party_id'] = ($payload['advance_party_id'] ?? null) === 'new'
                    ? ['string'] : ['bail', 'nullable', 'integer', $active('advance_parties')];
                $rules['advance_party_name'] = ['nullable', 'string', 'max:120'];
            }
        }

        return $rules;
    }

    private function memberRules(Project $project): array
    {
        return ['bail', 'nullable', 'integer', Rule::exists('project_members', 'user_id')
            ->where('project_id', $project->id)->whereNull('removed_at')];
    }

    private function customKeys(Project $project, string $formType): array
    {
        return ['bail', 'nullable', 'array', function ($attribute, $values, $fail) use ($project, $formType) {
            $ids = array_keys($values);
            if ($ids === []) {
                return;
            }
            $allowed = $project->customFieldDefinitions()
                ->whereNull('archived_at')->whereJsonContains('applicable_movement_types', $formType)
                ->pluck('id')->all();
            if (array_diff($ids, $allowed)) {
                $fail('Revisa los campos personalizados de este proyecto.');
            }
        }];
    }
}
