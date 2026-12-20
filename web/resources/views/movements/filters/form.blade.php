@extends('layouts.app')

@section('title', $item ? 'Editar filtro' : 'Guardar filtro')

@section('content')
    @php
        if (session()->hasOldInput('period')) {
            $values = old();
        }
        $hasCustomFilters = !empty($values['custom_filters']) || isset($issues['custom_filters']);
        $period = $values['period'] ?? 'this_month';
        $month = $values['month'] ?? now('Europe/Madrid')->format('Y-m');
    @endphp
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('movements.index', $project) }}#mis-filtros">← Movimientos</a>
            <p class="eyebrow">{{ $project->name }} · Mis filtros</p>
            <h1 class="page-heading__title">{{ $item ? 'Editar filtro' : 'Guardar filtro' }}</h1>
            <p class="page-heading__intro">Solo tú podrás usar esta búsqueda en el proyecto. Al guardarla verás los movimientos que coincidan.</p>
        </div>
    </header>

    @if ($issues)
        @php
            $labels = [
                'member' => 'el miembro', 'account' => 'la cuenta', 'category' => 'la categoría', 'tag' => 'la etiqueta',
                'fund' => 'el fondo', 'event' => 'el evento',
                'advance_party' => 'la persona o entidad', 'advance_state' => 'el estado del gasto', 'custom_filters' => 'la información adicional',
            ];
            $affected = collect(array_keys($issues))->map(fn ($key) => $labels[explode('.', $key)[0]] ?? 'criterios de búsqueda')->unique();
        @endphp
        <p class="alert alert--warning" role="alert">
            No se ha aplicado el filtro. Revisa {{ $affected->join(', ', ' y ') }}.
            Los criterios que ya no están disponibles quedan en blanco. Elige un sustituto o confirma el cambio al guardar.
        </p>
    @endif
    <form class="filter-panel filter-editor" method="post" data-filter-editor
          action="{{ $item ? route('movements.filters.update', [$project, $item->id]) : route('movements.filters.store', $project) }}">
        @csrf
        @if ($item)
            @method('PUT')
            <input type="hidden" name="revision" value="{{ old('revision', $item->revision) }}">
        @endif
        <div class="filter-editor__header">
            <label class="field">
                <span class="field__label">Nombre del filtro</span>
                <input class="field__control" name="name" maxlength="120" required
                       value="{{ old('name', $item?->name) }}" placeholder="Ej. Compras del mes">
            </label>
            <label class="field">
                <span class="field__label">Periodo</span>
                <select class="field__control" name="period" aria-describedby="filter-period-help">
                    @foreach ($periods as $key => $label)
                        <option value="{{ $key }}" data-preview="{{ $previews[$key] ?? '' }}" @selected($period === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field" data-period="fixed_month">
                <span class="field__label">Mes fijo</span>
                <input class="field__control" type="month" name="month" value="{{ $month }}">
            </label>
            <label class="field" data-period="range">
                <span class="field__label">Desde</span>
                <input class="field__control" type="date" name="from" value="{{ $values['from'] ?? '' }}">
            </label>
            <label class="field" data-period="range">
                <span class="field__label">Hasta</span>
                <input class="field__control" type="date" name="to" value="{{ $values['to'] ?? '' }}">
            </label>
        </div>
        <p class="filter-editor__hint" id="filter-period-help" aria-live="polite">
            <strong data-period-preview></strong>
            <span data-period-help>Los periodos relativos se recalculan al abrir el filtro según la hora de Madrid.</span>
        </p>

        @include('movements.filters.fields', ['editing' => true])

        <div class="filter-panel__footer">
            <a class="text-link" href="{{ route('movements.index', $project) }}#mis-filtros">Cancelar</a>
            <div class="button-group">
                @if ($item)
                    <button class="button button--primary" type="submit" name="intent" value="update">Actualizar filtro</button>
                    <button class="button button--secondary" type="submit" name="intent" value="copy">Guardar con otro nombre</button>
                @else
                    <button class="button button--primary" type="submit">Guardar y aplicar</button>
                @endif
            </div>
        </div>
    </form>
@endsection
