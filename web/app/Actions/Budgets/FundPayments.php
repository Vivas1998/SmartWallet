<?php

declare(strict_types=1);

namespace App\Actions\Budgets;

use App\Enums\MovementType;
use App\Models\BudgetFundCycle;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class FundPayments
{
    public function __construct(private FundActivity $activity, private FundAccounting $accounting) {}

    public function options(Project $project, ?Movement $expense = null): array
    {
        if ($expense && $expense->type !== MovementType::Expense) {
            return [];
        }

        $linked = $expense?->budgetLink?->cycle_id;
        $cycles = $this->cycles($project, $linked);
        $balances = $this->activity->balances($project->id, $cycles, $expense?->id);

        return [
            'fundCycles' => $cycles,
            'fundBalances' => $balances,
            'fundRefunds' => $expense ? $this->refunds($expense) : [],
        ];
    }

    public function cycles(Project $project, ?int $linked = null): Collection
    {
        return BudgetFundCycle::query()->where('project_id', $project->id)->with('fund')
            ->where('start_month', '<=', CarbonImmutable::today($project->timezone)->toDateString())
            ->where(fn ($query) => $query->whereHas('fund', fn ($fund) => $fund->whereNull('archived_at'))
                ->when($linked, fn ($q) => $q->orWhereKey($linked)))
            ->latest('start_month')->get()->sortBy('fund.name');
    }

    /** Se invoca dentro de la transacción del movimiento, después de calcular su parte propia. */
    public function sync(Project $project, User $actor, Movement $expense, Request $request, ?array $before = null): void
    {
        $link = $expense->budgetLink;
        if (! $link?->cycle_id && ! $request->filled('fund_cycle_id')) {
            return;
        }
        Gate::forUser($actor)->authorize('linkBudgetMovements', $project);
        abort_unless($expense->project_id === $project->id && ! $expense->trashed_at, 404);
        if ($expense->type !== MovementType::Expense || $expense->loan_id || $expense->transfer_pair) {
            throw ValidationException::withMessages(['fund_cycle_id' => 'Solo puedes utilizar un fondo en un gasto del proyecto.']);
        }
        if ($request->has('fund_original') && $request->input('fund_original') !== (string) ($link?->cycle_id ?? 'none')) {
            throw ValidationException::withMessages(['fund_cycle_id' => 'Ha cambiado el fondo del gasto. Vuelve a abrirlo para revisar los datos.']);
        }

        $id = $request->has('fund_cycle_id') ? $request->integer('fund_cycle_id') : $link?->cycle_id;
        if (! $id) {
            if ($link?->event_id) {
                $link->update(['cycle_id' => null, 'covered_cents' => 0]);
            } else {
                $link?->delete();
            }
            $expense->unsetRelation('budgetLink');

            return;
        }

        $cycle = BudgetFundCycle::query()->where('project_id', $project->id)->lockForUpdate()->find($id);
        $same = $id === $link?->cycle_id;
        if (! $cycle || ($cycle->fund->archived_at && ! $same)) {
            throw ValidationException::withMessages(['fund_cycle_id' => 'Selecciona un fondo disponible en este proyecto.']);
        }

        $month = $expense->occurred_on->format('Y-m');
        $last = $cycle->lastPaymentMonth();
        if ($month < $cycle->start_month->format('Y-m') || ($last && $month > $last)) {
            throw ValidationException::withMessages(['fund_cycle_id' => 'Elige el ciclo que corresponde al mes del gasto.']);
        }
        $own = $expense->budget_amount_cents ?? $expense->amount_cents;
        if (! $own) {
            throw ValidationException::withMessages(['fund_cycle_id' => 'Quita el fondo si adelantas el importe completo. Solo puede cubrir tu parte.']);
        }

        // Una corrección de texto o de categoría conserva la cobertura acordada al pagar.
        $unchanged = $same && $before && ($before['budget_amount_cents'] ?? $before['amount_cents']) === $own
            && substr($before['occurred_on'], 0, 7) === $month;
        if ($unchanged) {
            return;
        }
        $balances = $this->activity->balances($project->id, collect([$cycle]), $expense->id)[$id];
        $available = $this->available($balances, $month, $own, $this->refunds($expense));
        if ($same && $cycle->fund->archived_at) {
            $available = min($available, $link->covered_cents);
        }
        $amounts = $this->accounting->payment($own, $available);
        $link ??= $expense->budgetLink()->make(['project_id' => $project->id, 'created_by_user_id' => $actor->id]);
        $link->fill(['cycle_id' => $id, 'covered_cents' => $amounts['covered_cents']])->save();
        $expense->setRelation('budgetLink', $link);

        if ($amounts['budget_cents']) {
            $request->session()->flash('fund_warning', 'El fondo cubre '.number_format($amounts['covered_cents'] / 100, 2, ',', '.')
                .' €. Los '.number_format($amounts['budget_cents'] / 100, 2, ',', '.').' € restantes se imputan al presupuesto del mes del gasto.');
        }
    }

    /** Impide retirar una devolución ya utilizada o restaurar una cobertura que ya se ha gastado. */
    public function checkBalance(Movement $movement): void
    {
        $expense = $movement->type === MovementType::Refund ? $movement->originalMovement : $movement;
        $cycle = $expense?->budgetLink?->cycle;
        if (! $cycle) {
            return;
        }
        $balances = $this->activity->balances($cycle->project_id, collect([$cycle]))[$cycle->id];
        foreach ($balances as $month => $balance) {
            if ($balance < 0) {
                throw ValidationException::withMessages(['movement' => 'El saldo del fondo ya se ha utilizado. Faltarían '
                    .number_format(-$balance / 100, 2, ',', '.').' € en '.CarbonImmutable::parse($month.'-01')->format('m/Y')
                    .'. Revisa los pagos o las reservas del fondo antes de continuar.']);
            }
        }
    }

    private function refunds(Movement $expense): array
    {
        return $expense->refunds()->whereNull('trashed_at')
            ->selectRaw("DATE_FORMAT(occurred_on, '%Y-%m') AS period, SUM(amount_cents) AS total")
            ->groupBy('period')->pluck('total', 'period')->all();
    }

    /** El saldo posterior también debe alcanzar para los otros pagos. Las devoluciones reducen la cobertura necesaria. */
    public function available(array $balances, string $month, int $own, array $refunds): int
    {
        $available = $own;
        $balance = 0;
        $dates = $balances + $refunds + [$month => 0];
        ksort($dates);
        foreach (array_keys($dates) as $date) {
            $balance = $balances[$date] ?? $balance;
            if ($date < $month) {
                continue;
            }
            // Al vincular un pago ya devuelto, la devolución del mismo mes no financia el pago original.
            if ($date === $month) {
                $available = min($available, $balance);
            }
            $own -= (int) ($refunds[$date] ?? 0);
            if ($own > $balance) {
                $available = min($available, $balance);
            }
        }

        return max(0, $available);
    }
}
