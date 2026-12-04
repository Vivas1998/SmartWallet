@extends('layouts.app')

@php
    $pageTitle = ['instalment'=>'Registrar cuota','extra'=>'Amortizar crédito','history'=>'Vincular recibo histórico'][$kind];
@endphp
@section('title', $pageTitle)

@section('content')
    @php
        $money = fn ($cents) => number_format($cents / 100, 2, ',', '.').' €';
        $decimal = fn ($cents) => number_format($cents / 100, 2, ',', '');
        $today = now('Europe/Madrid')->toDateString();
    @endphp
    @include('loans._header')
    <div class="loans">
        @php
            $extra=$kind==='extra';
            $history=$kind==='history';
            $capital=min(request()->integer('capital'),$loan->remaining_cents);
        @endphp
        <p><strong>{{ $loan->name }}</strong> · Capital pendiente {{ $money($loan->remaining_cents) }}</p>
        @if($kind==='instalment')
            <p class="alert alert--info">Cuota del {{ $loan->next_on->format('d/m/Y') }} · {{ $money($next['amount']) }} previstos. Comprueba el recibo. La diferencia entre el importe y los intereses y comisiones reduce la deuda.</p>
        @elseif($extra)
            <p class="alert alert--info">Puedes amortizar una parte o liquidar los {{ $money($loan->remaining_cents) }} pendientes. Añade los intereses y la comisión que indique el banco.</p>
        @else
            <p class="alert alert--info">Elige un gasto que ya esté incluido en el capital amortizado al dar de alta el préstamo. Se ajustará su consumo de presupuesto según la configuración del crédito. El saldo y el plazo se conservan.</p>
        @endif
        @if(!$history)
            <form class="form loan-card" method="post" data-loan-payment data-fee-rate="{{ $loan->fee_milli }}" data-fixed-fee="{{ $loan->fixed_fee_cents }}" data-mode="{{ $loan->budget_mode }}" action="{{ route('loans.pay',[$project,$loan]) }}">
                @csrf
                <input type="hidden" name="kind" value="{{ $kind }}">
                <input type="hidden" name="revision" value="{{ $loan->revision }}">
                <h2>Registrar un nuevo cargo</h2>
                <a class="text-link" href="#vincular">Ya registré el gasto, quiero vincularlo</a>
                <div class="loan-form__grid">
                    <label class="field">Fecha efectiva<input class="field__control" type="date" name="date" required max="{{ $today }}" value="{{ old('date',$extra?$today:min($today,$loan->next_on->toDateString())) }}"></label>
                    <label class="field">Cuenta de pago<select class="field__control" name="account" required>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected(old('account',$loan->financial_account_id)==$account->id)>{{ $account->name }}</option>@endforeach</select></label>
                    <label class="field">{{ $extra?'Capital a amortizar (€)':'Total del recibo (€)' }}<input class="field__control" inputmode="decimal" name="amount" required value="{{ old('amount',$extra?($capital?$decimal($capital):''):$decimal($next['amount'])) }}"></label>
                    @include('loans._costs',['link'=>false])
                </div>
                @if($extra)
                    <button type="button" class="button button--secondary" data-pay-all="{{ $decimal($loan->remaining_cents) }}" hidden>Usar todo el capital pendiente</button>
                    <small>Comisión configurada por operación · {{ $loan->fixed_fee_cents ? $money($loan->fixed_fee_cents) : str_replace('.',',',(string)($loan->fee_milli/1000)).' %' }}. Deja la comisión vacía para calcularla o escribe el importe real.</small>
                @endif
                <output class="alert alert--info" data-payment-preview></output>
                @if($errors->has('duplicate'))<label><input type="checkbox" name="allow_duplicate" value="1"> He comprobado que son operaciones distintas.</label>@endif
                <button class="button button--primary">Confirmar y registrar el cargo</button>
            </form>
        @endif
        <section class="loan-card" id="vincular">
            <h2>Vincular un gasto existente</h2>
            <p>Se conservarán la cuenta, el importe, la fecha, la categoría y las etiquetas del movimiento. Solo se vincula una vez. También puedes elegir recibos de una serie recurrente.</p>
            <form method="get" class="loans__actions" action="{{ route('loans.payment',[$project,$loan]) }}#vincular">
                <input type="hidden" name="kind" value="{{ $kind }}">
                <label class="field">Concepto<input class="field__control" name="q" value="{{ request('q') }}"></label>
                <label class="field">Mes<input class="field__control" type="month" name="month" value="{{ request('month') }}"></label>
                <button class="button button--secondary">Buscar gastos</button>
            </form>
            @if($expenses->isEmpty())
                <p>No hay gastos disponibles para estos filtros. Se excluyen los recibos ya vinculados y los gastos con devoluciones.</p>
            @else
                <form method="post" class="form" action="{{ route('loans.pay',[$project,$loan]) }}">
                    @csrf
                    <input type="hidden" name="kind" value="{{ $kind }}">
                    <input type="hidden" name="revision" value="{{ $loan->revision }}">
                    <label class="field">Gasto ya registrado<select class="field__control" name="movement_id" required>
                        <option value="">Selecciona un gasto</option>
                        @foreach($expenses as $expense)
                            <option value="{{ $expense->id }}" @selected(old('movement_id')==$expense->id)>{{ $expense->occurred_on->format('d/m/Y') }} · {{ $money($expense->amount_cents) }} · {{ $expense->concept }} · {{ $expense->account?->name }}{{ $expense->recurrence_template_id?' · Recurrente':'' }}</option>
                        @endforeach
                    </select></label>
                    <div class="loan-form__grid">@include('loans._costs',['link'=>true])</div>
                    @can('manageLoans',$project)
                        <label><input type="checkbox" name="pause_series" value="1"> Si procede de una serie recurrente, pausar también esa serie para evitar cargos futuros duplicados.</label>
                    @endcan
                    <p>Se descontarán los intereses y la comisión del importe del gasto para obtener el capital devuelto.</p>
                    <button class="button button--primary">Vincular sin repetir el cargo</button>
                </form>
                {{ $expenses->fragment('vincular')->links() }}
            @endif
        </section>
    </div>
@endsection
