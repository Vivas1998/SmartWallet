<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Advances\AdvancePartyRegistry;
use App\Actions\Advances\BuildAdvanceOverview;
use App\Actions\Audit\RecordProjectAudit;
use App\Enums\AdvanceOperationKind;
use App\Models\AdvanceParty;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdvanceController extends Controller
{
    public function __construct(
        private BuildAdvanceOverview $overview,
        private RecordProjectAudit $audit,
        private AdvancePartyRegistry $parties,
    ) {}

    public function index(Project $project): View
    {
        $this->authorize('view', $project);
        $rows = DB::transaction(fn () => $this->overview->rows($project));
        [$active, $archived] = $rows->partition(fn ($row) => $row['party']->archived_at === null);

        return view('advances.index', [
            'project' => $project,
            'active' => $active,
            'archived' => $archived,
            'summary' => $this->overview->totals($rows),
        ]);
    }

    public function show(Request $request, Project $project, AdvanceParty $party): View
    {
        $this->authorize('view', $project);
        abort_unless($party->project_id === $project->id, 404);
        $today = CarbonImmutable::today($project->timezone)->toDateString();

        return DB::transaction(function () use ($request, $project, $party, $today) {
            $summary = $this->overview->rows($project, $party)->sole();
            $query = $party->advances()->select('advances.*')
                ->join('movements', 'movements.id', '=', 'advances.movement_id')
                ->where('movements.project_id', $project->id)->whereNull('movements.trashed_at')
                ->where('movements.occurred_on', '<=', $today);
            $focus = $request->integer('focus');
            $page = null;
            if ($focus) {
                $date = (clone $query)->where('advances.id', $focus)->select('movements.occurred_on')->value('movements.occurred_on');
                if ($date) {
                    $before = (clone $query)->whereRaw('(movements.occurred_on, advances.id) > (?, ?)', [$date, $focus])->count();
                    $page = intdiv($before, 20) + 1;
                }
            }
            $advances = $query->with(['movement.account', 'movement.category', 'movement.subcategory',
                'activeAllocations' => fn ($q) => $q->whereHas('operation', fn ($op) => $op->where('occurred_on', '<=', $today))
                    ->with(['operation.movement.account', 'operation.category', 'operation.subcategory'])->orderBy('id')])
                ->orderByDesc('movements.occurred_on')->orderByDesc('advances.id')->paginate(20, page: $page);

            $selected = $request->integer('contribution');
            $contributions = $party->operations()->where('kind', AdvanceOperationKind::Contribution)
                ->whereNull('voided_at')->where('occurred_on', '<=', $today)
                ->when($selected, fn ($q) => $q->whereKey($selected))
                ->with(['category', 'subcategory', 'allocations.advance.movement',
                    'payments' => fn ($q) => $q->whereNull('voided_at')->with('movement.account')->orderBy('occurred_on')])
                ->latest('occurred_on')->latest('id')->simplePaginate(8, pageName: 'aportaciones');

            $preserved = $party->operations()->where('kind', AdvanceOperationKind::DifferencePayment)
                ->whereNull('voided_at')->whereHas('contribution', fn ($q) => $q->whereNotNull('voided_at'))
                ->when($selected, fn ($q) => $q->where('contribution_id', $selected))
                ->with(['movement.account', 'contribution'])->latest('occurred_on')->latest('id')
                ->simplePaginate(8, pageName: 'pagos')->appends($request->only('contribution'));

            return view('advances.show', compact('project', 'party', 'summary', 'advances', 'focus', 'contributions', 'selected', 'preserved'));
        });
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->parties->create($project, $request->user(), $request->input('name'));

        return to_route('advances.index', $project)->with('status', 'Persona o entidad añadida al proyecto.');
    }

    public function update(Request $request, Project $project, AdvanceParty $party): RedirectResponse
    {
        DB::transaction(function () use ($request, $project, $party) {
            $current = $this->lockForManagement($project, $party);
            if ($current->archived_at !== null) {
                throw ValidationException::withMessages(['name' => 'Reactiva esta persona o entidad antes de cambiar el nombre.']);
            }
            $before = $current->auditSnapshot();
            $current->name = $this->parties->validatedName($request->input('name'), $project, $current);
            if ($current->isDirty('name')) {
                $current->save();
                $this->audit->handle($project, $request->user(), 'advance_party', $current->id, 'updated', $before, $current->auditSnapshot());
            }
        }, 3);

        return to_route('advances.show', [$project, $party])->with('status', 'Nombre actualizado.');
    }

    public function archive(Request $request, Project $project, AdvanceParty $party): RedirectResponse
    {
        DB::transaction(function () use ($request, $project, $party) {
            $current = $this->lockForManagement($project, $party);
            if ($current->archived_at !== null) {
                return;
            }
            $row = $this->overview->rows($project, $current)->sole();
            if ($row['pending'] || $row['due']) {
                throw ValidationException::withMessages(['party' => 'Resuelve los importes pendientes antes de archivar esta persona o entidad.']);
            }
            $before = $current->auditSnapshot();
            $current->update(['archived_at' => now()]);
            $this->audit->handle($project, $request->user(), 'advance_party', $current->id, 'archived', $before, $current->auditSnapshot());
        }, 3);

        return to_route('advances.index', $project)->with('status', 'Persona o entidad archivada. Se conserva su historial.');
    }

    public function restore(Request $request, Project $project, AdvanceParty $party): RedirectResponse
    {
        DB::transaction(function () use ($request, $project, $party) {
            $current = $this->lockForManagement($project, $party);
            if ($current->archived_at === null) {
                return;
            }
            $before = $current->auditSnapshot();
            $current->update(['archived_at' => null]);
            $this->audit->handle($project, $request->user(), 'advance_party', $current->id, 'reactivated', $before, $current->auditSnapshot());
        }, 3);

        return to_route('advances.show', [$project, $party])->with('status', 'Persona o entidad reactivada.');
    }

    private function lockForManagement(Project $project, AdvanceParty $party): AdvanceParty
    {
        $current = Project::query()->lockForUpdate()->findOrFail($project->id);
        $this->authorize('manageAdvanceParties', $current);

        return $current->advanceParties()->lockForUpdate()->findOrFail($party->id);
    }
}
