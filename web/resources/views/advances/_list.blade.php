<ul class="advance-list">
    @foreach ($rows as $row)
        @php($person = $row['party'])
        <li>
            <a class="advance-list__row" href="{{ route('advances.show', [$project, $person]) }}">
                <div class="advance-list__identity">
                    <span class="advance-list__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($person->name, 0, 1)) }}</span>
                    <div>
                        <strong>{{ $person->name }}</strong>
                        <span class="advance-list__caption">
                            @if ($row['count'] === 0)
                                Sin adelantos
                            @else
                                {{ $row['count'] }} {{ $row['count'] === 1 ? 'adelanto' : 'adelantos' }}
                                @if (! $row['pending'] && ! $row['due']) · Al día @endif
                            @endif
                        </span>
                        @if ($row['due'])
                            <span class="advance-list__due">Por pagar {{ $money($row['due']) }}</span>
                        @endif
                    </div>
                </div>
                <div class="advance-list__metric"><span>Adelantado</span><strong>{{ $money($row['advanced']) }}</strong></div>
                <div class="advance-list__metric">
                    <span>Cobrado o compensado</span>
                    <strong>{{ $money($row['collected'] + $row['offset']) }}</strong>
                    @if ($row['assumed'])<small>Asumido {{ $money($row['assumed']) }}</small>@endif
                </div>
                <div class="advance-list__metric advance-list__metric--pending"><span>Por recuperar</span><strong>{{ $money($row['pending']) }}</strong></div>
                <span class="advance-list__link">Ver detalle <span aria-hidden="true">→</span></span>
            </a>
        </li>
    @endforeach
</ul>
