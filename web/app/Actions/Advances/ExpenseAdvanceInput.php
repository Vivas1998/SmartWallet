<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use App\Enums\MovementType;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class ExpenseAdvanceInput
{
    private function __construct(
        public int $amountCents,
        public ?int $partyId,
        public ?string $partyName,
        public ?string $original,
    ) {}

    /** Un formulario anterior sin este campo conserva la clasificación. Un cero explícito la retira. */
    public static function from(Request $request, MovementType $type, int $paid): ?self
    {
        if (! $request->has('has_advance')) {
            return null;
        }
        $flags = $request->validate([
            'has_advance' => ['required', 'boolean'],
            'advance_original' => ['sometimes', 'string', 'max:90'],
        ]);
        $original = $flags['advance_original'] ?? null;
        if (! $request->boolean('has_advance')) {
            return new self(0, null, null, $original);
        }
        if ($type !== MovementType::Expense) {
            throw ValidationException::withMessages(['advance' => 'Solo puedes adelantar dinero al registrar un gasto.']);
        }

        $newParty = $request->input('advance_party_id') === 'new';
        $data = $request->validate([
            'advance_party_id' => $newParty ? ['required'] : ['required', 'integer', 'min:1'],
            'advance_party_name' => ['exclude_unless:advance_party_id,new', 'required', 'string', 'max:120'],
            'advance_amount' => ['bail', 'required', Money::POSITIVE_AMOUNT_RULE],
        ], [
            'advance_party_id.*' => 'Selecciona una persona o entidad del proyecto.',
            'advance_party_name.*' => 'Indica un nombre de hasta 120 caracteres.',
            'advance_amount.*' => 'Indica cuánto esperas recuperar con un máximo de dos decimales.',
        ]);
        $amount = Money::toCents((string) $data['advance_amount']);
        if ($amount <= 0 || $amount > $paid) {
            throw ValidationException::withMessages(['advance_amount' => 'El adelanto debe ser positivo y no superar el importe pagado.']);
        }

        return new self($amount, $newParty ? null : (int) $data['advance_party_id'], $data['advance_party_name'] ?? null, $original);
    }
}
