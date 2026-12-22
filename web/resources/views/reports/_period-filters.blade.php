<form class="filter-panel report-filter" action="{{ route(request()->route()->getName(), $project) }}" method="get">
    <details class="report-filters">
        <summary class="text-link">Periodo y filtros del proyecto{{ $sharedFilters ? ' ('.count($sharedFilters).')' : '' }}</summary>
        <div class="filter-panel__grid">
            <div class="field">
                @isset($context['year'])
                    <label class="field__label" for="report-period">Año</label>
                    <input class="field__control" id="report-period" type="number" name="year" value="{{ $context['year'] }}" min="1900" max="2199" required>
                @else
                    <label class="field__label" for="report-period">Mes</label>
                    <input class="field__control" id="report-period" type="month" name="month" value="{{ $context['month'] }}" min="1900-01" max="2199-12" required>
                @endisset
            </div>
            @include('reports._filter_fields')
            <button class="button button--primary filter-panel__button" type="submit">Aplicar filtros</button>
        </div>
    </details>
    @include('reports._filter-chips')
</form>
