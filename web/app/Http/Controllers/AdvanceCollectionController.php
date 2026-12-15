<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Advances\CollectAdvance;
use App\Models\Project;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdvanceCollectionController extends Controller
{
    private const PAGE_SIZE = 6;

    public function __construct(private CollectAdvance $collection) {}

    public function create(Request $request, Project $project, int $advance): View|RedirectResponse
    {
        $this->authorize('recordMovements', $project);
        $target = $this->collection->target($project, $advance);
        $pending = $target->amount_cents - $target->applied_cents;
        if ($target->party->archived_at || $pending <= 0) {
            return to_route('advances.show', [$project, $target->party_id, 'focus' => $target->id])
                ->withErrors(['advance' => $pending > 0 ? 'Reactiva la ficha antes de compensar.' : 'Este adelanto ya está resuelto.']);
        }

        $link = $request->query('method') === 'link';
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 180) : '';
        $incomes = $link ? $this->collection->incomes($project, $target)->with('account')
            ->when($search !== '', fn ($q) => $q->where('concept', 'like', '%'.$search.'%'))
            ->latest('occurred_on')->latest('id')->simplePaginate(self::PAGE_SIZE)->appends(['method' => 'link', 'q' => $search]) : null;

        return view('advances.collect', [
            'project' => $project, 'advance' => $target, 'pending' => $pending,
            'today' => CarbonImmutable::today($project->timezone)->toDateString(),
            'accounts' => $link ? collect() : $this->collection->accounts($project)->orderBy('position')->get(),
            'link' => $link, 'incomes' => $incomes, 'search' => $search,
            'requestId' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, Project $project, int $advance): RedirectResponse
    {
        $this->authorize('recordMovements', $project);
        $link = $request->input('method') === 'link';
        $data = $request->validate([
            'method' => ['required', 'in:receive,link'],
            'request_id' => ['required', 'uuid'],
            'advance_key' => ['required', 'string', 'size:64'],
            'amount' => ['required', 'string', Money::POSITIVE_AMOUNT_RULE],
            'income_id' => $link ? ['required', 'integer', 'min:1'] : ['prohibited'],
            'income_keys' => $link ? ['required', 'array', 'max:'.self::PAGE_SIZE] : ['prohibited'],
            'income_keys.*' => ['string', 'size:64'],
            'financial_account_id' => $link ? ['prohibited'] : ['required', 'integer', 'min:1'],
            'concept' => $link ? ['prohibited'] : ['required', 'string', 'max:180'],
            'occurred_on' => $link ? ['prohibited'] : ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::today($project->timezone)->toDateString()],
        ], [
            'amount.*' => 'Indica un importe válido con un máximo de dos decimales.',
            'income_id.required' => 'Selecciona un ingreso disponible.',
            'occurred_on.*' => 'Indica la fecha real del cobro, hasta hoy.',
            'concept.*' => 'Escribe un concepto de hasta 180 caracteres.',
            'financial_account_id.required' => 'Selecciona la cuenta en la que has recibido el dinero.',
        ]);
        $operation = $this->collection->handle($project, $request->user(), $advance, $data);

        return to_route('advances.show', [$project, $operation->party_id, 'focus' => $advance])
            ->with('status', $link ? 'Ingreso vinculado. El saldo de la cuenta se mantiene.' : 'Reembolso registrado. El saldo de la cuenta se ha actualizado.');
    }
}
