@extends('layouts.app')
@php
    $title = $saved ? 'Editar escenario' : 'Nuevo escenario';
    $url = $saved ? route('simulator.update', [$project, $saved]) : route('simulator.store', $project);
@endphp
@section('title', $title)
@section('content')
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('simulator.index', $project) }}">← Simulador</a>
            <p class="eyebrow">{{ $project->name }} · Solo tú</p>
            <h1 class="page-heading__title">{{ $title }}</h1>
            <p class="page-heading__intro">Calcula una vista previa sin guardar. Los cambios solo se aplicarán a esta simulación.</p>
        </div>
    </header>
    <form class="simulator" id="scenario" data-scenario action="{{ $url }}" method="POST">
        @csrf
        @if($saved) @method('PUT') @endif
        <section class="simulator__panel">
            <h2>Periodo de la simulación</h2>
            <div class="simulator__fields">
                <label class="field simulator__wide"><span class="field__label">Nombre del escenario</span>
                    <input class="field__control" name="name" maxlength="100" required placeholder="Ej. Cambio de vivienda" value="{{ $form['name'] }}">
                </label>
                <label class="field"><span class="field__label">Mes de inicio</span>
                    <input class="field__control" name="start_month" type="month" required min="1900-01" value="{{ $form['start_month'] }}">
                </label>
                <label class="field"><span class="field__label">Duración en meses</span>
                    <input class="field__control" name="duration_months" type="number" min="1" max="120" required value="{{ $form['duration_months'] }}">
                </label>
            </div>
        </section>
        <section class="simulator__panel">
            <h2>Situación de partida</h2>
            <label class="field"><span class="field__label">Referencia mensual</span>
                <select class="field__control" name="source">
                    @foreach(['recent' => 'Últimos seis meses completos', 'history' => 'Elegir meses del historial', 'manual' => 'Introducir importes a mano'] as $value => $label)
                        <option value="{{ $value }}" @selected($form['source'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div data-source="history" class="simulator__fields">
                @foreach(['from_month' => 'Primer mes', 'to_month' => 'Último mes'] as $key => $label)
                    <label class="field"><span class="field__label">{{ $label }}</span>
                        <input class="field__control" type="month" name="{{ $key }}" min="1900-01" required value="{{ $form[$key] }}">
                    </label>
                @endforeach
            </div>
            <p class="simulator__hint" data-source="recent history">Se usa la media de los meses completos anteriores al inicio y al mes actual. Al guardar se fijan las fechas. Si corriges un movimiento, la media se actualizará al volver a consultar.</p>
            <div data-source="manual" class="simulator__fields">
                @foreach(['income' => 'Ingresos', 'expense' => 'Gastos', 'investment' => 'Inversión', 'other_cash_flow' => 'Otros flujos de efectivo'] as $key => $label)
                    <label class="field"><span class="field__label">{{ $label }} (€)</span>
                        <input class="field__control" name="{{ $key }}" @if($key !== 'other_cash_flow') inputmode="decimal" required @endif value="{{ $form[$key] }}">
                    </label>
                @endforeach
                <p class="simulator__hint simulator__full">Utiliza otros flujos para entradas o salidas que afectan al saldo y no figuran en los otros importes. Usa el signo menos para las salidas.</p>
            </div>
        </section>
        <section class="simulator__panel">
            <div class="simulator__bar">
                <h2>Cambios previstos</h2>
                <span class="simulator__hint" data-period aria-live="polite"></span>
            </div>
            <div data-rows class="simulator__rows">
                @foreach($form['changes'] as $index => $change)
                    @include('simulator._change')
                @endforeach
            </div>
            <p class="simulator__hint" data-empty>Puedes calcular solo la referencia o añadir cambios para ver su efecto.</p>
            <template data-template>@include('simulator._change', ['index' => 0, 'change' => []])</template>
            <div class="simulator__actions">
                <button class="button button--secondary" type="button" data-add>+ Añadir cambio</button>
            </div>
        </section>
        <div class="simulator__actions">
            <button type="submit" class="button button--primary" name="intent" value="preview" formaction="{{ $url }}#resultado">Calcular vista previa</button>
            <button type="submit" class="button button--secondary" name="intent" value="save">Guardar escenario</button>
            <a class="text-link" href="{{ route('simulator.index', $project) }}">Cancelar</a>
        </div>
        @if($results->isNotEmpty())
            <p class="simulator__warning" data-stale hidden role="status">Has cambiado la simulación. Vuelve a calcular para actualizar la vista previa.</p>
            <div class="simulator__rows" id="resultado" tabindex="-1">
                <h2>Vista previa sin guardar</h2>
                @include('simulator._results', ['preview' => true])
            </div>
        @endif
    </form>
@endsection
