<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Actions\Budgets\ExpenseBudgetLinks;
use App\Models\CustomFieldValue;
use App\Models\Movement;
use App\Models\Project;
use App\Support\CustomFieldValues;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class PreviewMovementBatch
{
    public function __construct(
        private CustomFieldValues $customFields,
        private MovementBatchImpact $impact,
        private BatchBudgetLinks $budgets,
        private ExpenseBudgetLinks $links,
    ) {}

    /** Se trabaja con una propuesta separada. Los modelos originales se conservan intactos. */
    public function handle(Project $project, Collection $rows, array $options, array $input): array
    {
        $changes = $this->validate($options, $input);
        $plans = $this->budgets->plan($project, $rows, $options, $changes);
        $proposals = $rows->map(fn (Movement $row) => $this->propose($row, $changes, $plans[$row->id]));
        $changed = $proposals->filter(fn ($row) => $row['diff'] !== []);

        return [
            'proposals' => $proposals,
            'changed' => $changed->count(),
            'accounts' => $this->impact->accounts($project, $changed),
            'budgets' => $this->impact->budgets($project, $changed),
            'destinations' => $this->budgets->impact($project, $changed),
            'duplicates' => $this->impact->duplicates($project, $proposals),
        ];
    }

    private function validate(array $options, array $input): array
    {
        $data = Validator::make($input, [
            'changes' => ['present', 'array:category_id,subcategory_id,financial_account_id,paid_by_user_id,tags,fields,event_id,fund_cycle_id'],
            'changes.event_id' => ['bail', 'nullable', Rule::when(($input['changes']['event_id'] ?? null) !== 'clear', ['integer', 'min:1']),
                Rule::in([...$options['events']->modelKeys(), ...($options['hasEvent'] ? ['clear'] : [])])],
            'changes.fund_cycle_id' => ['bail', 'nullable', Rule::when(($input['changes']['fund_cycle_id'] ?? null) !== 'clear', ['integer', 'min:1']),
                Rule::in([...$options['cycles']->modelKeys(), ...($options['hasCycle'] ? ['clear'] : [])])],
            'changes.category_id' => ['nullable', 'integer', Rule::in($options['categories']->modelKeys())],
            'changes.subcategory_id' => ['nullable', Rule::when(($input['changes']['subcategory_id'] ?? null) !== 'clear', ['integer', 'min:1'])],
            'changes.financial_account_id' => ['nullable', 'integer', Rule::in($options['accounts']->modelKeys())],
            'changes.paid_by_user_id' => ['nullable', 'integer', Rule::in($options['members']->modelKeys())],
            'changes.tags' => ['array'],
            'changes.tags.*' => ['nullable', Rule::in(['add', 'remove'])],
            'changes.fields' => ['array'],
            'changes.fields.*' => ['array:action,value'],
            'changes.fields.*.action' => ['nullable', Rule::in(['set', 'clear'])],
            'changes.fields.*.value' => ['nullable', 'string', 'max:255'],
        ], [
            'changes.event_id.in' => 'Elige un evento disponible para todos los gastos de este proyecto.',
            'changes.fund_cycle_id.in' => 'Elige un ciclo activo compatible con todas las fechas de la selección.',
            'changes.array' => 'Solo puedes cambiar los campos disponibles en el editor de lote.',
            'changes.category_id.in' => 'Elige una categoría activa compatible con todos los movimientos.',
            'changes.financial_account_id.in' => 'La cuenta debe estar activa y admitir todos los tipos y fechas del lote.',
            'changes.paid_by_user_id.in' => 'Selecciona un miembro activo del proyecto.',
            'changes.fields.*.value.max' => 'El valor no puede superar los 255 caracteres.',
        ])->validate()['changes'];

        $category = $options['categories']->find($data['category_id'] ?? null);
        $subcategory = $data['subcategory_id'] ?? null;
        $targetChild = null;
        if ($subcategory !== null) {
            $parents = $options['currentCategories'];
            $parent = $category ?? ($parents->count() === 1 ? $options['categories']->find($parents->first()) : null);
            $targetChild = $subcategory === 'clear' ? null : $parent?->children->find((int) $subcategory);
            if ($options['mixed'] || ($subcategory !== 'clear' && ! $targetChild)) {
                throw ValidationException::withMessages(['subcategory_id' => 'Elige una subcategoría de la categoría común o retírala.']);
            }
        }

        $tags = array_filter($data['tags'] ?? [], filled(...));
        if (array_diff(array_keys($tags), $options['tags']->modelKeys())) {
            throw ValidationException::withMessages(['tags' => 'Selecciona etiquetas activas de este proyecto.']);
        }

        $fields = [];
        $definitions = $options['fields']->keyBy('id');
        foreach ($data['fields'] ?? [] as $id => $field) {
            $action = $field['action'] ?? null;
            if ($action === null) {
                continue;
            }
            $definition = $definitions->get($id);
            if (! $definition) {
                throw ValidationException::withMessages(['fields' => 'Selecciona solo campos activos compatibles con todo el lote.']);
            }
            $value = $action === 'clear' ? null : $this->customFields->normalizeValue($definition, $field['value'] ?? null);
            if ($action === 'set' && $value === null) {
                throw ValidationException::withMessages(['fields' => 'Indica un valor para «'.$definition->name.'» o elige Vaciar.']);
            }
            $fields[$id] = [
                'definition' => $definition,
                'value' => $value === null ? null : (new CustomFieldValue($value))->setRelation('definition', $definition),
            ];
        }

        return [
            'event_id' => $data['event_id'] ?? null,
            'fund_cycle_id' => $data['fund_cycle_id'] ?? null,
            'category' => $category,
            'subcategory' => $targetChild,
            'clearChild' => $subcategory === 'clear',
            'account' => $options['accounts']->find($data['financial_account_id'] ?? null),
            'payer' => $options['members']->find($data['paid_by_user_id'] ?? null),
            'tags' => $options['tags']->only(array_keys($tags)),
            'tagActions' => $tags,
            'fields' => $fields,
        ];
    }

    private function propose(Movement $movement, array $changes, array $plan): array
    {
        $category = $changes['category'] ?? $movement->category;
        $account = $changes['account'] ?? $movement->account;
        $payer = $changes['payer'] ?? $movement->paidBy;
        $keepChild = ! $changes['clearChild'] && $category->id === $movement->category_id;
        $subcategory = $changes['subcategory'] ?? ($keepChild ? $movement->subcategory : null);

        $diff = $plan['diff'];
        foreach ([
            ['Categoría', $movement->category, $category],
            ['Subcategoría', $movement->subcategory, $subcategory],
            ['Cuenta', $movement->account, $account],
            ['Miembro', $movement->paidBy, $payer],
        ] as [$label, $before, $after]) {
            if ($before?->id !== $after?->id) {
                $diff[] = [$label, $before?->name, $after?->name];
            }
        }

        $tags = $movement->tags->keyBy('id');
        foreach ($changes['tags'] as $tag) {
            if ($changes['tagActions'][$tag->id] === 'add') {
                $tags->put($tag->id, $tag);
            } else {
                $tags->forget($tag->id);
            }
        }
        $event = $plan['event'];
        $old = $movement->budgetLink?->event;
        if (($event && ($changes['tagActions'][$event->tag_id] ?? null) === 'remove')
            || ($old && $old->id !== $event?->id && ($changes['tagActions'][$old->tag_id] ?? null) === 'add')) {
            throw ValidationException::withMessages(['tags' => 'Modifica el evento para cambiar su etiqueta automática.']);
        }
        $ids = $this->links->tags($movement, $event, $tags->modelKeys());
        if ($event) {
            $tags->put($event->tag_id, $event->tag);
        }
        $tags = $tags->only($ids)->values();
        if ($tags->modelKeys() !== $movement->tags->modelKeys()) {
            $diff[] = [
                'Etiquetas',
                $movement->tags->isEmpty() ? null : $movement->tags->pluck('name')->join(', '),
                $tags->isEmpty() ? null : $tags->pluck('name')->join(', '),
            ];
        }

        $previous = $movement->customFieldValues->keyBy('custom_field_definition_id');
        $fields = [];
        foreach ($changes['fields'] as $id => $field) {
            $old = $previous->get($id);
            $new = $field['value'];
            if ($old?->rawValue() !== $new?->rawValue()) {
                $diff[] = [$field['definition']->name, $old?->displayValue(), $new?->displayValue()];
                $fields[$id] = $new;
            }
        }

        return compact('movement', 'category', 'subcategory', 'account', 'payer', 'tags', 'fields', 'diff') + $plan;
    }
}
