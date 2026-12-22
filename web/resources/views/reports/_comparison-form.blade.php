@php($formRoute = request()->routeIs('reports.spending') ? 'reports.spending' : 'reports.compare')
@php($aligned = in_array($mode, ['partial', 'last_year', 'average_3', 'average_6'], true))
<form class="filter-panel comparison-form" action="{{ route($formRoute, $project) }}" method="get" data-comparison-form>
    @isset($selectedIndex)<input type="hidden" name="focus" value="{{ $selectedIndex }}">@endisset
    <div class="comparison-form__periods">
        <div class="field comparison-form__mode">
            <label class="field__label" for="comparison-mode">Comparación</label>
            <select class="field__control" id="comparison-mode" name="mode" data-comparison-mode>
                @foreach($modes as $key => $name)
                    <option value="{{ $key }}" @selected($mode === $key)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field" data-comparison-for="partial last_year average_3 average_6" @if(! $aligned) hidden @endif>
            <label class="field__label" for="comparison-month">Mes elegido</label>
            <input class="field__control" type="month" id="comparison-month" name="month" min="1900-01" max="{{ $today->format('Y-m') }}" value="{{ $month->format('Y-m') }}" @disabled(! $aligned) required>
        </div>
        <div class="field" data-comparison-for="partial" @if($mode !== 'partial') hidden @endif>
            <label class="field__label" for="comparison-reference">Mes de referencia</label>
            <input class="field__control" type="month" id="comparison-reference" name="reference_month" min="1900-01" max="{{ $today->format('Y-m') }}" value="{{ $referenceMonth->format('Y-m') }}" @disabled($mode !== 'partial') required>
        </div>
        <div class="field comparison-form__day" data-comparison-for="partial last_year average_3 average_6" @if(! $aligned) hidden @endif>
            <label class="field__label" for="comparison-day">Hasta el día</label>
            <input class="field__control" type="number" id="comparison-day" name="day" min="1" max="31" value="{{ $day }}" @disabled(! $aligned) required>
        </div>
        @foreach(['from' => 'Inicio del periodo', 'to' => 'Fin del periodo', 'reference_from' => 'Inicio de referencia', 'reference_to' => 'Fin de referencia'] as $name => $label)
            <div class="field" data-comparison-for="custom" @if($mode !== 'custom') hidden @endif>
                <label class="field__label" for="comparison-{{ $name }}">{{ $label }}</label>
                <input class="field__control" type="date" id="comparison-{{ $name }}" name="{{ $name }}" min="1900-01-01" max="{{ $today->toDateString() }}" value="{{ $customDates[$name] }}" @disabled($mode !== 'custom') required>
            </div>
        @endforeach
        @foreach(['months' => $months, 'years' => $years] as $kind => $values)
            @for($index = 0; $index < 5; $index++)
                <div class="field" data-comparison-for="{{ $kind }}" @if($mode !== $kind) hidden @endif>
                    <label class="field__label" for="{{ $kind }}-{{ $index }}">{{ $index === 0 ? 'Referencia' : 'Periodo '.($index + 1) }} {{ $index > 1 ? '(opcional)' : '' }}</label>
                    <input class="field__control" id="{{ $kind }}-{{ $index }}" name="periods[]" value="{{ $values->get($index) }}"
                        @if($kind === 'months') type="month" min="1900-01" max="2199-12" @else type="number" min="1900" max="2199" @endif
                        @disabled($mode !== $kind) @required($index < 2)>
                </div>
            @endfor
        @endforeach
    </div>
    <div class="comparison-form__actions">
        <details class="comparison-form__filters">
            <summary class="text-link">Filtros del proyecto{{ $sharedFilters ? ' ('.count($sharedFilters).')' : '' }}</summary>
            <div class="filter-panel__grid">@include('reports._filter_fields')</div>
        </details>
        <button class="button button--primary filter-panel__button" type="submit">{{ $formRoute === 'reports.spending' ? 'Analizar gasto' : 'Comparar periodos' }}</button>
    </div>
    @include('reports._filter-chips', ['context' => $periodQuery + (isset($selectedIndex) ? ['focus' => $selectedIndex] : [])])
    <noscript>
        @foreach($modes as $key => $name)
            @if($key !== 'custom')
                <a class="text-link" href="{{ route($formRoute, ['project' => $project, 'mode' => $key, ...$sharedFilters]) }}">{{ $name }}</a>
            @else
                <a class="text-link" href="{{ route($formRoute, ['project' => $project, 'mode' => $key, ...$customDates, ...$sharedFilters]) }}">{{ $name }}</a>
            @endif
        @endforeach
    </noscript>
</form>
