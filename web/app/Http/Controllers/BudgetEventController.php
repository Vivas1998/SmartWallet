<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Budgets\AdvancedBudgetBalances;
use App\Actions\Budgets\ManageBudgetEvent;
use App\Enums\CategoryType;
use App\Enums\MovementType;
use App\Http\Requests\BudgetEventRequest;
use App\Models\BudgetEvent;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BudgetEventController extends Controller
{
    private const GROUPS = ['active' => 'Activos', 'finished' => 'Finalizados', 'archived' => 'Archivados'];

    public function __construct(private readonly ManageBudgetEvent $manager) {}

    public function index(Request $request, Project $project, AdvancedBudgetBalances $balances): View
    {
        $this->authorize('view', $project);
        $today = CarbonImmutable::today($project->timezone);
        $group = $this->group($request);
        $groups = $project->budgetEvents()->orderBy('starts_on')->orderBy('name')->get()
            ->groupBy(fn (BudgetEvent $event) => $event->group($today));
        $events = $groups->get($group, $project->budgetEvents()->getRelated()->newCollection());
        if ($group !== 'active') {
            $events = $events->sortByDesc($group === 'archived' ? 'archived_at' : 'ends_on');
        }
        $events->load(['tag', 'fund', 'limits.category'])->loadExists('links');
        $totals = $balances->events($project->id, $events);
        $categoryIds = $totals->flatMap(fn ($row) => $row['by_category']->keys())->unique();
        $categories = $project->categories()->whereIn('id', $categoryIds)->pluck('name', 'id');

        return view('budgets.events.index', [
            'project' => $project, 'month' => $this->month($request, $project), 'today' => $today,
            'labels' => self::GROUPS, 'counts' => $groups->map->count(), 'group' => $group,
            'events' => $events, 'totals' => $totals, 'categories' => $categories,
            'canManage' => $request->user()->can('manageBudgetEvents', $project),
        ]);
    }

    public function payments(Request $request, Project $project, int $event, AdvancedBudgetBalances $balances): View
    {
        $this->authorize('view', $project);
        $model = $project->budgetEvents()->findOrFail($event);

        return view('budgets.events.payments', [
            'project' => $project, 'event' => $model, 'today' => CarbonImmutable::today($project->timezone),
            'month' => $this->month($request, $project), 'balance' => $balances->event($model),
            'canLink' => $request->user()->can('linkBudgetMovements', $project),
            'payments' => $project->movements()->where('type', MovementType::Expense)->whereNull('trashed_at')
                ->whereHas('budgetLink', fn ($query) => $query->where('event_id', $event))
                ->with(['budgetLink.cycle.fund', 'category', 'subcategory'])
                ->withSum(['refunds as refunded_cents' => fn ($q) => $q->whereNull('trashed_at')], 'amount_cents')
                ->latest('occurred_on')->latest('id')->simplePaginate(20)->withQueryString(),
        ]);
    }

    public function create(Request $request, Project $project): View
    {
        $this->authorize('manageBudgetEvents', $project);

        return $this->form($request, $project, new BudgetEvent);
    }

    public function edit(Request $request, Project $project, int $event): View
    {
        $this->authorize('manageBudgetEvents', $project);
        $model = $project->budgetEvents()->whereNull('archived_at')->whereNull('finished_at')->findOrFail($event);

        return $this->form($request, $project, $model);
    }

    private function form(Request $request, Project $project, BudgetEvent $event): View
    {
        $limits = $event->exists ? $event->limits()->pluck('limit_cents', 'category_id') : collect();
        $categories = $project->categories()->where('type', CategoryType::Expense)->whereNull('parent_id')
            ->where(fn ($query) => $query->whereNull('archived_at')->orWhereIn('id', $limits->keys()))
            ->orderByRaw('archived_at is not null')->orderBy('position')->orderBy('name')->get();

        return view('budgets.events.form', [
            'project' => $project, 'event' => $event, 'categories' => $categories, 'limits' => $limits,
            'funds' => $project->budgetFunds()->where(fn ($query) => $query->whereNull('archived_at')
                ->when($event->fund_id, fn ($q, $id) => $q->orWhereKey($id)))->orderBy('name')->get(),
            'month' => $this->month($request, $project), 'group' => $this->group($request),
            'today' => CarbonImmutable::today($project->timezone),
        ]);
    }

    public function store(BudgetEventRequest $request, Project $project): RedirectResponse
    {
        $model = $this->manager->save($project, $request->user(), $request->definition());

        return $this->backToList($request, $project, 'Evento creado.', $model);
    }

    public function update(BudgetEventRequest $request, Project $project, int $event): RedirectResponse
    {
        $model = $this->manager->save($project, $request->user(), $request->definition(), $event);

        return $this->backToList($request, $project, 'Evento actualizado.', $model);
    }

    public function state(Request $request, Project $project, int $event): RedirectResponse
    {
        $this->authorize('manageBudgetEvents', $project);
        $messages = [
            'archive' => 'Evento archivado.', 'restore' => 'Evento restaurado.',
            'finish' => 'Evento finalizado.', 'reopen' => 'Finalización manual retirada. El estado vuelve a depender de las fechas.',
        ];
        $data = $request->validate(['operation' => ['required', 'string', 'in:'.implode(',', array_keys($messages))]]);
        $model = $this->manager->transition($project, $request->user(), $event, $data['operation']);

        return $this->backToList($request, $project, $messages[$data['operation']], $model);
    }

    public function destroy(Request $request, Project $project, int $event): RedirectResponse
    {
        $this->authorize('manageBudgetEvents', $project);
        $this->manager->delete($project, $request->user(), $event);

        return $this->backToList($request, $project, 'Evento sin uso eliminado.');
    }

    private function group(Request $request): string
    {
        $group = $request->query('group');

        return is_string($group) && isset(self::GROUPS[$group]) ? $group : 'active';
    }

    private function month(Request $request, Project $project): CarbonImmutable
    {
        $month = $request->query('month');
        if (is_string($month) && preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/D', $month)) {
            return CarbonImmutable::parse($month.'-01', $project->timezone);
        }

        return CarbonImmutable::today($project->timezone)->startOfMonth();
    }

    private function backToList(Request $request, Project $project, string $message, ?BudgetEvent $event = null): RedirectResponse
    {
        $group = $event?->group(CarbonImmutable::today($project->timezone)) ?? $this->group($request);
        $url = route('budgets.events.index', [$project, 'month' => $this->month($request, $project)->format('Y-m'), 'group' => $group]);

        return redirect($url.($event ? '#evento-'.$event->id : ''))->with('status', $message);
    }
}
