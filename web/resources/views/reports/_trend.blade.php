@php
    $points = $points->values();
    $values = $points->pluck('values')->flatten();
    $available = $values->contains(fn ($amount) => $amount !== null);
    $scale = new \App\Support\ReportScale([...$values, $goal ?? null]);
    $count = $points->count();
    $center = fn ($index) => round(100 * ($index + .5) / $count, 5);
    $focus = $points->search(fn ($point) => $point['key'] === $selectedMonth);
    $focus = $focus === false ? $count - 1 : $focus;
@endphp
<figure class="report-trend" data-report-trend aria-labelledby="{{ $chartId }}-title">
    <figcaption class="report-trend__caption">
        <strong id="{{ $chartId }}-title">{{ $title }}</strong>
        <a class="text-link" href="#{{ $chartId }}-table">Ver tabla de datos</a>
    </figcaption>
    @if(! $available)
        <p class="report-trend__hint">No hay valores calculables en este periodo. Consulta el detalle de cada mes en la tabla.</p>
    @else
        <div class="report-trend__legend">
            @foreach($series as $index => $label)
                <span><i class="report-trend__swatch report-trend__swatch--{{ $index }}" aria-hidden="true"></i>{{ $label }}</span>
            @endforeach
            @isset($goal)
                <span><i class="report-trend__swatch report-trend__swatch--goal" aria-hidden="true"></i>{{ $goalLabel }}</span>
            @endisset
        </div>
        <div class="report-trend__canvas">
            <div class="report-trend__labels" aria-hidden="true">
                @foreach($scale->ticks() as $tick)
                    <span style="bottom: {{ $scale->position($tick) }}%">{{ $format($tick) }}</span>
                @endforeach
            </div>
            <div class="report-trend__plot" style="--months: {{ $count }}">
                <div class="report-trend__drawing" aria-hidden="true">
                    @foreach($scale->ticks() as $tick)
                        <i class="report-trend__rule" style="bottom: {{ $scale->position($tick) }}%"></i>
                    @endforeach
                    <i class="report-trend__rule report-trend__rule--zero" style="bottom: {{ $scale->position(0) }}%"></i>
                    @isset($goal)
                        <i class="report-trend__rule report-trend__rule--goal" style="bottom: {{ $scale->position($goal) }}%"></i>
                    @endisset
                    <svg class="report-trend__lines" viewBox="0 0 100 100" preserveAspectRatio="none" focusable="false">
                        @foreach($series as $line => $label)
                            @foreach($points as $index => $point)
                                @if($index && isset($point['values'][$line], $points[$index - 1]['values'][$line]))
                                    <line class="report-trend__line report-trend__line--{{ $line }}" vector-effect="non-scaling-stroke"
                                        x1="{{ $center($index - 1) }}" x2="{{ $center($index) }}"
                                        y1="{{ 100 - $scale->position($points[$index - 1]['values'][$line]) }}"
                                        y2="{{ 100 - $scale->position($point['values'][$line]) }}"/>
                                @endif
                            @endforeach
                        @endforeach
                    </svg>
                    @foreach($points as $index => $point)
                        @foreach($point['values'] as $line => $amount)
                            @if($amount !== null)
                                <i class="report-trend__marker report-trend__marker--{{ $line }}"
                                   style="left: {{ $center($index) }}%; bottom: {{ $scale->position($amount) }}%"></i>
                            @endif
                        @endforeach
                        <span class="report-trend__month" style="left: {{ $center($index) }}%">{{ $point['short'] }}</span>
                    @endforeach
                </div>
                <div class="report-trend__picks" data-trend-picks hidden role="group" aria-label="Consultar un mes de la gráfica">
                    @foreach($points as $index => $point)
                        <button type="button" class="report-trend__pick" aria-pressed="{{ $focus === $index ? 'true' : 'false' }}"
                                aria-label="{{ $point['label'] }}" aria-controls="{{ $chartId }}-readout"></button>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="report-trend__footer" data-trend-footer hidden>
            <button type="button" class="report-trend__step" data-trend-prev aria-label="Mes anterior de la gráfica">←</button>
            <div id="{{ $chartId }}-readout" aria-live="polite" aria-atomic="true">
                @foreach($points as $index => $point)
                    <div class="report-trend__readout" data-trend-point @if($index !== $focus) hidden @endif>
                        <a class="text-link" href="{{ $point['url'] }}">{{ $point['label'] }}</a>
                        @foreach($point['values'] as $line => $amount)
                            @if($amount !== null)
                                <span>{{ $series[$line] }} <strong>{{ $format($amount) }}</strong></span>
                            @endif
                        @endforeach
                        @if($point['note'])<small>{{ $point['note'] }}</small>@endif
                    </div>
                @endforeach
            </div>
            <button type="button" class="report-trend__step" data-trend-next aria-label="Mes siguiente de la gráfica">→</button>
        </div>
        <p class="report-trend__hint" data-trend-hint hidden>Elige un mes en la gráfica o usa las flechas. Pulsa el nombre del mes para consultar su detalle.</p>
    @endif
</figure>
