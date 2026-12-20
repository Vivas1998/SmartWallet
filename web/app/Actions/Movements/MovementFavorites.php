<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Enums\MovementType;
use App\Models\Project;
use App\Support\CustomFieldValues;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class MovementFavorites
{
    public function __construct(private CustomFieldValues $customFields) {}

    public function fromMovement(Project $project, int $id): array
    {
        $movement = $project->movements()->ordinaryManual(true)->with(['budgetLink.event', 'budgetLink.cycle', 'tags', 'customFieldValues.definition'])->findOrFail($id);

        return [
            ...$movement->only(['concept', 'financial_account_id', 'category_id', 'subcategory_id', 'paid_by_user_id', 'notes']),
            'type' => $movement->type->value,
            'amount' => number_format($movement->amount_cents / 100, 2, ',', ''),
            'tag_ids' => $movement->tags->where('id', '!=', $movement->budgetLink?->event?->tag_id)->modelKeys(),
            'event_id' => $movement->budgetLink?->event_id,
            'fund_id' => $movement->budgetLink?->cycle?->fund_id,
            'custom_fields' => $movement->customFieldValues->mapWithKeys(function ($value) {
                $raw = $value->rawValue();

                return [$value->custom_field_definition_id => is_bool($raw) ? (string) (int) $raw : $raw];
            })->all(),
        ];
    }

    /** También se puede abrir el editor desde un alta todavía incompleta. */
    public function fromForm(Request $request, bool $saving = false): array
    {
        $presence = $saving ? 'required' : 'nullable';

        return $request->validate([
            'type' => ['required', 'in:expense,income'],
            'concept' => [$presence, 'string', 'max:180'],
            'financial_account_id' => [$presence, 'integer'],
            'category_id' => [$presence, 'integer'],
            'subcategory_id' => ['nullable', 'integer'],
            'paid_by_user_id' => [$presence, 'integer'],
            'event_id' => ['nullable', 'integer', 'min:1'],
            'fund_id' => ['nullable', 'integer', 'min:1'],
            'fund_cycle_id' => ['nullable', 'integer', 'min:1'],
            'tag_ids' => ['array', 'list', 'max:20'],
            'tag_ids.*' => ['integer', 'distinct'],
            'amount' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'custom_fields' => ['array'],
            'custom_fields.*' => ['nullable', 'string', 'max:255'],
        ], [
            'concept.required' => 'Indica el concepto habitual.',
            'financial_account_id.required' => 'Selecciona la cuenta del favorito.',
            'category_id.required' => 'Selecciona una categoría.',
            'paid_by_user_id.required' => 'Selecciona quién paga o recibe el dinero.',
        ]);
    }

    public function payload(Request $request, Project $project): array
    {
        $data = $this->fromForm($request, saving: true);
        unset($data['fund_cycle_id']);
        if ($data['type'] !== 'expense') {
            unset($data['event_id'], $data['fund_id']);
        }
        $request->validate([
            'remember_amount' => ['sometimes', 'boolean'],
            'remember_notes' => ['sometimes', 'boolean'],
            'remember_fields' => ['array', 'list'],
            'remember_fields.*' => ['integer', 'distinct'],
        ]);
        if (! $request->boolean('remember_amount')) {
            unset($data['amount']);
        } else {
            $message = 'Indica un importe positivo o desmarca «Recordar importe».';
            $request->validate(['amount' => ['required', Money::POSITIVE_AMOUNT_RULE]], ['amount.*' => $message]);
            if (Money::toCents($data['amount']) <= 0) {
                throw ValidationException::withMessages(['amount' => $message]);
            }
        }
        if (! $request->boolean('remember_notes')) {
            unset($data['notes']);
        }
        $fields = array_intersect_key($data['custom_fields'] ?? [], array_flip($request->input('remember_fields', [])));
        $data['custom_fields'] = array_filter($fields, fn ($value) => filled($value));
        $this->customFields->validateValues($data['custom_fields'], $project, MovementType::from($data['type']));

        return $data;
    }
}
