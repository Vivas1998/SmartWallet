<details class="saved-filters" id="mis-filtros">
    <summary class="saved-filters__heading">Mis filtros <span class="movement-tools__count">{{ $savedFilters->count() }}</span></summary>
    @if ($savedFilters->isEmpty())
        <p class="saved-filters__hint">
            @can('manageMovementFilters', $project)
                Elige los criterios y pulsa «Guardar filtro» para repetir la búsqueda. Solo tú verás tus filtros en este proyecto.
            @else
                No tienes filtros guardados en este proyecto.
            @endcan
        </p>
    @else
        <p class="saved-filters__hint">Solo tú ves estos filtros. Los cambios que hagas en la consulta no modifican el original.</p>
        <ul class="saved-filters__list">
            @foreach ($savedFilters as $saved)
                @php($period = $saved->payload['period'])
                <li class="saved-filters__row">
                    <div class="saved-filters__info">
                        <strong>{{ $saved->name }}</strong>
                        <span>
                            @if ($period === 'fixed_month')
                                {{ \Carbon\CarbonImmutable::parse($saved->payload['month'].'-01')->format('m/Y') }}
                            @elseif ($period === 'range')
                                {{ \Carbon\CarbonImmutable::parse($saved->payload['from'])->format('d/m/Y') }} — {{ \Carbon\CarbonImmutable::parse($saved->payload['to'])->format('d/m/Y') }}
                            @else
                                {{ $periods[$period] }}
                            @endif
                        </span>
                    </div>
                    <div class="saved-filters__actions">
                        <a class="button button--secondary button--small" href="{{ route('movements.filters.apply', [$project, $saved->id]) }}">Aplicar<span class="sr-only"> {{ $saved->name }}</span></a>
                        @can('manageMovementFilters', $project)
                            <a class="text-link" href="{{ route('movements.filters.edit', [$project, $saved->id]) }}">Editar<span class="sr-only"> {{ $saved->name }}</span></a>
                            <form method="post" action="{{ route('movements.filters.destroy', [$project, $saved->id]) }}"
                                  data-confirm="¿Eliminar «{{ $saved->name }}»?" data-confirm-label="Eliminar filtro" data-confirm-tone="danger"
                                  data-confirm-message="Solo se eliminará tu filtro guardado. Se conservarán todos los movimientos.">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="revision" value="{{ $saved->revision }}">
                                <button type="submit" class="link-button link-button--danger">Eliminar<span class="sr-only"> {{ $saved->name }}</span></button>
                            </form>
                        @endcan
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</details>
