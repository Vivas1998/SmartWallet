@extends('layouts.app')
@section('title', 'Simulador')
@section('content')
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Finanzas · Solo tú</p>
            <h1 class="page-heading__title">Simulador</h1>
            <p class="page-heading__intro">Prueba cómo cambiarían tu ahorro y tu saldo sin modificar las cuentas del proyecto.</p>
        </div>
        @can('managePersonalPlanning', $project)
            @if($scenarios->isNotEmpty())
                <a class="button button--primary" href="{{ route('simulator.create', $project) }}">+ Nuevo escenario</a>
            @endif
        @endcan
    </header>
    <div class="simulator">
        @if($scenarios->isEmpty())
            <section class="simulator__panel simulator__welcome">
                <div class="simulator__symbol"><x-nav-icon name="calculator" /></div>
                <h2>¿Qué pasaría si…?</h2>
                <p>Simula una subida de sueldo, una compra o una amortización. Guarda distintas alternativas para comparar hasta tres a la vez.</p>
                @can('managePersonalPlanning', $project)
                    <a class="button button--primary" href="{{ route('simulator.create', $project) }}">+ Nuevo escenario</a>
                @else
                    <p>Este proyecto está archivado. No tienes escenarios guardados.</p>
                @endcan
            </section>
        @else
            <form class="simulator__bar" id="compare" action="{{ route('simulator.compare', $project) }}" data-compare>
                <div>
                    <h2>Mis escenarios</h2>
                    <p class="simulator__hint" aria-live="polite" data-count>Selecciona hasta tres para comparar.</p>
                </div>
                <button class="button button--secondary" type="submit">Comparar</button>
            </form>
            <div class="simulator__grid">
                @foreach($scenarios as $scenario)
                    <article class="simulator__panel simulator__plan">
                        <label class="simulator__choice">
                            <input type="checkbox" name="ids[]" value="{{ $scenario->id }}" form="compare">
                            <span><span class="sr-only">Seleccionar </span><span id="plan-{{ $scenario->id }}">{{ $scenario->name }}</span></span>
                        </label>
                        <div>
                            @php($start = $scenario->start_month->locale('es'))
                            <strong>{{ ucfirst($start->translatedFormat('M Y')) }} – {{ $start->addMonths($scenario->duration_months - 1)->translatedFormat('M Y') }}</strong>
                            <p class="simulator__hint">{{ $scenario->reference['mode'] === 'manual' ? 'Referencia manual' : 'Media del historial' }} · {{ count($scenario->changes) === 1 ? '1 cambio' : count($scenario->changes).' cambios' }}</p>
                        </div>
                        <div class="simulator__actions">
                            <a class="button button--secondary" href="{{ route('simulator.show', [$project, $scenario]) }}" aria-describedby="plan-{{ $scenario->id }}">Ver resultado</a>
                            @can('managePersonalPlanning', $project)
                                <a class="text-link" href="{{ route('simulator.edit', [$project, $scenario]) }}" aria-describedby="plan-{{ $scenario->id }}">Editar</a>
                                <form action="{{ route('simulator.duplicate', [$project, $scenario]) }}" method="POST">
                                    @csrf
                                    <button class="text-link" type="submit" aria-describedby="plan-{{ $scenario->id }}">Duplicar</button>
                                </form>
                                <form action="{{ route('simulator.destroy', [$project, $scenario]) }}" method="POST"
                                      data-confirm="¿Eliminar «{{ $scenario->name }}»?" data-confirm-label="Eliminar escenario"
                                      data-confirm-message="Esta simulación se eliminará definitivamente. Tus cuentas y movimientos se conservarán."
                                      data-confirm-tone="danger">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-link simulator__remove" type="submit" aria-describedby="plan-{{ $scenario->id }}">Eliminar</button>
                                </form>
                            @endcan
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
@endsection
