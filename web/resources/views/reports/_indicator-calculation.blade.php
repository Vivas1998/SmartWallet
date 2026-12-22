@php
    $key = $indicator->value;
    $result = $current['values'][$key];
    $detail = fn ($metric, $firstDay, $lastDay) => route('reports.detail', [
        'project' => $project, 'source' => 'indicators', 'origin' => $query, 'metric' => $metric, 'item' => 0, 'mode' => 'custom',
        'from' => $firstDay->toDateString(), 'to' => $lastDay->toDateString(),
        'reference_from' => $firstDay->subMonth()->toDateString(), 'reference_to' => $firstDay->subDay()->toDateString(),
    ]);
@endphp
<section class="indicator-detail" id="calculo" aria-labelledby="calculation-caption calculation-title">
    <div class="section-heading">
        <div>
            <p class="eyebrow" id="calculation-caption">{{ $current['label'] }} · Cómo se calcula</p>
            <h2 class="section-heading__title" id="calculation-title">{{ $indicator->label() }}</h2>
        </div>
        <strong class="indicator-detail__value">{{ $indicator->format($result) }}</strong>
    </div>
    <p>{{ $indicator->description() }}</p>
    @if($selectedTarget)
        <p>{{ $targetText($indicator, $selectedTarget) }} · @include('reports._indicator-status', ['met' => $current['targets'][$key]])</p>
    @endif
    @if(! $current['known'])
        <p class="comparison-note">No hay histórico para calcular este indicador.</p>
    @else
        @if($result === null)
            <p class="comparison-note comparison-note--warning">{{ $indicator->unavailableReason($coverage) }}</p>
        @endif
        @if($key === 'fixed_expense_share' && ! $settings['fixed_category_ids'] && ! $settings['fixed_recurrence_ids'])
            <p class="comparison-note">Aún no has marcado gastos fijos. Puedes elegirlos en «Mis objetivos y preferencias».</p>
        @endif
        <dl class="indicator-detail__values">
            @foreach($sources as $field => $caption)
                <div>
                    <dt>{{ $caption }}</dt>
                    <dd>
                        <a class="report-figure" href="{{ $key === 'budget_used' ? $detail($field, $report['start'], $report['end']) : $link(['source' => $field]).'#operaciones' }}">
                            {{ $field === 'spending_days' ? $report[$field] : $money($report[$field]) }}<span class="sr-only"> · Ver {{ $caption }}</span>
                        </a>
                    </dd>
                </div>
            @endforeach
            @if(in_array($key, ['daily_expense', 'days_without_spending'], true))
                <div><dt>Días transcurridos</dt><dd>{{ $report['end']->day }}</dd></div>
            @elseif($key === 'average_purchase')
                <div><dt>Compras</dt><dd>{{ $report['purchases'] }}</dd></div>
            @elseif($key === 'loan_payment_rate')
                @foreach(['principal_cents' => 'Capital pagado', 'interest_cents' => 'Intereses', 'fee_cents' => 'Comisiones'] as $field => $caption)
                    <div><dt>{{ $caption }}</dt><dd>{{ $money($report[$field]) }}</dd></div>
                @endforeach
            @elseif($key === 'budget_used')
                <div><dt>Gasto propio neto</dt><dd>{{ $money($report['expense_cents']) }}</dd></div>
                <div><dt>Efecto de los fondos</dt><dd>{{ $money($report['funds']['impact_cents']) }}</dd></div>
            @elseif($key === 'months_covered')
                @foreach(['liquid_cents' => 'Saldo líquido', 'reserved_cents' => 'Reservas disponibles', 'free_cents' => 'Dinero libre', 'average_expense_cents' => 'Gasto medio mensual'] as $field => $caption)
                    <div><dt>{{ $caption }}</dt><dd>{{ $money($coverage[$field]) }}</dd></div>
                @endforeach
            @endif
        </dl>
        @if($key === 'months_covered')
            @if($coverage['missing_months'])
                <p class="comparison-note comparison-note--warning">
                    {{ $result !== null ? 'Estimación con ' : 'Datos de ' }}{{ 6 - count($coverage['missing_months']) }} de 6 meses.
                    Sin histórico en {{ implode(', ', array_map($monthText, $coverage['missing_months'])) }}.
                </p>
            @endif
            @if($coverage['free_cents'] < 0)
                <p class="comparison-note comparison-note--warning">El saldo libre presenta un déficit de {{ $money(-$coverage['free_cents']) }}.</p>
            @endif
            <details class="indicator-detail__sources">
                <summary>Ver cuentas, reservas y meses del cálculo</summary>
                <p class="indicators__muted">Se aplica tu selección actual de cuentas a cada cierre. Las reservas se descuentan una vez para todo el proyecto.</p>
                @foreach($coverage['accounts'] as $account)
                    <div class="breakdown__row"><span>{{ $account['name'] }}</span><strong>{{ $money($account['amount']) }}</strong></div>
                @endforeach
                @foreach($coverage['funds'] as $cycle => $fund)
                    <a class="breakdown__row" href="{{ route('budgets.funds.history', [$project, $fund['fund'], 'month' => $active, 'cycle' => $cycle]) }}">
                        <span>Reserva · {{ $fund['name'] }}</span><strong>{{ $money($fund['amount']) }}</strong>
                    </a>
                @endforeach
                <h3>Gasto de los seis meses anteriores</h3>
                @foreach($coverage['months'] as $period => $expense)
                    @if($expense === null)
                        <div class="breakdown__row"><span>{{ $monthText($period) }}</span><span>Sin histórico</span></div>
                    @else
                        @php($start = \Carbon\CarbonImmutable::parse($period.'-01', 'Europe/Madrid'))
                        <a class="breakdown__row" href="{{ $detail('expense_cents', $start, $start->endOfMonth()) }}">
                            <span>{{ $monthText($period) }}</span><strong>{{ $money($expense) }}</strong>
                        </a>
                    @endif
                @endforeach
            </details>
        @endif
        @if($entries)
            <p class="eyebrow">{{ $sources[$source] }} · {{ $current['label'] }}</p>
            @include('reports._detail-entries')
        @endif
    @endif
</section>
