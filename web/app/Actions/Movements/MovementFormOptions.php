<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Enums\FinancialAccountType;
use App\Enums\MovementType;
use App\Models\Movement;
use App\Models\Project;
use App\Support\CustomFieldValues;

final readonly class MovementFormOptions
{
    public function __construct(private CustomFieldValues $customFields) {}

    /** @return array<string, mixed> */
    public function handle(Project $project, ?Movement $current = null, bool $balances = false): array
    {
        $advance = $current?->advance;

        return [
            'advance' => $advance,
            'appliedCents' => $advance ? (int) $advance->activeAllocations()->sum('amount_cents') : 0,
            'refundedCents' => $current ? (int) $current->refunds()->whereNull('trashed_at')->sum('amount_cents') : 0,
            'advanceParties' => $project->advanceParties()
                ->where(fn ($query) => $query->whereNull('archived_at')->when($advance, fn ($q) => $q->orWhereKey($advance->party_id)))
                ->orderBy('name')->get(['id', 'name', 'archived_at']),
            'categories' => $project->categories()->whereNull('parent_id')
                ->where(fn ($query) => $query->whereNull('archived_at')->when($current?->category_id, fn ($q, $id) => $q->orWhereKey($id)))
                ->with(['children' => fn ($query) => $query->where(fn ($children) => $children->whereNull('archived_at')->when($current?->subcategory_id, fn ($q, $id) => $q->orWhereKey($id)))])
                ->orderBy('type')->orderBy('position')->get(),
            'accounts' => $project->financialAccounts()->where('type', '!=', FinancialAccountType::ExternalInvestment->value)
                ->where(fn ($query) => $query->whereNull('archived_at')->when($current?->financial_account_id, fn ($q, $id) => $q->orWhereKey($id)))
                ->when($balances, fn ($query) => $query->withSum('entries as entries_total', 'signed_amount_cents'))
                ->orderBy('position')->get(),
            'members' => $project->activeMembers()->orderBy('name')->get(),
            'tags' => $project->tags()->where(fn ($query) => $query->whereNull('archived_at')->when($current !== null, fn ($tags) => $tags->orWhereHas('movements', fn ($movements) => $movements->whereKey($current->id))))->orderBy('name')->get(),
            'customFieldDefinitions' => $this->customFields->definitionsForForm($project, $current),
            'customFieldValues' => $current?->customFieldValues()->with('definition')->get() ?? collect(),
        ];
    }

    /** Reutiliza únicamente referencias disponibles. Un pagador retirado debe elegirse de nuevo. */
    public function review(array $defaults, array $options): array
    {
        $unavailable = [];
        if (isset($defaults['fund_id']) && ! ($options['budgetFunds'] ?? collect())->contains('id', $defaults['fund_id'])) {
            unset($defaults['fund_id']);
            $unavailable[] = 'fondo';
        }
        if (isset($defaults['event_id']) && ! ($options['budgetEvents'] ?? collect())->contains('id', $defaults['event_id'])) {
            unset($defaults['event_id']);
            $unavailable[] = 'evento';
        }
        if (isset($defaults['fund_cycle_id']) && ! ($options['fundCycles'] ?? collect())->contains('id', $defaults['fund_cycle_id'])) {
            unset($defaults['fund_cycle_id']);
            $unavailable[] = 'fondo';
        }
        $type = MovementType::from($defaults['type'] ?? 'expense');
        $account = $options['accounts']->find($defaults['financial_account_id'] ?? null);
        if (isset($defaults['financial_account_id']) && ! in_array($account?->type, FinancialAccountType::forManualMovement($type), true)) {
            unset($defaults['financial_account_id']);
            $unavailable[] = 'cuenta';
        }
        $category = $options['categories']->find($defaults['category_id'] ?? null);
        if (isset($defaults['category_id']) && $category?->type->value !== $type->value) {
            unset($defaults['category_id'], $defaults['subcategory_id']);
            $unavailable[] = 'categoría';
        }
        if (isset($defaults['subcategory_id']) && ! $category?->children->find($defaults['subcategory_id'])) {
            unset($defaults['subcategory_id']);
            $unavailable[] = 'subcategoría';
        }
        if (isset($defaults['paid_by_user_id']) && ! $options['members']->find($defaults['paid_by_user_id'])) {
            $defaults['paid_by_user_id'] = '';
            $unavailable[] = 'pagador';
        }
        $party = $defaults['advance_party_id'] ?? null;
        if ($party !== null && $party !== 'new' && ! $options['advanceParties']->find($party)) {
            $defaults['advance_party_id'] = '';
            $unavailable[] = 'persona o entidad del adelanto';
        }
        $tags = $defaults['tag_ids'] ?? [];
        $defaults['tag_ids'] = array_values(array_intersect($tags, $options['tags']->modelKeys()));
        if (count($defaults['tag_ids']) !== count($tags)) {
            $unavailable[] = 'etiquetas';
        }
        $fields = $options['customFieldDefinitions']->filter(fn ($field) => $field->appliesTo($type))->modelKeys();
        $values = array_filter($defaults['custom_fields'] ?? [], fn ($value) => filled($value));
        $defaults['custom_fields'] = array_intersect_key($values, array_flip($fields));
        if (count($defaults['custom_fields']) !== count($values)) {
            $unavailable[] = 'información adicional';
        }

        return compact('defaults', 'unavailable');
    }
}
