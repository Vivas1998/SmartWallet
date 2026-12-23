@extends('layouts.app')
@section('title', 'Resultado de la simulación')
@section('content')
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('simulator.index', $project) }}">← Simulador</a>
            <p class="eyebrow">{{ $project->name }} · Solo tú</p>
            <h1 class="page-heading__title">{{ $results->count() > 1 ? 'Comparar escenarios' : 'Resultado de la simulación' }}</h1>
            <p class="page-heading__intro">Proyección orientativa con los datos actuales del proyecto. Las cuentas reales se mantienen intactas.</p>
        </div>
        @can('managePersonalPlanning', $project)
            @if($results->count() === 1)
                <form action="{{ route('simulator.duplicate', [$project, $results->keys()->first()]) }}" method="POST">
                    @csrf
                    <button class="button button--secondary" type="submit">Duplicar escenario</button>
                </form>
            @endif
        @endcan
    </header>
    <div class="simulator">
        @include('simulator._results', ['preview' => false])
    </div>
@endsection
