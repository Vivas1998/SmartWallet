@extends('layouts.app')

@section('title', 'Compensar adelanto de '.$advance->party->name)

@section('content')
    @php
        use App\Actions\Advances\CollectAdvance;
        $payment = $advance->movement;
        $returnUrl = route('advances.show', [$project, $advance->party_id, 'focus' => $advance->id]).'#advance-'.$advance->id;
        $formUrl = route('advances.collect', [$project, $advance]);
        $oldText = fn ($key, $default = '') => is_scalar(old($key)) ? (string) old($key) : $default;
        $defaultAccount = $accounts->firstWhere('id', $payment->financial_account_id) ?? $accounts->first();
        $available = $link ? $incomes->isNotEmpty() : $accounts->isNotEmpty();
        $maxAmount = number_format($pending / 100, 2, ',', '.');
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ $returnUrl }}">← {{ $advance->party->name }}</a>
            <p class="eyebrow">{{ $project->name }} · Adelantos</p>
            <h1 class="page-heading__title">Compensar adelanto</h1>
        </div>
    </header>

    <section class="collection" aria-label="Cobro de un adelanto">
        <div class="collection__summary">
            <div>
                <h2>{{ $payment->concept }}</h2>
                <span>{{ $advance->party->name }} · {{ $payment->occurred_on->format('d/m/Y') }} · {{ $payment->account->name }}</span>
            </div>
            <div class="collection__pending">
                <span>Por recuperar</span>
                <strong>{{ $maxAmount }} €</strong>
            </div>
        </div>

        @include('advances._methods', ['mode' => $link ? 'link' : 'receive'])

        @if ($link)
            <p class="collection__hint">Elige un ingreso desde el día del gasto. Se conservarán su fecha, su cuenta y su importe original.</p>
            <form class="collection__search" action="{{ $formUrl }}" method="get" role="search">
                <input type="hidden" name="method" value="link">
                <label for="income-search" class="sr-only">Buscar por concepto</label>
                <input type="search" class="field__control" id="income-search" name="q" value="{{ $search }}" maxlength="180" placeholder="Buscar por concepto">
                <button class="button button--secondary" type="submit">Buscar</button>
                @if ($search !== '')<a class="text-link" href="{{ $formUrl }}?method=link">Limpiar</a>@endif
            </form>
        @else
            <p class="collection__hint">Registra solo el dinero que ya has recibido. Si el abono ya aparece en Movimientos, vincula el ingreso existente.</p>
        @endif

        @if (! $available)
            <p class="advance-empty">{{ $link ? 'No hay ingresos disponibles para esta búsqueda desde el día del pago.' : 'Necesitas una cuenta corriente, de ahorro o de efectivo activa para recibir dinero.' }}</p>
            @if ($link && $incomes->previousPageUrl())<a class="text-link" href="{{ $incomes->previousPageUrl() }}">← Anterior</a>@endif
            <a class="button button--quiet" href="{{ $returnUrl }}">Volver a la ficha</a>
        @else
            <form class="collection__form" method="post" action="{{ route('advances.collect.store', [$project, $advance]) }}"
                  data-collection data-pending="{{ $pending }}" data-start="{{ $payment->occurred_on->toDateString() }}">
                @csrf
                <input type="hidden" name="method" value="{{ $link ? 'link' : 'receive' }}">
                <input type="hidden" name="request_id" value="{{ $requestId }}">
                <input type="hidden" name="advance_key" value="{{ CollectAdvance::targetKey($advance) }}">
                @if ($link)
                    <fieldset class="collection__choices">
                        <legend class="sr-only">Ingresos con importe pendiente de vincular</legend>
                        @foreach ($incomes as $income)
                            @php($remaining = $income->budget_amount_cents ?? $income->amount_cents)
                            <input type="hidden" name="income_keys[{{ $income->id }}]" value="{{ CollectAdvance::movementKey($income) }}">
                            <label class="collection__choice">
                                <input type="radio" name="income_id" value="{{ $income->id }}" required data-available="{{ $remaining }}"
                                       @checked(! $errors->has('income_id') && $oldText('income_id') === (string) $income->id)>
                                <span>
                                    <strong>{{ $income->concept }}</strong>
                                    <small>{{ $income->occurred_on->format('d/m/Y') }} · {{ $income->account->name }}</small>
                                </span>
                                <span class="collection__available">
                                    <strong>{{ number_format($remaining / 100, 2, ',', '.') }} €</strong>
                                    <small>Disponible{{ $remaining < $income->amount_cents ? ' de '.$income->formattedAmount() : '' }}</small>
                                </span>
                            </label>
                        @endforeach
                    </fieldset>
                    @if ($incomes->hasPages())
                        <nav class="collection__pages" aria-label="Páginas de ingresos">
                            @if ($incomes->previousPageUrl())<a class="text-link" href="{{ $incomes->previousPageUrl() }}">← Anterior</a>@endif
                            <span>Página {{ $incomes->currentPage() }}</span>
                            @if ($incomes->nextPageUrl())<a class="text-link" href="{{ $incomes->nextPageUrl() }}">Siguiente →</a>@endif
                        </nav>
                    @endif
                @endif
                <div class="collection__fields">
                    @unless ($link)
                        <div class="field">
                            <label class="field__label" for="collection-account">Cuenta de recepción</label>
                            <select class="field__control" name="financial_account_id" id="collection-account" required>
                                @foreach ($accounts as $account)
                                    <option value="{{ $account->id }}" data-start="{{ $account->initial_balance_date->toDateString() }}"
                                        @selected($oldText('financial_account_id', (string) $defaultAccount->id) === (string) $account->id)>{{ $account->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="collection-date">Fecha del cobro</label>
                            <input class="field__control" id="collection-date" name="occurred_on" type="date" required
                                   min="{{ $payment->occurred_on->toDateString() }}" max="{{ $today }}" value="{{ $oldText('occurred_on', $today) }}">
                        </div>
                        <div class="field">
                            <label class="field__label" for="collection-concept">Concepto</label>
                            <input class="field__control" name="concept" id="collection-concept" required maxlength="180"
                                   value="{{ $oldText('concept', \Illuminate\Support\Str::limit('Reembolso de '.$advance->party->name.' · '.$payment->concept, 180, '')) }}">
                        </div>
                    @endunless
                    <div class="field">
                        <div class="field__label-row">
                            <label class="field__label" for="collection-amount">{{ $link ? 'Importe a vincular' : 'Importe recibido' }}</label>
                            <button class="expense-advance__max" data-collection-max type="button" hidden>Usar máximo</button>
                        </div>
                        <div class="money-field">
                            <input class="field__control money-field__control" id="collection-amount" name="amount" required inputmode="decimal"
                                   value="{{ $oldText('amount', $link ? '' : $maxAmount) }}" placeholder="0,00" aria-describedby="collection-warning">
                            <span class="money-field__suffix">€</span>
                        </div>
                    </div>
                </div>
                <div aria-live="polite" aria-atomic="true">
                    <p class="expense-advance__warning" id="collection-warning" hidden></p>
                    <dl class="expense-advance__preview" data-collection-preview hidden>
                        <div><dt>{{ $link ? 'Importe vinculado' : 'Abono en cuenta' }}</dt><dd data-collected></dd></div>
                        <div><dt>Quedará por recuperar</dt><dd data-remaining></dd></div>
                        <div><dt>Ingreso ordinario</dt><dd data-ordinary></dd></div>
                    </dl>
                </div>
                <p class="collection__hint">{{ $link ? 'El saldo bancario y el presupuesto se mantienen. Solo el importe sin vincular cuenta como ingreso ordinario.' : 'El cobro aumenta el saldo de la cuenta sin cambiar el presupuesto ni los ingresos ordinarios.' }}</p>
                <div class="collection__actions">
                    <a class="button button--quiet" href="{{ $returnUrl }}">Cancelar</a>
                    <button class="button button--primary" type="submit">{{ $link ? 'Vincular ingreso' : 'Registrar reembolso' }}</button>
                </div>
            </form>
        @endif
    </section>
@endsection
