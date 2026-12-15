@php
    $resolved = $summary['advanced'] - $summary['pending'];
    $percent = $summary['advanced'] ? (int) round($resolved * 100 / $summary['advanced']) : 0;
    if ($summary['pending'] > 0) {
        $percent = min(99, $percent);
    }
@endphp
<section class="advance-summary" aria-label="Resumen de adelantos">
    <div class="advance-summary__balance">
        @if ($summary['advanced'] > 0)
            <div class="advance-summary__ring" aria-label="{{ $percent }} % de lo adelantado ya está resuelto" role="img">
                <svg viewBox="0 0 100 100" aria-hidden="true">
                    <circle cx="50" cy="50" r="44" />
                    <circle cx="50" cy="50" r="44" pathLength="100" stroke-dasharray="{{ $percent }} 100" />
                </svg>
                <span aria-hidden="true">{{ $percent }} %<small>Resuelto</small></span>
            </div>
        @else
            <div class="advance-summary__symbol"><x-nav-icon name="advances"/></div>
        @endif
        <div>
            <h2 class="advance-summary__label">Por recuperar</h2>
            <strong class="advance-summary__amount">{{ $money($summary['pending']) }}</strong>
            <span class="advance-summary__caption">{{ $summary['count'] }} {{ $summary['count'] === 1 ? 'adelanto' : 'adelantos' }} · Todos los meses</span>
        </div>
    </div>
    <dl class="advance-summary__breakdown">
        @foreach (['advanced' => 'Adelantado', 'collected' => 'Cobrado', 'offset' => 'Compensado', 'assumed' => 'Asumido como gasto'] as $key => $label)
            <div class="advance-summary__metric advance-summary__metric--{{ $key }}">
                <dt>{{ $label }}</dt>
                <dd>{{ $money($summary[$key]) }}</dd>
            </div>
        @endforeach
    </dl>
</section>
@if ($summary['due'] > 0)
    <p class="alert alert--warning"><strong>Por pagar en aportaciones · {{ $money($summary['due']) }}</strong><br>
        Es la diferencia que aún falta por aportar. Se calcula por separado del dinero que te deben.</p>
@endif
