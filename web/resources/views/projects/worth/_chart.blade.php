<div class="worth-plot" data-worth-plot>
    <div class="worth-plot__axis" aria-hidden="true">
        @foreach($chart['ticks'] as $tick)
            <span style="top: {{ $tick['y'] }}%">{{ number_format($tick['value'] / 100, $tick['value'] % 100 ? 2 : 0, ',', '.') }} €</span>
        @endforeach
    </div>
    <a class="worth-plot__canvas" data-worth-canvas href="{{ $detailUrl($selected) }}" aria-label="Ver desglose del {{ $dateLabel($selected) }} · {{ $amount($detail) }}">
        @foreach($chart['ticks'] as $tick)
            <i class="worth-plot__grid" style="top: {{ $tick['y'] }}%"></i>
        @endforeach
        @if($chart['zero'] !== null)
            <i class="worth-plot__grid worth-plot__grid--zero" style="top: {{ $chart['zero'] }}%"></i>
        @endif
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" focusable="false" aria-hidden="true">
            <defs>
                <linearGradient id="worth-fill" x1="0" x2="0" y1="0" y2="1">
                    <stop stop-color="currentColor" stop-opacity=".22"/>
                    <stop offset="1" stop-color="currentColor" stop-opacity=".015"/>
                </linearGradient>
            </defs>
            @foreach($chart['segments'] as $line)
                @if(count($line) > 1)
                    <polygon points="{{ $chart['points'][array_key_first($line)]['x'] }},100 {{ implode(' ', $line) }} {{ $chart['points'][array_key_last($line)]['x'] }},100" fill="url(#worth-fill)"/>
                    <polyline points="{{ implode(' ', $line) }}" fill="none" stroke="currentColor" stroke-width="3" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round"/>
                @endif
            @endforeach
        </svg>
        @foreach($chart['segments'] as $line)
            @foreach($line as $date => $coords)
                @if(count($chart['points']) <= 24 || count($line) === 1 || $date === $selected)
                    <i @class(['worth-plot__dot', 'worth-plot__dot--selected' => $date === $selected])
                        style="left: {{ $chart['points'][$date]['x'] }}%; top: {{ $chart['points'][$date]['y'] }}%"></i>
                @endif
            @endforeach
        @endforeach
        <div class="worth-plot__guide" data-worth-guide hidden><i class="worth-plot__dot worth-plot__dot--selected"></i></div>
        <div class="worth-plot__tip" data-worth-tip aria-hidden="true" hidden></div>
    </a>
    <div class="worth-plot__dates" aria-hidden="true">
        @foreach($timeline as $date => $row)
            @if($loop->first || $loop->last)
                <span>{{ $dateLabel($date) }}</span>
            @elseif($loop->count >= 5 && $loop->index === intdiv($loop->count, 2))
                <span class="worth-plot__middle" style="left: {{ $chart['points'][$date]['x'] }}%">{{ $dateLabel($date) }}</span>
            @endif
        @endforeach
    </div>
</div>
<p class="worth-history__note" data-worth-hint hidden>Selecciona un punto para ver el desglose. Con el teclado, usa las flechas y pulsa Intro.</p>
