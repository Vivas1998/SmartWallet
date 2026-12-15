<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use App\Models\Movement;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class AdvanceMovementRules
{
    /** Se usa con el movimiento bloqueado dentro de la transacción de edición. */
    public function ensureEditable(Movement $movement, CarbonImmutable $date): void
    {
        if ($movement->budget_amount_cents === null) {
            return;
        }
        $this->ensureUnlinked($movement);
        $advance = $movement->advance;
        if ($advance === null) {
            return;
        }

        $first = $advance->activeAllocations()->join('advance_operations', 'advance_operations.id', '=', 'advance_allocations.operation_id')
            ->min('advance_operations.occurred_on');
        if ($first !== null && $date->toDateString() > $first) {
            throw ValidationException::withMessages(['occurred_on' => 'El pago no puede ser posterior a su primera compensación.']);
        }
    }

    public function ensureTrashable(Movement $movement): void
    {
        if ($movement->budget_amount_cents === null) {
            return;
        }
        $this->ensureUnlinked($movement);
        if ($movement->advance?->activeAllocations()->exists()) {
            throw ValidationException::withMessages(['movement' => 'Anula primero las compensaciones de este adelanto.']);
        }
    }

    private function ensureUnlinked(Movement $movement): void
    {
        if ($movement->advanceOperations()->whereNull('voided_at')->exists()) {
            throw ValidationException::withMessages(['movement' => 'Desvincula o anula primero la operación de Adelantos.']);
        }
    }
}
