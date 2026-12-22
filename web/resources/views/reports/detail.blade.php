@extends('layouts.app')

@section('title', 'Detalle de '.$title.' · '.$project->name)

@section('content')
    @inject('explainer', 'App\Actions\Reports\Statistics\ExplainSpending')
    @php
        $money = fn ($value) => number_format($value / 100, 2, ',', '.').' €';
        $number = fn ($value) => number_format($value / 100, $value % 100 ? 2 : 0, ',', '.');
        $dates = fn ($report) => $report['start']->format('d/m/Y').' – '.$report['end']->format('d/m/Y');
        $back = match ($source) {
            'spending' => 'Análisis del gasto',
            'indicators' => 'Indicadores',
            default => 'Comparar',
        };
        $backUrl = route('reports.'.$source, ['project' => $project, ...$backQuery]).($source === 'indicators' ? '#calculo' : '');
        $switch = fn ($item, $month = null) => route('reports.detail', ['project' => $project, ...$query, 'item' => $item, 'sample' => $month]);
        $explanation = match ($metric) {
            'expense_cents' => 'Compras y otros cargos menos devoluciones.',
            'other_cents' => 'Incluye la parte imputable de los créditos y los cargos de adelantos.',
            'refund_cents' => 'Las devoluciones se restan del gasto en la fecha en que se reciben.',
            'income_cents' => 'Solo cuenta la parte del cobro que se considera ingreso propio.',
            'balance_cents' => 'Ingresos menos gasto neto. Las devoluciones aumentan el balance.',
            'investment_contribution_cents' => 'Aportaciones a cuentas de inversión externa.',
            'budget_cents' => 'Se incluye el límite completo de cada mes, incluso en los intervalos parciales.',
            'consumed_cents' => 'Gasto neto más el efecto de las reservas, liberaciones, pagos cubiertos y reposiciones de fondos.',
            'remaining_cents' => 'Límites aplicables menos consumo. En el balance anual solo se usan los meses iniciados.',
            default => 'Cada compra cuenta una vez por la parte propia del pago.',
        };
    @endphp
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ $backUrl }}">← Volver a {{ $back }}</a>
            <p class="eyebrow">Detalle del informe · {{ $project->name }}</p>
            <h1 class="page-heading__title">{{ $title }}@if($scope) · {{ $scope }}@endif</h1>
            <p class="page-heading__intro">{{ $explanation }}</p>
        </div>
    </header>
    <section class="breakdown" aria-label="Desglose del importe">
        <nav class="breakdown__periods" aria-label="Ver operaciones por periodo">
            @foreach($items as $position => $option)
                @if($values[$position] !== null || ($stat === 'ticket_cents' && $option['known'] && ! $option['planned']))
                    <a class="breakdown__period" href="{{ $switch($position) }}" @if($index === $position) aria-current="page" @endif>
                        <small>{{ $option['reference'] ? 'Referencia' : $option['label'] }}</small>
                        <strong>{{ $values[$position] === null ? '—' : (str_ends_with($stat, '_hundredths') ? $number($values[$position]) : $money($values[$position])) }}</strong>
                        <span>{{ isset($option['start']) ? $dates($option) : $option['label'] }}</span>
                    </a>
                @endif
            @endforeach
        </nav>
        @if($change && $change['change']['difference_cents'] !== null && ($scope || $metric === 'expense_cents'))
            <p class="breakdown__note">
                <strong>{{ $explainer->headline($change) }}</strong>
                {{ $explainer->describe($change) }}
            </p>
        @endif
        @if($average)
            <div class="breakdown__average">
                <p>{{ $purchases ? 'Importe mensual en compras' : 'Media de los meses con histórico' }} · {{ $money($sampleValues->sum()) }} ÷ {{ $sources->count() }} = <strong>{{ $money($purchases['purchase_cents'] ?? $values[$index]) }}</strong></p>
                <nav class="spending__choices" aria-label="Elegir un mes de la media">
                    @foreach($sources as $key => $month)
                        <a class="button button--small {{ $key === $sample ? 'button--primary' : 'button--secondary' }}"
                           href="{{ $switch($index, $key) }}" @if($key === $sample) aria-current="true" @endif>
                            {{ $month['label'] }} · {{ $money($sampleValues[$key]) }}
                        </a>
                    @endforeach
                </nav>
            </div>
        @endif
        @if($purchases)
            <p class="breakdown__note">
                @if($purchases['total_purchases'])
                    Importe medio por compra · {{ $money($purchases['total_purchase_cents']) }} ÷ {{ $purchases['total_purchases'] }} = <strong>{{ $money($purchases['ticket_cents']) }}</strong>.
                @else
                    Sin compras para calcular el importe medio.
                @endif
                @if($average) Media mensual de compras · {{ $number($purchases['count_hundredths']) }}. @endif
                Frecuencia semanal · {{ $purchases['total_purchases'] }} × 7 ÷ {{ $purchases['days'] }} días = <strong>{{ $number($purchases['weekly_hundredths']) }}</strong>.
            </p>
        @endif
        <div class="breakdown__heading">
            <h2 class="section-heading__title">{{ $dates($period) }}</h2>
            <strong>{{ $money($sampleValues[$sample]) }}</strong>
        </div>
        @if($limits)
            <details class="breakdown__adjustments" @if(! $entries) open @endif>
                <summary>Límites mensuales · {{ $money(array_sum($limits)) }}</summary>
                @foreach($limits as $month => $limit)
                    <a class="breakdown__row" href="{{ route('reports.monthly', [$project, 'month' => $month]) }}">
                        <span>{{ substr($month, 5) }}/{{ substr($month, 0, 4) }} · Presupuesto</span><strong>{{ $money($limit) }}</strong>
                    </a>
                @endforeach
            </details>
        @elseif(! $entries)
            <p class="compact-empty">No hay límites aplicables al periodo.</p>
        @endif
        @if($adjustments->isNotEmpty())
            <details class="breakdown__adjustments" open>
                <summary>Ajustes de fondos · {{ $money($adjustments->sum('amount')) }}</summary>
                @foreach($adjustments as $adjustment)
                    <a class="breakdown__row" href="{{ route('budgets.funds.history', [$project, $adjustment['fund'], 'month' => $adjustment['period'], 'cycle' => $adjustment['cycle']]) }}">
                        <span>{{ $adjustment['name'] }}<small>{{ $adjustment['period'] }} · {{ match ($adjustment['effect']) {
                            'covered_cents' => 'Pago cubierto', 'released_cents' => 'Liberación', 'replenished_cents' => 'Reposición', default => 'Reserva',
                        } }}</small></span><strong>{{ $money($adjustment['amount']) }}</strong>
                    </a>
                @endforeach
            </details>
        @endif
        @if($entries)
            @include('reports._detail-entries')
        @endif
    </section>
@endsection
