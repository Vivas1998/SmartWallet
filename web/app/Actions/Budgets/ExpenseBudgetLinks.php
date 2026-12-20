<?php

declare(strict_types=1);

namespace App\Actions\Budgets;

use App\Enums\MovementType;
use App\Models\BudgetEvent;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ExpenseBudgetLinks
{
    /** La fecha del viaje no limita la fecha de compra. Se admite corregir un vínculo histórico. */
    public function events(Project $project, ?int $current = null): Collection
    {
        return $project->budgetEvents()->where(fn ($query) => $query->whereNull('archived_at')->whereNull('finished_at')
            ->when($current, fn ($q) => $q->orWhereKey($current)))
            ->with(['tag', 'fund'])->orderByDesc('starts_on')->orderBy('name')->get();
    }

    /** Después de calcular la cobertura, dentro de la transacción del gasto. */
    public function syncEvent(Project $project, User $actor, Movement $movement, Request $request, array $tags): array
    {
        $link = $movement->budgetLink;
        if ($request->has('event_original') && $request->input('event_original') !== (string) ($link?->event_id ?? 'none')) {
            throw ValidationException::withMessages(['event_id' => 'Ha cambiado el evento del gasto. Vuelve a abrirlo antes de guardar.']);
        }
        if (! $link?->event_id && ! $request->filled('event_id')) {
            return $tags;
        }

        Gate::forUser($actor)->authorize('linkBudgetMovements', $project);
        abort_unless($movement->project_id === $project->id && ! $movement->trashed_at, 404);
        if ($movement->type !== MovementType::Expense || $movement->loan_id || $movement->transfer_pair) {
            throw ValidationException::withMessages(['event_id' => 'Solo puedes asignar un evento a un gasto del proyecto.']);
        }

        $id = $request->has('event_id') ? $request->integer('event_id') : $link?->event_id;
        $event = $link?->event;
        if ($id !== $event?->id) {
            $event = $id ? $project->budgetEvents()->whereNull('archived_at')->whereNull('finished_at')->lockForUpdate()->find($id) : null;
            if ($id && ! $event) {
                throw ValidationException::withMessages(['event_id' => 'Selecciona un evento disponible en este proyecto.']);
            }
        }

        $tags = $this->tags($movement, $event, $tags);
        $this->save($movement, $actor, $event?->id, $link?->cycle_id, $link?->covered_cents ?? 0);

        return $tags;
    }

    /** La etiqueta del evento se gestiona con el vínculo. Las demás conservan la selección manual. */
    public function tags(Movement $movement, ?BudgetEvent $event, array $ids): array
    {
        $original = $movement->budgetLink?->event;
        if ($original && $original->id !== $event?->id) {
            $ids = array_diff($ids, [$original->tag_id]);
        }
        if ($event) {
            $ids[] = $event->tag_id;
        }
        $ids = array_values(array_unique($ids));
        if (count($ids) > 20) {
            throw ValidationException::withMessages(['tag_ids' => '«'.$movement->concept.'» superaría el máximo de 20 etiquetas. Retira otra etiqueta para continuar.']);
        }

        return $ids;
    }

    /** Solo se guarda la combinación revisada. Un vínculo puede tener uno o ambos destinos. */
    public function save(Movement $movement, User $actor, ?int $eventId, ?int $cycleId, int $covered): void
    {
        $link = $movement->budgetLink;
        if (! $cycleId && ! $eventId) {
            $link?->delete();
            $movement->setRelation('budgetLink', null);

            return;
        }

        $link ??= $movement->budgetLink()->make(['project_id' => $movement->project_id, 'created_by_user_id' => $actor->id]);
        $link->fill(['event_id' => $eventId, 'cycle_id' => $cycleId, 'covered_cents' => $covered]);
        if ($link->isDirty()) {
            $link->save();
            $link->unsetRelation('event')->unsetRelation('cycle');
        }
        $movement->setRelation('budgetLink', $link);
    }
}
