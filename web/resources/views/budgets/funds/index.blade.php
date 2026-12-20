@extends('layouts.app')

@section('title', 'Fondos de '.$project->name)

@section('content')
    @php
        $period = [$project, 'month' => $month->format('Y-m')];
        $money = fn (int $value) => number_format($value / 100, 2, ',', '.').' €';
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Planificación de gastos</p>
            <h1 class="page-heading__title">Presupuesto</h1>
            <p class="page-heading__intro">Prepara los próximos pagos y consulta cuánto te queda por reservar.</p>
        </div>
        @if($canManage && ! $archived)
            <a class="button button--primary" href="{{ route('budgets.funds.create', $period) }}"><x-nav-icon name="plus"/> Nuevo fondo</a>
        @endif
    </header>
    @include('budgets._tabs')

    @foreach($fundNotices as $notice)
        @include('budgets.funds._notice')
    @endforeach

    <div class="fund-list__heading">
        <h2 class="section-heading__title">{{ $archived ? 'Fondos archivados' : 'Fondos activos' }} <small>({{ $cards->count() }})</small></h2>
        @if($hasArchived)
            <a class="text-link" href="{{ route('budgets.funds.index', $archived ? $period : $period + ['archived' => 1]) }}">
                {{ $archived ? 'Volver a fondos activos' : 'Ver fondos archivados' }}
            </a>
        @endif
    </div>
    @if($project->isArchived())
        <p class="alert alert--warning">Proyecto archivado. Los fondos se conservan en modo de solo lectura.</p>
    @endif
    @if($cards->isEmpty())
        <section class="empty-state fund-list__empty">
            <span class="empty-state__icon"><x-nav-icon name="wallet"/></span>
            <h3 class="empty-state__title">{{ $archived ? 'No hay fondos archivados' : 'Todavía no hay fondos activos' }}</h3>
            @unless($archived)
                <p class="empty-state__text">Para un seguro anual de 480 €, puedes reservar 40 € al mes durante doce meses. La cuenta cambia cuando registras el pago.</p>
            @endunless
        </section>
    @else
        <div class="fund-list">
            @foreach($cards as $card)
                @include('budgets.funds._card', $card)
            @endforeach
        </div>
        @unless($archived)
            <p class="field__hint">Las cuotas se reservan al inicio de cada mes. Abre «Ciclos y reservas» para consultar los pagos y el detalle de cada periodo.@if($canManage) Desde allí puedes reservar o liberar dinero.@endif</p>
        @endunless
    @endif
@endsection
