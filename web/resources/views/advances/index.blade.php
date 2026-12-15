@extends('layouts.app')

@section('title', 'Adelantos de '.$project->name)

@section('content')
    @php
        $money = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Finanzas</p>
            <h1 class="page-heading__title">Adelantos</h1>
            <p class="page-heading__intro">Consulta cuánto has pagado por otras personas y qué te queda por recuperar.</p>
        </div>
        @can('viewPrivateDetails', $project)
            <a class="button button--secondary" href="{{ route('advances.history', $project) }}">Historial de adelantos</a>
        @endcan
    </header>
    @if ($project->isArchived())
        <p class="alert alert--warning">Este proyecto está archivado. Puedes consultar los adelantos en modo de solo lectura.</p>
    @endif

    @include('advances._summary')

    <section aria-labelledby="advance-directory">
        <div class="advance-heading">
            <h2 class="section-heading__title" id="advance-directory">Personas y entidades</h2>
            @can('recordMovements', $project)
                <button type="button" class="button button--primary" aria-controls="advance-editor" data-advance-toggle hidden>
                    <x-nav-icon name="plus"/> Añadir persona o entidad
                </button>
            @endcan
        </div>
        @can('recordMovements', $project)
            @include('advances._editor')
        @endcan
        @if ($active->isNotEmpty())
            @include('advances._list', ['rows' => $active])
        @else
            <p class="advance-empty">{{ $archived->isEmpty()
                ? 'Todavía no hay personas ni entidades en este proyecto.'
                : 'Todas las personas y entidades están archivadas.' }}</p>
        @endif
        @if ($archived->isNotEmpty())
            <details class="advance-archive" @if ($archived->sum('pending') || $archived->sum('due')) open @endif>
                <summary>Personas y entidades archivadas ({{ $archived->count() }})</summary>
                <p>Los importes anteriores siguen incluidos en el resumen del proyecto.</p>
                @include('advances._list', ['rows' => $archived])
            </details>
        @endif
    </section>
@endsection
