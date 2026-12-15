<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use App\Enums\MovementType;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AdvanceMovementFilters
{
    public const STATES = [
        'ordinary' => 'Gasto ordinario',
        'pending' => 'Pendiente de compensar',
        'partial' => 'Parcialmente compensado',
        'settled' => 'Compensado',
    ];

    public static function rules(Project $project): array
    {
        return [
            'advance_party' => ['nullable', 'integer', Rule::exists('advance_parties', 'id')->where('project_id', $project->id)],
            'advance_state' => ['nullable', Rule::in(array_keys(self::STATES))],
        ];
    }

    /** El estado siempre corresponde al gasto original. La ficha también puede mostrar cobros y pagos. */
    public static function apply(Builder $query, array $filters): void
    {
        $state = $filters['advance_state'] ?? null;
        $party = $filters['advance_party'] ?? null;
        if ($party) {
            $query->where(fn ($q) => $q
                ->whereHas('advance', fn ($a) => $a->where('party_id', $party))
                ->orWhereHas('advanceOperations', fn ($op) => $op->whereNull('voided_at')->where('party_id', $party)));
        }
        if (! $state) {
            return;
        }

        $query->where('type', MovementType::Expense);
        if ($state === 'ordinary') {
            $query->whereNull('loan_id')->whereDoesntHave('advance')
                ->whereDoesntHave('advanceOperations', fn ($op) => $op->whereNull('voided_at'));

            return;
        }

        $query->whereHas('advance', function (Builder $advance) use ($state) {
            if ($state === 'pending') {
                $advance->whereDoesntHave('activeAllocations');

                return;
            }

            $totals = DB::table('advance_allocations as parts')
                ->join('advance_operations as op', 'op.id', '=', 'parts.operation_id')
                ->whereNull('op.voided_at')->whereColumn('parts.advance_id', 'advances.id')
                ->selectRaw('SUM(parts.amount_cents)');
            // SUM devuelve NULL cuando aún no se ha aplicado ninguna compensación.
            $advance->where('advances.amount_cents', $state === 'partial' ? '>' : '=', $totals);
        });
    }
}
