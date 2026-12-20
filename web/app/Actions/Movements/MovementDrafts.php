<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Support\Money;
use Illuminate\Http\Request;

final class MovementDrafts
{
    /** El borrador conserva valores del formulario, nunca la autorización para repetir un pago. */
    public function payload(Request $request): array
    {
        $data = $request->only([
            'type', 'concept', 'amount', 'occurred_on', 'financial_account_id', 'category_id',
            'subcategory_id', 'paid_by_user_id', 'notes', 'tag_ids', 'custom_fields', 'show_in_calendar',
        ]);
        if ($request->input('type') === 'expense' && $request->filled('event_id')) {
            $data['event_id'] = $request->input('event_id');
        }
        if ($request->input('type') === 'expense' && $request->filled('fund_cycle_id')) {
            $data['fund_cycle_id'] = $request->input('fund_cycle_id');
        }
        if ($request->input('type') === 'expense' && $request->boolean('has_advance')) {
            $data['has_advance'] = true;
            $data += $request->only(['advance_party_id', 'advance_amount']);
            if ($request->input('advance_party_id') === 'new') {
                $data['advance_party_name'] = $request->input('advance_party_name');
            }
        }

        return $data;
    }

    /** @return list<string> */
    public function missing(array $data): array
    {
        $required = [
            'concept' => 'el concepto',
            'amount' => 'el importe',
            'occurred_on' => 'la fecha',
            'financial_account_id' => 'la cuenta',
            'category_id' => 'la categoría',
        ];
        if ($data['has_advance'] ?? false) {
            $required['advance_party_id'] = 'la persona o entidad';
            $required['advance_amount'] = 'el importe adelantado';
            if (($data['advance_party_id'] ?? null) === 'new') {
                $required['advance_party_name'] = 'el nombre de la ficha';
            }
        }

        $missing = [];
        foreach ($required as $key => $label) {
            if (blank($data[$key] ?? null) || (in_array($key, ['amount', 'advance_amount'], true) && Money::toCents($data[$key]) === 0)) {
                $missing[] = $label;
            }
        }

        return $missing;
    }
}
