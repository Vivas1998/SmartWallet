@php
    $plans = $results->values();
    $ready = $plans->where('status', 'ready');
    $date = fn ($iso) => \Carbon\CarbonImmutable::parse($iso)->format('d/m/Y');
    $month = fn ($key) => substr($key, 5, 2).'/'.substr($key, 0, 4);
    $money = function (?int $cents, bool $signed = false) {
        if ($cents === null) return '—';
        $decimal = \App\Support\ScenarioForm::decimal($cents);
        return ($signed && $cents > 0 ? '+' : '').preg_replace('/\d(?=(\d{3})+,)/', '$0.', $decimal).' €';
    };
    $metrics = ['income_cents' => 'Ingresos', 'expense_cents' => 'Gastos', 'savings_cents' => 'Ahorro', 'investment_cents' => 'Inversión',
        'allocation_cents' => 'Apartado extra', 'cash_change_cents' => 'Variación de saldo'];
    $different = $plans->pluck('scenario')->unique(fn ($s) => [$s['start_month'], $s['duration_months'], $s['reference']])->count() > 1;
@endphp
@if($different)
    <p class="simulator__warning">Las fechas, la duración o las referencias difieren. Compara los meses coincidentes. Cada alternativa parte de su propia situación sin cambios.</p>
@endif
<div class="simulator__grid">
    @foreach($results as $id => $result)
        @php
            $scenario = $result['scenario'];
            $base = $scenario['reference'];
            $total = $result['total'];
            $last = \Carbon\CarbonImmutable::parse($scenario['start_month'])->addMonths($scenario['duration_months'] - 1);
        @endphp
        <article class="simulator__panel simulator__plan simulator__series--{{ $loop->iteration }}">
            <div class="simulator__bar">
                <h2 id="scenario-{{ $loop->iteration }}"><span class="simulator__badge">{{ $loop->iteration }}</span> {{ $scenario['name'] }}</h2>
                @if(!$preview)
                    @can('managePersonalPlanning', $project)
                        <a class="text-link" href="{{ route('simulator.edit', [$project, $id]) }}" aria-describedby="scenario-{{ $loop->iteration }}">Editar</a>
                    @endcan
                @endif
            </div>
            <p class="simulator__hint">{{ $month($scenario['start_month']) }} – {{ $last->format('m/Y') }} ·
                @if($base['mode'] === 'manual')
                    Referencia manual
                @else
                    Media del historial de {{ $month($base['from_month']) }} a {{ $month($base['to_month']) }}
                @endif
            </p>
            @if($total)
                <div class="simulator__figures">
                    @foreach(['Ahorro generado' => [$total['projected']['savings_cents'], $total['reference']['savings_cents'], $total['delta']['savings_cents']],
                              'Saldo final' => [$total['balance_cents'], $total['reference_balance_cents'], $total['delta']['cash_change_cents']],
                              'Disponible final' => [$total['available_cents'], $total['reference_balance_cents'], $total['delta']['available_change_cents']]] as $label => [$value, $without, $delta])
                        <div>
                            <span>{{ $label }}</span>
                            <strong @class(['simulator__negative' => $value < 0])>{{ $money($value) }}</strong>
                            @if($value !== null)
                                <span class="simulator__hint">Sin cambios {{ $money($without) }}</span>
                                <b @class(['simulator__negative' => $delta < 0])>{{ $money($delta, true) }}</b>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
            @include('simulator._warnings')
            @foreach($result['loans'] as $loan)
                <div class="simulator__credit">
                    <strong>{{ $loan['name'] }}</strong>
                    @if($loan['kind'] === 'loan')
                        <p>Cuota de {{ $money($loan['instalment_cents']) }} · Intereses del periodo {{ $money($loan['interest_cents']) }}</p>
                    @else
                        <p>Amortizado {{ $money($loan['advanced_cents']) }} · Comisiones {{ $money($loan['fees_cents']) }}</p>
                        <p>Intereses evitados {{ $money($loan['interest_saved_cents']) }} · Ahorro neto {{ $money($loan['net_saved_cents']) }}</p>
                        <p>Pendiente sin cambios {{ $money($loan['reference_remaining_cents']) }}</p>
                    @endif
                    <p>Pendiente al cierre {{ $money($loan['remaining_cents']) }}</p>
                </div>
            @endforeach
            <details class="simulator__details">
                <summary>Referencia y cambios ({{ count($scenario['changes']) }})</summary>
                <p>Saldo de partida · {{ $money($result['opening']['amount_cents']) }}. Incluye los movimientos hasta el {{ $date($result['opening']['through']) }}.</p>
                @if($scenario['start_month'] > now($project->timezone)->addDay()->toDateString())
                    <p>Se usa el saldo conocido hoy. Los meses previos al inicio quedan fuera de la simulación.</p>
                @endif
                @if($result['baseline']['monthly'])
                    <p>{{ $base['mode'] === 'manual' ? 'Importes mensuales' : 'Media mensual de '.$result['baseline']['months'].' meses' }}</p>
                    <dl>
                        @foreach($result['baseline']['monthly'] as $key => $value)
                            <div><dt>{{ $metrics[$key] }}</dt><dd>{{ $money($value) }}</dd></div>
                        @endforeach
                    </dl>
                @endif
                @foreach($scenario['changes'] as $change)
                    <p><strong>{{ $change['name'] }}</strong> · {{ \App\Http\Requests\ScenarioRequest::KINDS[$change['kind']] }} ·
                        {{ $money(($change['direction'] ?? '') === 'decrease' ? -$change['amount_cents'] : $change['amount_cents'], isset($change['direction'])) }}
                        · {{ $date($change['start_on']) }}
                        @if(($change['frequency'] ?? '') === 'monthly')
                            · Cada mes hasta {{ isset($change['end_on']) ? $date($change['end_on']) : 'el final' }}
                        @elseif($change['kind'] === 'loan')
                            · {{ $change['term_months'] }} meses al {{ number_format($change['rate_milli'] / 1000, 3, ',', '') }} % TIN
                        @else
                            · Una vez
                        @endif
                    </p>
                @endforeach
            </details>
        </article>
    @endforeach
</div>
@if($ready->isNotEmpty())
    @include('simulator._timeline')
@endif
