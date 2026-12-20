<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Audit\RecordProjectAudit;
use App\Actions\Loans\LoanLedger;
use App\Models\Loan;
use App\Models\Project;
use App\Services\Loans\Amortization;
use App\Support\LoanInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class LoanController extends Controller
{
    public function __construct(private Amortization $math, private LoanLedger $ledger, private RecordProjectAudit $audit) {}

    private function access(Project $project, Loan $loan, string $ability = 'view'): void
    {
        $this->authorize($ability, $project);
        abort_unless($loan->project_id === $project->id, 404);
    }

    public function index(Project $project): View
    {
        $this->authorize('view', $project);
        [$active,$finished] = $project->loans()->orderBy('next_on')->orderBy('name')->get()->partition(fn (Loan $loan) => $loan->remaining_cents > 0);
        $plans = $active->mapWithKeys(function (Loan $loan) {
            $plan = $this->math->plan($loan);
            unset($plan['rows']);

            return [$loan->id => $plan];
        });

        return view('loans.index', compact('project', 'active', 'finished', 'plans'));
    }

    public function show(Project $project, Loan $loan): View
    {
        $this->access($project, $loan);
        $plan = $this->math->plan($loan);
        $payments = $loan->payments()->with('account')->orderByDesc('occurred_on')->orderByDesc('id')->get();
        $last = $payments->where('loan_kind', '!=', 'funding')->sortByDesc(fn ($m) => $m->loan_context['revision'])->first();

        return view('loans.show', compact('project', 'loan', 'plan', 'payments', 'last'));
    }

    private function accounts(Project $project)
    {
        return $project->financialAccounts()->whereNull('archived_at')->whereIn('type', Loan::ACCOUNT_TYPES)->orderBy('name')->get();
    }

    private function form(Project $project, Loan $loan): View
    {
        $accounts = $this->accounts($project);
        $categories = $project->categories()->where('type', 'expense')->whereNull('archived_at')
            ->orderBy('position')->orderBy('name')->get();

        return view('loans.form', compact('project', 'loan', 'accounts', 'categories'));
    }

    public function create(Project $project): View
    {
        $this->authorize('manageLoans', $project);

        return $this->form($project, new Loan);
    }

    public function edit(Project $project, Loan $loan): View
    {
        $this->access($project, $loan, 'manageLoans');
        abort_unless($loan->remaining_cents, 404);

        return $this->form($project, $loan);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manageLoans', $project);

        return $this->save($request, $project, null);
    }

    public function update(Request $request, Project $project, Loan $loan): RedirectResponse
    {
        $this->access($project, $loan, 'manageLoans');

        return $this->save($request, $project, $loan);
    }

    private function save(Request $request, Project $project, ?Loan $current): RedirectResponse
    {
        $rules = [
            'name' => 'required|string|max:100', 'kind' => ['required', Rule::in(array_keys(Loan::KINDS))],
            'lender' => 'nullable|string|max:100', 'notes' => 'nullable|string|max:3000',
            'icon' => ['required', Rule::in(array_keys(Loan::ICONS))], 'color' => ['required', 'regex:/^#[a-fA-F0-9]{6}$/D'],
            'financial_account_id' => 'required|integer', 'category_id' => 'required|integer', 'subcategory_id' => 'nullable|integer',
            'months' => 'required|integer|min:1|max:600', 'next_on' => 'required|date_format:Y-m-d|before:2200-01-01',
            'rate_type' => 'required|in:fixed,variable', 'rate' => 'required|string', 'fee_type' => 'required|in:fixed,percent', 'fee' => 'nullable|string',
            'budget_mode' => ['required', Rule::in(array_keys(Loan::MODES))], 'automatic' => 'sometimes|boolean',
            'custom_payment' => 'nullable|string',
        ];
        $data = $request->validate($rules + ($current ? ['revision' => 'required|integer'] : [
            'origin' => 'required|in:new,existing', 'original' => 'required|string', 'opening' => 'nullable|required_if:origin,existing|string',
            'started_on' => 'required|date_format:Y-m-d|before_or_equal:'.now('Europe/Madrid')->toDateString(), 'fund' => 'sometimes|boolean',
        ]));
        $loan = DB::transaction(function () use ($request, $project, $current, $data) {
            $loan = $current ? $this->ledger->lock($project, $current, (int) $data['revision']) : $project->loans()->make();
            $before = $current ? $loan->attributesToArray() : null;
            if (! $current) {
                $original = LoanInput::cents($data, 'original', true);
                $balance = $data['origin'] === 'new' ? $original : LoanInput::cents($data, 'opening', true);
                if ($balance > $original) {
                    throw ValidationException::withMessages(['opening' => 'El capital pendiente supera el capital inicial.']);
                }
                $loan->fill(['original_cents' => $original, 'opening_cents' => $balance, 'remaining_cents' => $balance,
                    'started_on' => $data['started_on'], 'created_by_user_id' => $request->user()->id, 'revision' => 1]);
            } else {
                abort_unless($loan->remaining_cents, 409);
                $loan->revision++;
            }
            if (! $this->accounts($project)->contains('id', (int) $data['financial_account_id'])) {
                throw ValidationException::withMessages(['financial_account_id' => 'Selecciona una cuenta activa del proyecto.']);
            }
            $categories = $project->categories()->whereNull('archived_at')->where('type', 'expense');
            if (! (clone $categories)->whereNull('parent_id')->whereKey($data['category_id'])->exists() ||
                (! empty($data['subcategory_id']) && ! (clone $categories)->where('parent_id', $data['category_id'])->whereKey($data['subcategory_id'])->exists())) {
                throw ValidationException::withMessages(['category_id' => 'Selecciona una categoría de gasto y una subcategoría compatible.']);
            }
            if ($data['next_on'] < $loan->started_on->toDateString() || $loan->payments()->where('loan_due_on', '>=', $data['next_on'])->exists()) {
                throw ValidationException::withMessages(['next_on' => 'Revisa la fecha de la próxima cuota. Debe ser posterior a los vencimientos pagados.']);
            }
            $rate = LoanInput::rate($data['rate']);
            $months = (int) $data['months'];
            $unchanged = $current && $rate === $loan->rate_milli && $months === $loan->months;
            $payment = $unchanged ? $loan->instalment_cents : $this->math->instalment($loan->remaining_cents, $rate, $months);
            if ($request->filled('custom_payment')) {
                $payment = LoanInput::cents($data, 'custom_payment', true);
                if ($payment <= $this->math->interest($loan->remaining_cents, $rate)) {
                    throw ValidationException::withMessages(['custom_payment' => 'La cuota debe cubrir los intereses y devolver capital.']);
                }
            }
            $anchor = $loan->next_on?->toDateString() === $data['next_on'] ? $loan->anchor_day : CarbonImmutable::parse($data['next_on'])->day;
            $loan->fill($request->only(['name', 'kind', 'icon', 'color', 'lender', 'notes', 'financial_account_id', 'category_id', 'rate_type', 'budget_mode']));
            $loan->fill(['subcategory_id' => $data['subcategory_id'] ?? null, 'next_on' => $data['next_on'], 'anchor_day' => $anchor,
                'rate_milli' => $rate, 'months' => $months, 'instalment_cents' => $payment, 'automatic' => $request->boolean('automatic'), 'attention' => null,
                'fee_milli' => $data['fee_type'] === 'percent' ? LoanInput::rate($data['fee'] ?? '0') : 0,
                'fixed_fee_cents' => $data['fee_type'] === 'fixed' ? LoanInput::cents($data, 'fee') : 0]);
            $loan->save();
            if (! $current && $data['origin'] === 'new' && $request->boolean('fund')) {
                $this->ledger->fund($loan, $request->user());
            }
            $this->audit->handle($project, $request->user(), 'loan', $loan->id, $current ? 'updated' : 'created', $before, $loan->attributesToArray());

            return $loan;
        });

        return redirect()->route('loans.show', [$project, $loan])->with('status', 'Crédito guardado. Revisa el cuadro de amortización.');
    }

    public function payment(Request $request, Project $project, Loan $loan): View
    {
        $kind = $request->query('kind', 'instalment');
        abort_unless(in_array($kind, ['instalment', 'extra', 'history'], true), 404);
        $this->access($project, $loan, $kind === 'instalment' ? 'recordMovements' : 'manageLoans');
        abort_unless($kind === 'history' || $loan->remaining_cents, 404);
        $accounts = $this->accounts($project);
        $next = $this->math->plan($loan)['rows'][0] ?? null;
        $search = $request->validate(['q' => 'nullable|string|max:120', 'month' => 'nullable|date_format:Y-m', 'capital' => 'nullable|integer|min:1', 'strategy' => 'nullable|in:term,payment']);
        $expenses = $project->movements()->with('account')->whereNull('trashed_at')->whereNull('loan_id')->whereNull('budget_amount_cents')->where('type', 'expense')
            ->whereDoesntHave('budgetLink')->whereDoesntHave('refunds')->where('occurred_on', '>=', $loan->started_on->toDateString())
            ->when($search['q'] ?? null, fn ($q, $term) => $q->where('concept', 'like', '%'.$term.'%'))
            ->when($search['month'] ?? null, fn ($q, $month) => $q->whereBetween('occurred_on', [$month.'-01', CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString()]))
            ->latest('occurred_on')->latest('id')->paginate(30)->withQueryString();

        return view('loans.payment', compact('project', 'loan', 'accounts', 'kind', 'next', 'expenses'));
    }

    public function pay(Request $request, Project $project, Loan $loan): RedirectResponse
    {
        $this->access($project, $loan, $request->input('kind') === 'instalment' ? 'recordMovements' : 'manageLoans');
        $data = $request->validate([
            'revision' => 'required|integer', 'kind' => 'required|in:instalment,extra,history',
            'movement_id' => 'nullable|integer|required_if:kind,history', 'date' => 'nullable|required_without:movement_id|date_format:Y-m-d',
            'account' => 'nullable|required_without:movement_id|integer', 'amount' => 'nullable|required_without:movement_id|string',
            'interest' => 'required|string', 'fee' => 'nullable|string', 'strategy' => 'required_if:kind,extra|in:term,payment',
            'include_capital' => 'sometimes|boolean', 'pause_series' => 'sometimes|boolean', 'allow_duplicate' => 'sometimes|boolean',
        ]);
        $data['interest'] = LoanInput::cents($data, 'interest');
        $data['fee'] = LoanInput::cents($data, 'fee');
        if (empty($data['movement_id'])) {
            $data['amount'] = LoanInput::cents($data, 'amount', true);
            if ($data['kind'] === 'extra') {
                if (! $request->filled('fee')) {
                    $data['fee'] = $loan->fee($data['amount']);
                }
                $data['amount'] += $data['interest'] + $data['fee'];
            }
        }
        $this->ledger->pay($project, $loan, $request->user(), $data);

        return redirect()->route('loans.show', [$project, $loan])->with('status', 'Pago registrado. El historial y los saldos están actualizados.');
    }

    public function undo(Request $request, Project $project, Loan $loan): RedirectResponse
    {
        $this->access($project, $loan, 'manageLoans');
        $request->validate(['revision' => 'required|integer', 'confirm' => 'accepted']);
        $this->ledger->undo($project, $loan, $request->user(), $request->integer('revision'));

        return redirect()->route('loans.show', [$project, $loan])->with('status', 'Se ha deshecho el último pago. Revisa las cuotas futuras.');
    }

    public function simulate(Request $request, Project $project, Loan $loan): View
    {
        $this->access($project, $loan);
        abort_unless($loan->remaining_cents, 404);
        $base = $this->math->plan($loan);
        $scenarios = [];
        $extra = 0;
        $offset = 0;
        if ($request->has('extra')) {
            $data = $request->validate(['extra' => 'required|string', 'every' => 'required|in:0,1,3,6,12', 'offset' => 'required|integer|min:0|max:'.($base['months'] - 1)]);
            $extra = LoanInput::cents($data, 'extra', true);
            if ($extra > $loan->remaining_cents) {
                throw ValidationException::withMessages(['extra' => 'La aportación supera el capital pendiente.']);
            }
            $offset = (int) $data['offset'];
            foreach (['payment', 'term'] as $strategy) {
                $scenarios[$strategy] = $this->math->plan($loan, $extra, $strategy, $offset, (int) $data['every']);
            }
        }

        return view('loans.simulate', compact('project', 'loan', 'base', 'scenarios', 'extra', 'offset'));
    }
}
