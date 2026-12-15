@extends('layouts.app')

@section('title', 'Registrar el pago de la diferencia')

@section('content')
    @php
        $party = $contribution->party;
        $returnUrl = route('advances.show', [$project, $party, 'contribution' => $contribution->id]).'#contributions';
        $oldText = fn ($key, $default = '') => is_scalar(old($key)) ? (string) old($key) : $default;
        $dueLabel = number_format($due / 100, 2, ',', '.');
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ $returnUrl }}">← {{ $party->name }}</a>
            <p class="eyebrow">{{ $project->name }} · Adelantos</p>
            <h1 class="page-heading__title">Registrar el pago de la diferencia</h1>
        </div>
    </header>
    <section class="collection" aria-label="Pago de una aportación">
        <div class="collection__summary">
            <div>
                <h2>{{ $contribution->concept }}</h2>
                <span>{{ $party->name }} · {{ $contribution->occurred_on->format('d/m/Y') }} · Aportación de {{ number_format($contribution->amount_cents / 100, 2, ',', '.') }} €</span>
            </div>
            <div class="collection__pending">
                <span>Por pagar</span>
                <strong>{{ $dueLabel }} €</strong>
            </div>
        </div>
        <p class="collection__hint">Registra solo lo que ya hayas pagado. Puedes hacer varios pagos parciales hasta cubrir la diferencia.</p>
        @if ($accounts->isEmpty())
            <p class="advance-empty">Necesitas una cuenta corriente, de ahorro o de efectivo activa para registrar el pago.</p>
            <a class="button button--quiet" href="{{ $returnUrl }}">Volver a la ficha</a>
        @else
            <form class="collection__form" method="post" action="{{ route('advances.payment.store', [$project, $contribution]) }}"
                  data-settlement="pay" data-pending="{{ $due }}" data-start="{{ $contribution->occurred_on->toDateString() }}">
                @csrf
                <input type="hidden" name="request_id" value="{{ $requestId }}">
                <input type="hidden" name="due_cents" value="{{ $due }}">
                <div class="field">
                    <label class="field__label" for="payment-account">Cuenta de origen</label>
                    <select class="field__control" id="payment-account" name="financial_account_id" required>
                        <option value="">Elige la cuenta desde la que pagaste</option>
                        @foreach ($accounts as $account)
                            <option value="{{ $account->id }}" data-start="{{ $account->initial_balance_date->toDateString() }}"
                                    @selected($oldText('financial_account_id') === (string) $account->id)>{{ $account->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="collection__fields">
                    @include('advances._settlement-fields', [
                        'amountLabel' => 'Importe pagado', 'initial' => $dueLabel, 'dateLabel' => 'Fecha del pago',
                        'start' => $contribution->occurred_on->toDateString(), 'concept' => 'Diferencia · '.$contribution->concept,
                    ])
                </div>
                <div aria-live="polite" aria-atomic="true">
                    <p class="expense-advance__warning" id="settlement-warning" hidden></p>
                    <dl class="expense-advance__preview" data-preview>
                        <div><dt>Salida de cuenta</dt><dd data-applied>—</dd></div>
                        <div><dt>Quedará por pagar</dt><dd data-remaining>—</dd></div>
                        <div><dt>Consumo adicional</dt><dd>0,00 €</dd></div>
                    </dl>
                </div>
                <label class="settlement__toggle">
                    <input type="checkbox" class="check__control" name="paid" value="1" required>
                    <strong>Confirmo que este dinero ya ha salido de mi cuenta.</strong>
                </label>
                <div class="collection__actions">
                    <a class="button button--quiet" href="{{ $returnUrl }}">Cancelar</a>
                    <button class="button button--primary" type="submit">Registrar pago</button>
                </div>
            </form>
        @endif
    </section>
@endsection
