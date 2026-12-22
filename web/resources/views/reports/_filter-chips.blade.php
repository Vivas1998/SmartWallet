@if($sharedFilters)
    @php
        $options = [
            'account' => ['Cuenta', $accounts], 'category' => ['Categoría', $categories],
            'member' => ['Miembro', $members], 'tag' => ['Etiqueta', $tags],
            'fund' => ['Fondo', $budgetFunds], 'event' => ['Evento', $budgetEvents],
        ];
        $clear = array_diff_key($context, $sharedFilters);
        $filteredUrl = fn ($remaining) => route(request()->route()->getName(), ['project' => $project, ...$clear, ...$remaining]);
    @endphp
    <nav class="report-filters__chips" aria-label="Filtros activos">
        @foreach($sharedFilters as $key => $id)
            @php($name = $options[$key][0].' · '.$options[$key][1]->firstWhere('id', $id)?->name)
            <a class="report-filters__chip" aria-label="Quitar {{ $name }}" href="{{ $filteredUrl(array_diff_key($sharedFilters, [$key => true])) }}">
                {{ $name }} <span aria-hidden="true">×</span>
            </a>
        @endforeach
        @if(count($sharedFilters) > 1)
            <a class="text-link" href="{{ $filteredUrl([]) }}">Quitar todos los filtros</a>
        @endif
    </nav>
@endif
