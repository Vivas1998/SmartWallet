@php
    $flow = $report['advances'];
    $annual = isset($report['months']);
    $closure = $closure ?? false;
    $linkedReceipts = $report['received_cash_cents'] - $report['income_cents'] - $report['refund_cents'] - $report['funding_cents'];
    $cash = fn (int $value) => number_format($value / 100, 2, ',', '.').' €';
@endphp
@if (array_sum($flow) || $linkedReceipts > 0)
    <section class="advance-report" aria-labelledby="advance-report-title">
        <div class="advance-report__heading">
            <div>
                <p class="eyebrow">{{ $report['label'] }}</p>
                <h2 class="section-heading__title" id="advance-report-title">Adelantos y compensaciones</h2>
            </div>
            @if ($closure)
                <a class="text-link" href="{{ route('reports.monthly', [$project, 'month' => $report['key']]) }}#advance-report-title">Ver detalle del mes</a>
            @else
                <a class="text-link" href="{{ route('advances.index', $project) }}">Ver fichas actuales</a>
            @endif
        </div>
        <div class="advance-report__balance">
            <div class="advance-report__pending">
                <span>Por recuperar al cierre</span>
                <strong>{{ $cash($flow['closing']) }}</strong>
                <small>Al inicio · {{ $cash($flow['opening']) }}</small>
            </div>
            <dl class="advance-report__breakdown">
                @foreach (['advanced' => 'Adelantado', 'collected' => 'Recuperado en cuenta', 'offset' => 'Compensado', 'assumed' => 'Asumido como gasto'] as $key => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ $cash($flow[$key]) }}</dd></div>
                @endforeach
            </dl>
        </div>
        <dl class="advance-report__cash">
            <div><dt>Pagos reales</dt><dd>{{ $cash($report['paid_cents']) }}</dd></div>
            <div><dt>Cobros y devoluciones</dt><dd>{{ $cash($report['received_cash_cents']) }}</dd></div>
            <div><dt>Gasto personal neto</dt><dd>{{ $cash($report['expense_cents']) }}</dd></div>
        </dl>
        <p class="advance-report__note">Los pagos y cobros incluyen los importes completos de los movimientos, salvo transferencias e inversiones.
            @if ($flow['charged'])
                El gasto incluye <strong>{{ $cash($flow['charged']) }}</strong> de aportaciones, gastos asumidos o reembolsos entre proyectos imputados a este periodo.
            @endif
            @if ($flow['difference_paid'])
                De los pagos reales, <strong>{{ $cash($flow['difference_paid']) }}</strong> cubren diferencias de aportaciones sin consumir más presupuesto.
            @endif
            @if ($linkedReceipts !== $flow['collected'])
                Los cobros seleccionados incluyen <strong>{{ $cash($linkedReceipts) }}</strong> vinculados a adelantos. El importe recuperado de arriba sigue los filtros del gasto original.
            @endif
        </p>
        @if (! empty($sharedFilters))
            <p class="advance-report__note">El pendiente sigue los filtros del gasto original. El presupuesto usa la categoría elegida y el autor de la imputación. Las imputaciones internas quedan fuera al filtrar por cuenta o etiqueta.</p>
        @endif
        @if ($annual)
            <details class="advance-report__details">
                <summary>Pendiente al cierre de cada mes</summary>
                <div class="advance-report__months">
                    @foreach ($report['months']->where('planned', false) as $row)
                        <a href="{{ route('reports.monthly', [$project, 'month' => $row['key'], ...$sharedFilters]) }}#advance-report-title">
                            <span>{{ $row['label'] }}</span><strong>{{ $cash($row['advances']['closing']) }}</strong>
                        </a>
                    @endforeach
                </div>
            </details>
        @endif
        @if (isset($advanceDetails) && ($advanceDetails->isNotEmpty() || $advanceDetails->hasPages()))
            <details class="advance-report__details" id="advance-entries" @if (request()->filled('adelantos')) open @endif>
                <summary>Ver operaciones e imputaciones</summary>
                <p class="advance-report__note">Las filas de presupuesto indican el mes de consumo. Ni estas filas ni los pagos de diferencias reducen el pendiente de recuperar.</p>
                @include('reports._advance-list', ['events' => $advanceDetails, 'anchor' => 'advance-entries'])
            </details>
        @endif
    </section>
@endif
