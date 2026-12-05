@extends('layouts.app')

@section('title', 'Cuentas de '.$project->name)

@section('content')
    @php($formatMoney = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €')
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Dinero y saldos</p>
            <h1 class="page-heading__title">Cuentas</h1>
            <p class="page-heading__intro">Los saldos se calculan desde su valor inicial y cada operación confirmada.</p>
        </div>
        @can('recordMovements', $project)<a class="button button--primary" href="{{ route('movements.transfer.create', $project) }}">↔ Nueva transferencia</a>@endcan
    </header>

    @include('projects._navigation', ['project' => $project])

    <div class="account-summaries" aria-label="Resumen de cuentas activas">
        <article class="account-summary"><small>Liquidez</small><strong>{{ $formatMoney($summaries['liquidity']) }}</strong><span>Corriente y efectivo</span></article>
        <article class="account-summary account-summary--savings"><small>Ahorro</small><strong>{{ $formatMoney($summaries['savings']) }}</strong><span>Cuentas de ahorro</span></article>
        <article class="account-summary account-summary--investment"><small>Capital aportado</small><strong>{{ $formatMoney($summaries['investment']) }}</strong><span>No es el valor de cartera</span></article>
        <article class="account-summary account-summary--credit"><small>Deuda de tarjetas</small><strong>{{ $formatMoney($summaries['credit']) }}</strong><span>Compra ya contabilizada</span></article>
    </div>

    @if ($canManage)
        <section class="management-panel content-section" aria-labelledby="new-account-title">
            <div class="management-panel__heading"><div><p class="eyebrow">Administración del proyecto</p><h2 class="management-panel__title" id="new-account-title">Añadir cuenta</h2></div><p class="management-panel__intro">El saldo inicial sitúa el punto de partida y no se suma a los ingresos.</p></div>
            <form class="form" action="{{ route('financial-accounts.store', $project) }}" method="post">
                @csrf
                @include('financial-accounts._form', ['today' => $today, 'hasMovements' => false])
                <div class="form-actions"><button class="button button--primary" type="submit">Crear cuenta</button></div>
            </form>
        </section>
    @endif

    <section class="section-heading">
        <div>
            <p class="eyebrow">Activas ({{ $activeAccounts->count() }})</p>
            <h2 class="section-heading__title">Tus cuentas</h2>
        </div>
    </section>
    <div class="account-management-list">
        @forelse ($activeAccounts as $account)
            @include('financial-accounts._card')
        @empty
            <p>No hay cuentas activas en este proyecto.</p>
        @endforelse
    </div>

    @if ($archivedAccounts->isNotEmpty())
        <details class="account-archive content-section">
            <summary class="button button--secondary account-archive__toggle">
                <span class="account-archive__show">Mostrar cuentas archivadas</span>
                <span class="account-archive__hide">Ocultar cuentas archivadas</span>
                ({{ $archivedAccounts->count() }})
            </summary>
            <div class="account-management-list">
                @foreach ($archivedAccounts as $account)
                    @include('financial-accounts._card')
                @endforeach
            </div>
        </details>
    @endif

    <div class="alert alert--info content-section" role="note"><p class="alert__title">Las transferencias no duplican ingresos ni gastos.</p><p>Un pago de tarjeta reduce el banco y la deuda. Una aportación a inversión muestra capital aportado, no rentabilidad ni valor actual.</p></div>
@endsection
