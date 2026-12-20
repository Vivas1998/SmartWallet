<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Movements\ProjectTransfers;
use App\Actions\Recurrences\ScheduleProjectTransfers;
use App\Enums\RecurrenceFrequency;
use App\Models\Movement;
use App\Models\Project;
use App\Models\ProjectTransferSeries;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class ProjectTransferController extends Controller
{
    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);
        $today = CarbonImmutable::today('Europe/Madrid');
        $dates = $request->validate(['from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d']]);
        $from = $dates['from'] ?? $today->startOfMonth()->toDateString();
        $to = $dates['to'] ?? $today->endOfMonth()->toDateString();
        if ($from > $to) {
            throw ValidationException::withMessages(['to' => 'La fecha final debe ser igual o posterior a la inicial.']);
        }

        $user = $request->user();
        $projects = $user->projects()->where('projects.id', '!=', $project->id)->orderBy('name')->get()->keyBy('id');
        $writable = $projects->filter(fn ($p) => $user->can('recordMovements', $p));
        $targets = $writable->filter(fn ($p) => $p->currency === $project->currency)
            ->load(['financialAccounts' => fn ($q) => $q->whereNull('archived_at')->orderBy('name')])
            ->filter(fn ($p) => $p->financialAccounts->isNotEmpty());
        $sources = $project->financialAccounts()->whereNull('archived_at')->where('type', '!=', 'credit_card')->orderBy('name')->get();

        $query = $project->movements()->whereNotNull('transfer_side')->whereNull('trashed_at')->whereBetween('occurred_on', [$from, $to]);
        $totals = (clone $query)->selectRaw('transfer_side, SUM(amount_cents) AS total')->groupBy('transfer_side')->pluck('total', 'transfer_side');
        $movements = $query->with(['account', 'advanceOperations' => fn ($q) => $q->whereNull('voided_at')->with(['category', 'subcategory'])])
            ->orderByDesc('occurred_on')->orderByDesc('id')->paginate(25)->withQueryString();
        $peers = Movement::whereIn('project_id', $projects->keys())->whereIn('transfer_pair', $movements->getCollection()->pluck('transfer_pair'))
            ->with('account')->get()->keyBy('transfer_pair');
        $series = ProjectTransferSeries::forProject($project)->whereNotNull('next_occurrence_on')
            ->with(['source.project', 'target.project'])->orderBy('next_occurrence_on')->get();

        return view('movements.project-transfers', compact('project', 'today', 'from', 'to', 'projects', 'writable', 'targets', 'sources', 'totals', 'movements', 'peers', 'series'));
    }

    public function store(Request $request, Project $project, ScheduleProjectTransfers $schedule, TransferReimbursementController $reimbursements): RedirectResponse|View
    {
        $this->authorize('recordMovements', $project);
        $repeat = $request->filled('frequency');
        $today = CarbonImmutable::today('Europe/Madrid');
        $data = $request->validate([
            'source_id' => ['required', 'integer'],
            'purpose' => ['sometimes', 'in:ordinary,reimbursement'],
            'target_id' => ['required', 'integer', 'different:source_id'],
            'frequency' => ['nullable', Rule::enum(RecurrenceFrequency::class)],
            'start_on' => ['required', 'date_format:Y-m-d', ...($repeat ? [] : ['before_or_equal:'.$today->toDateString()])],
            'ends_on' => [Rule::excludeIf(! $repeat), 'nullable', 'date_format:Y-m-d', 'after_or_equal:start_on'],
            'show_in_calendar' => ['sometimes', 'boolean'],
        ], ['start_on.before_or_equal' => 'La transferencia puntual debe haberse realizado ya.']);
        $data += $this->details($request);
        if (($data['purpose'] ?? 'ordinary') === 'reimbursement') {
            if ($repeat) {
                throw ValidationException::withMessages(['frequency' => 'Elige una transferencia puntual o vincula una aparición ya registrada.']);
            }

            return $reimbursements->start($request, $project, $data);
        }
        $count = $schedule->create($project, $request->user(), $data);
        $month = $repeat ? $today : CarbonImmutable::parse($data['start_on'], 'Europe/Madrid');

        return redirect()->route('project-transfers.index', ['project' => $project, 'from' => $month->startOfMonth()->toDateString(), 'to' => $month->endOfMonth()->toDateString()])
            ->with('status', $repeat ? "Serie creada. Se han registrado {$count} transferencias en ambos proyectos. Si quedan fechas vencidas, se procesarán automáticamente." : 'Transferencia registrada en los dos proyectos.')
            ->with('status_persistent', $repeat);
    }

    public function change(Request $request, Project $project, Movement $movement, ProjectTransfers $ledger): RedirectResponse
    {
        $this->authorize('recordMovements', $project);
        abort_unless($movement->project_id === $project->id && $movement->transfer_pair, 404);
        $action = $request->validate(['action' => 'required|in:updated,trashed,restored'])['action'];
        $ledger->change($movement, $request->user(), $action, $action === 'updated' ? $this->details($request) : []);

        return back()->with('status', match ($action) {
            'trashed' => 'Los dos movimientos se han enviado a la papelera durante 30 días.',
            'restored' => 'Transferencia restaurada en ambos proyectos.',
            default => 'Transferencia actualizada en ambos proyectos.',
        });
    }

    public function series(Request $request, Project $project, int $series, ScheduleProjectTransfers $schedule): RedirectResponse
    {
        $this->authorize('recordMovements', $project);
        $action = $request->validate(['action' => 'required|in:pause,resume,update'])['action'];
        $schedule->change($project, $series, $request->user(), $action, $action === 'update' ? $this->details($request) : []);

        return back()->with('status', 'Serie de transferencias actualizada.');
    }

    private function details(Request $request): array
    {
        $data = $request->validate([
            'concept' => ['required', 'string', 'max:180'],
            'amount' => ['required', 'string', 'max:16', 'regex:/^(?:(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,\d{1,2})?|\d+(?:\.\d{1,2})?)$/'],
        ]);
        $cents = Money::toCents($data['amount']);
        if ($cents <= 0) {
            throw ValidationException::withMessages(['amount' => 'El importe debe ser mayor que cero.']);
        }

        return ['concept' => $data['concept'], 'amount_cents' => $cents];
    }
}
