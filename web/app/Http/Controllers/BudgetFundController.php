<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Budgets\AdvancedBudgetBalances;
use App\Actions\Budgets\BudgetFundLedger;
use App\Actions\Budgets\FundAccounting;
use App\Actions\Budgets\ManageBudgetFund;
use App\Enums\CategoryType;
use App\Enums\FundEntryKind;
use App\Http\Requests\BudgetFundRequest;
use App\Models\BudgetFund;
use App\Models\Project;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BudgetFundController extends Controller
{
    public function __construct(
        private readonly ManageBudgetFund $manager,
        private readonly AdvancedBudgetBalances $balances,
    ) {}

    public function index(Request $request, Project $project, FundAccounting $accounting): View
    {
        $this->authorize('view', $project);
        $today = CarbonImmutable::today($project->timezone);
        $archived = $request->boolean('archived');
        $funds = $project->budgetFunds()
            ->when($archived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->with(['category', 'subcategory', 'latestCycle' => fn ($query) => $query->withExists([
                'entries as scheduled' => fn ($query) => $query->where('scheduled_month', $today->startOfMonth()->toDateString()),
            ])])
            ->withExists(['events', 'usedCycles'])
            ->orderBy('name')->get()->sortBy('latestCycle.due_on');
        $balances = $this->balances->cycles($project->id, $funds->pluck('latestCycle')->filter());
        $cards = $funds->map(function (BudgetFund $fund) use ($today, $balances, $accounting, $project) {
            $cycle = $fund->latestCycle;
            if (! $cycle) {
                return ['fund' => $fund, 'cycle' => null];
            }
            $balance = $balances->get($cycle->id);
            $next = $cycle->scheduled ? $today->startOfMonth()->addMonth() : $cycle->nextMonth();
            $quota = $fund->archived_at || $project->isArchived() ? 0 : $accounting->monthlyAmount($cycle, $next, $balance['pending_cents']);

            return compact('fund', 'cycle', 'balance', 'quota', 'next');
        });

        return view('budgets.funds.index', [
            'project' => $project, 'today' => $today, 'month' => $this->month($request, $project),
            'cards' => $cards, 'archived' => $archived,
            'fundNotices' => ! $archived && $request->user()->can('viewPrivateDetails', $project)
                ? $project->recoveryNotices()->whereNull('dismissed_at')->where('details->[0]->type', 'budget_fund')->latest('id')->get() : [],
            'hasArchived' => $archived || $project->budgetFunds()->whereNotNull('archived_at')->exists(),
            'canManage' => $request->user()->can('manageBudgetFunds', $project),
        ]);
    }

    public function history(Request $request, Project $project, int $fund, BudgetFundLedger $ledger): View
    {
        $this->authorize('view', $project);
        $model = $project->budgetFunds()->findOrFail($fund);
        $cycle = $model->cycles()->when($request->has('cycle'), fn ($query) => $query->whereKey($request->integer('cycle')))
            ->latest('start_month')->firstOrFail();

        $next = $model->cycles()->where('start_month', '>', $cycle->start_month)->oldest('start_month')->first();

        $today = CarbonImmutable::today($project->timezone);

        return view('budgets.funds.history', [
            'project' => $project, 'fund' => $model, 'month' => $this->month($request, $project),
            'cycle' => $cycle, 'balance' => $this->balances->cycle($cycle),
            'previous' => $model->cycles()->where('start_month', '<', $cycle->start_month)->latest('start_month')->value('id'),
            'next' => $next?->id,
            'carryLimit' => $cycle->closed_at && $next && ! $model->archived_at
                && $next->hasStartedOn($today) ? $ledger->carryLimit($cycle, $next) : 0,
            'currentMonth' => $today->format('Y-m'),
            'payments' => $project->movements()->whereNull('trashed_at')
                ->whereHas('budgetLink', fn ($query) => $query->where('cycle_id', $cycle->id))
                ->with('budgetLink')->withSum(['refunds as refunded_cents' => fn ($q) => $q->whereNull('trashed_at')], 'amount_cents')
                ->latest('occurred_on')->latest('id')->simplePaginate(12, pageName: 'payments')->withQueryString(),
            'entries' => $cycle->entries()->latest('budget_month')->latest('id')->simplePaginate(12)->withQueryString(),
        ]);
    }

    public function carry(Request $request, Project $project, int $fund, BudgetFundLedger $ledger): RedirectResponse
    {
        $this->authorize('manageBudgetFunds', $project);
        $data = $request->validate([
            'cycle_id' => ['required', 'integer', 'min:1'],
            'next_cycle_id' => ['required', 'integer', 'min:1'],
            'amount' => ['bail', 'required', 'string', Money::POSITIVE_AMOUNT_RULE],
            'request_id' => ['required', 'uuid'],
        ], ['amount.*' => 'Indica un importe positivo con hasta dos decimales.']);
        $ledger->carry($project, $request->user(), $fund, (int) $data['cycle_id'], (int) $data['next_cycle_id'],
            Money::toCents($data['amount']), $data['request_id']);

        return to_route('budgets.funds.history', [$project, $fund, 'cycle' => $data['next_cycle_id'], 'month' => $this->month($request, $project)->format('Y-m')])
            ->with('status', 'Saldo trasladado al ciclo siguiente. El consumo mensual se mantiene.');
    }

    public function entry(Request $request, Project $project, int $fund, BudgetFundLedger $ledger): RedirectResponse
    {
        $this->authorize('manageBudgetFunds', $project);
        $data = $request->validate([
            'cycle_id' => ['required', 'integer', 'min:1'],
            'kind' => ['required', 'in:manual,release'],
            'budget_month' => ['required', 'date_format:Y-m'],
            'amount' => ['bail', 'required', 'string', Money::POSITIVE_AMOUNT_RULE],
            'request_id' => ['required', 'uuid'],
        ], [
            'kind.*' => 'Elige reservar o liberar dinero.',
            'budget_month.*' => 'Indica el mes del presupuesto.',
            'amount.*' => 'Indica un importe positivo con hasta dos decimales.',
        ]);
        $cycle = $project->budgetFunds()->findOrFail($fund)->cycles()->findOrFail($data['cycle_id']);
        $kind = FundEntryKind::from($data['kind']);
        $month = CarbonImmutable::parse($data['budget_month'].'-01', $project->timezone);
        $ledger->post($project, $request->user(), $cycle->id, $kind, $month, Money::toCents($data['amount']), $data['request_id']);

        return to_route('budgets.funds.history', [$project, $fund, 'cycle' => $cycle->id, 'month' => $data['budget_month']])
            ->with('status', $kind === FundEntryKind::Manual ? 'Reserva registrada.' : 'Saldo liberado para el presupuesto.');
    }

    public function create(Request $request, Project $project): View
    {
        $this->authorize('manageBudgetFunds', $project);

        return $this->form($request, $project, new BudgetFund);
    }

    public function edit(Request $request, Project $project, int $fund): View
    {
        $this->authorize('manageBudgetFunds', $project);
        $model = $project->budgetFunds()->whereNull('archived_at')->findOrFail($fund);

        return $this->form($request, $project, $model);
    }

    private function form(Request $request, Project $project, BudgetFund $fund): View
    {
        $cycle = $fund->exists ? $fund->cycles()->whereNull('closed_at')->latest('start_month')->firstOrFail() : null;
        $categories = $project->categories()->where('type', CategoryType::Expense)->whereNull('parent_id')
            ->where(fn ($query) => $query->whereNull('archived_at')->orWhere('id', $fund->category_id))
            ->with(['children' => fn ($query) => $query->where('type', CategoryType::Expense)
                ->where(fn ($query) => $query->whereNull('archived_at')->orWhere('id', $fund->subcategory_id))])
            ->orderBy('position')->orderBy('name')->get();
        $today = CarbonImmutable::today($project->timezone)->startOfMonth();
        $scheduled = $cycle && $cycle->entries()->where('scheduled_month', $today->toDateString())->exists();
        $balance = $cycle ? $this->balances->cycle($cycle) : null;

        return view('budgets.funds.form', [
            'project' => $project, 'fund' => $fund, 'cycle' => $cycle, 'categories' => $categories,
            'month' => $this->month($request, $project), 'today' => $today,
            'nextMonth' => $scheduled ? $today->addMonth() : $cycle?->processed_through_month?->addMonth(),
            'locked' => $cycle && $cycle->hasActivity(),
            'alreadyCounted' => $cycle ? $balance['reserved_cents'] - $cycle->opening_cents + $balance['paid_cents'] - $balance['covered_cents'] : 0,
        ]);
    }

    public function store(BudgetFundRequest $request, Project $project): RedirectResponse
    {
        $this->manager->save($project, $request->user(), $request->definition());

        return $this->backToFunds($request, $project, 'Fondo creado.');
    }

    public function update(BudgetFundRequest $request, Project $project, int $fund): RedirectResponse
    {
        $this->manager->save($project, $request->user(), $request->definition(), $fund, $request->integer('cycle_id'));

        return $this->backToFunds($request, $project, 'Fondo actualizado.');
    }

    public function archive(Request $request, Project $project, int $fund): RedirectResponse
    {
        $this->manager->archive($project, $request->user(), $fund, true);

        return $this->backToFunds($request, $project, 'Fondo archivado. Puedes recuperarlo en Fondos archivados.');
    }

    public function restore(Request $request, Project $project, int $fund): RedirectResponse
    {
        $this->manager->archive($project, $request->user(), $fund, false);

        return $this->backToFunds($request, $project, 'Fondo restaurado.');
    }

    public function destroy(Request $request, Project $project, int $fund): RedirectResponse
    {
        $this->manager->delete($project, $request->user(), $fund);

        return $this->backToFunds($request, $project, 'Fondo eliminado.');
    }

    private function month(Request $request, Project $project): CarbonImmutable
    {
        $month = $request->query('month');
        if (is_string($month) && preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/D', $month)) {
            return CarbonImmutable::parse($month.'-01', $project->timezone);
        }

        return CarbonImmutable::today($project->timezone)->startOfMonth();
    }

    private function backToFunds(Request $request, Project $project, string $message): RedirectResponse
    {
        return redirect()->route('budgets.funds.index', [$project, 'month' => $this->month($request, $project)->format('Y-m')])
            ->with('status', $message);
    }
}
