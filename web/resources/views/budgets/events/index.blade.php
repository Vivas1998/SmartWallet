@extends('layouts.app')

@section('title', 'Eventos y viajes de '.$project->name)

@section('content')
    @php
        $period = [$project, 'month' => $month->format('Y-m')];
        $money = fn ($value) => number_format($value / 100, 2, ',', '.').' €';
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Planificación de gastos</p>
            <h1 class="page-heading__title">Presupuesto</h1>
            <p class="page-heading__intro">Consulta el presupuesto completo de cada evento, aunque dure varios meses.</p>
        </div>
        @if($canManage)
            <a class="button button--primary" href="{{ route('budgets.events.create', $period + ['group' => $group]) }}"><x-nav-icon name="plus"/> Nuevo evento</a>
        @endif
    </header>
    @include('budgets._tabs')

    <div class="event-list__heading">
        <h2 class="section-heading__title">Eventos y viajes</h2>
        <nav class="event-list__groups" aria-label="Estado de los eventos">
            @foreach($labels as $key => $label)
                <a class="event-list__group" href="{{ route('budgets.events.index', $period + ['group' => $key]) }}"
                   @if($key === $group) aria-current="page" @endif>{{ $label }} <span>{{ $counts->get($key, 0) }}</span></a>
            @endforeach
        </nav>
    </div>
    @if($project->isArchived())
        <p class="alert alert--warning">Proyecto archivado. Puedes consultar los eventos en modo de solo lectura.</p>
    @endif
    @if($events->isEmpty())
        <section class="empty-state fund-list__empty">
            <span class="empty-state__icon"><x-nav-icon name="travel"/></span>
            <h3 class="empty-state__title">No hay eventos {{ mb_strtolower($labels[$group]) }}</h3>
            <p class="empty-state__text">
                @if($group === 'active')
                    Aquí verás los viajes y celebraciones que estás preparando o que ya han empezado.
                @elseif($group === 'finished')
                    Los eventos pasan aquí al terminar su último día o cuando se finalizan manualmente.
                @else
                    Los eventos archivados conservan su presupuesto y sus gastos.
                @endif
            </p>
        </section>
    @else
        <div class="fund-list">
            @foreach($events as $event)
                @include('budgets.events._card', ['balance' => $totals->get($event->id)])
            @endforeach
        </div>
    @endif
@endsection
