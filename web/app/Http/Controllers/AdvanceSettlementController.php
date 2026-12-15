<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Advances\AdvanceBalances;
use App\Actions\Advances\CollectAdvance;
use App\Actions\Advances\SettleAdvance;
use App\Enums\CategoryType;
use App\Models\Project;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdvanceSettlementController extends Controller
{
    public function __construct(private SettleAdvance $settlement) {}

    public function create(Project $project, int $advance, string $method): View|RedirectResponse
    {
        $this->authorize('recordMovements', $project);
        $assume = $method === 'asumir';
        $proposal = $this->settlement->proposal($project, $advance, $assume);
        $target = $proposal['advance'];
        if ($target->party->archived_at || $target->amount_cents <= $target->applied_cents) {
            return to_route('advances.show', [$project, $target->party_id, 'focus' => $target->id])
                ->withErrors(['advance' => 'Este adelanto ya está resuelto o su ficha está archivada.']);
        }

        return view('advances.settle', $proposal + [
            'project' => $project,
            'method' => $method,
            'assume' => $assume,
            'today' => CarbonImmutable::today($project->timezone)->toDateString(),
            'categories' => $project->categories()->whereNull('parent_id')->whereNull('archived_at')
                ->where('type', CategoryType::Expense)->with(['children' => fn ($q) => $q
                ->where('project_id', $project->id)->whereNull('archived_at')->where('type', CategoryType::Expense)])
                ->orderBy('position')->orderBy('name')->get(),
            'requestId' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, Project $project, int $advance, string $method): RedirectResponse
    {
        $this->authorize('recordMovements', $project);
        $assume = $method === 'asumir';
        $budget = $assume || $request->boolean('consume_budget');
        $manual = ! $assume && $request->input('distribution') === 'manual';
        $data = $this->validated($request, $project, [
            'snapshot' => ['required', 'string', 'size:64'],
            'distribution' => $assume ? ['prohibited'] : ['required', 'in:auto,manual'],
            'parts' => $manual ? ['required', 'array'] : ['prohibited'],
            'parts.*' => ['nullable', 'string', Money::POSITIVE_AMOUNT_RULE],
            'consume_budget' => $assume ? ['prohibited'] : ['sometimes', 'boolean'],
            'budget_month' => $budget ? ['required', 'date_format:Y-m', 'after_or_equal:1000-01'] : ['prohibited'],
            'category_id' => $budget ? ['required', 'integer', 'min:1'] : ['prohibited'],
            'subcategory_id' => $budget ? ['nullable', 'integer', 'min:1'] : ['prohibited'],
            'financial_account_id' => ['prohibited'],
        ]);
        $operation = $this->settlement->record($project, $request->user(), $advance, $assume, $data);

        $selection = $assume ? ['focus' => $advance] : ['contribution' => $operation->id];

        return to_route('advances.show', [$project, $operation->party_id, ...$selection])
            ->with('status', $assume ? 'Importe asumido como gasto propio. El saldo bancario se mantiene.'
                : 'Aportación compensada. El saldo de tus cuentas se mantiene.');
    }

    public function payment(Project $project, int $contribution, AdvanceBalances $balances, CollectAdvance $collection): View|RedirectResponse
    {
        $this->authorize('recordMovements', $project);
        $operation = $this->settlement->contribution($project, $contribution);
        $due = $balances->amountDue($operation);
        if ($operation->party->archived_at || ! $due) {
            return to_route('advances.show', [$project, $operation->party_id])
                ->withErrors(['contribution' => 'Esta aportación está saldada o su ficha está archivada.']);
        }

        return view('advances.pay', [
            'project' => $project, 'contribution' => $operation, 'due' => $due,
            'accounts' => $collection->accounts($project)->orderBy('position')->get(),
            'today' => CarbonImmutable::today($project->timezone)->toDateString(),
            'requestId' => (string) Str::uuid(),
        ]);
    }

    public function pay(Request $request, Project $project, int $contribution): RedirectResponse
    {
        $this->authorize('recordMovements', $project);
        $data = $this->validated($request, $project, [
            'due_cents' => ['required', 'integer', 'min:1'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'paid' => ['accepted'],
            'consume_budget' => ['prohibited'],
            'budget_month' => ['prohibited'],
            'parts' => ['prohibited'],
        ]);
        $payment = $this->settlement->pay($project, $request->user(), $contribution, $data);

        return to_route('advances.show', [$project, $payment->party_id, 'contribution' => $contribution])
            ->with('status', 'Pago registrado. Se ha descontado de la cuenta sin volver a consumir presupuesto.');
    }

    private function validated(Request $request, Project $project, array $rules): array
    {
        return $request->validate($rules + [
            'request_id' => ['required', 'uuid'],
            'amount' => ['required', 'string', Money::POSITIVE_AMOUNT_RULE],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::today($project->timezone)->toDateString()],
            'concept' => ['required', 'string', 'max:180'],
        ], [
            'amount.*' => 'Indica un importe válido con hasta dos decimales.',
            'parts.*' => 'Revisa el reparto entre los gastos seleccionados.',
            'occurred_on.*' => 'Indica una fecha válida hasta hoy.',
            'concept.*' => 'Escribe un concepto de hasta 180 caracteres.',
            'category_id.*' => 'Selecciona una categoría de gasto.',
            'budget_month.*' => 'Indica el mes de consumo del presupuesto.',
            'paid.accepted' => 'Confirma que el dinero ya ha salido de tu cuenta.',
            'financial_account_id.required' => 'Indica desde qué cuenta has pagado.',
        ]);
    }
}
