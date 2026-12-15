<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Advances\CancelAdvanceOperation;
use App\Enums\AdvanceOperationKind;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class AdvanceOperationController extends Controller
{
    public function history(Request $request, Project $project): View
    {
        $this->authorize('viewPrivateDetails', $project);
        $filters = $request->validate([
            'party' => ['nullable', 'integer', Rule::exists('advance_parties', 'id')->where('project_id', $project->id)],
            'method' => ['nullable', Rule::enum(AdvanceOperationKind::class)],
            'state' => ['nullable', Rule::in(['active', 'cancelled'])],
        ]);
        $operations = $project->advanceOperations()
            ->when($filters['party'] ?? null, fn ($q, $id) => $q->where('party_id', $id))
            ->when($filters['method'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->when($filters['state'] ?? null, fn ($q, $state) => $state === 'active' ? $q->whereNull('voided_at') : $q->whereNotNull('voided_at'))
            ->with(['party', 'creator', 'voidedBy', 'movement.account', 'allocations.advance.movement', 'contribution', 'category', 'subcategory'])
            ->latest('occurred_on')->latest('id')->simplePaginate(15)->withQueryString();

        // Tras quitar un adelanto o purgar un movimiento pueden desaparecer sus claves externas.
        $corrections = $project->auditLogs()->where('subject_type', 'advance_operation')->where('action', 'cancelled')
            ->whereIn('subject_id', $operations->getCollection()->whereNotNull('voided_at')->modelKeys())
            ->pluck('before_values', 'subject_id');
        $parties = $project->advanceParties()->orderBy('name')->get();

        return view('advances.history', compact('project', 'parties', 'operations', 'corrections'));
    }

    public function review(Request $request, Project $project, int $operation, CancelAdvanceOperation $cancel): View|RedirectResponse
    {
        try {
            $effects = $cancel->preview($project, $request->user(), $operation);
        } catch (ValidationException $exception) {
            return to_route('advances.history', $project)->withErrors($exception->errors());
        }

        return view('advances.cancel', ['project' => $project, ...$effects]);
    }

    public function cancel(Request $request, Project $project, int $operation, CancelAdvanceOperation $cancel): RedirectResponse
    {
        $this->authorize('recordMovements', $project);
        $data = $request->validate(['snapshot' => ['required', 'string', 'size:64']]);
        $op = $cancel->handle($project, $request->user(), $operation, $data['snapshot']);

        return to_route('advances.show', [$project, $op->party_id])->with('status',
            $op->kind === AdvanceOperationKind::LinkedIncome
                ? 'Vínculo eliminado. El ingreso sigue en la cuenta.'
                : 'Operación anulada. Puedes consultar la corrección en el historial de adelantos.');
    }
}
