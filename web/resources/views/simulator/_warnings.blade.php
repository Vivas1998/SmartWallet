@foreach(collect($result['warnings'])->groupBy(fn ($item) => $item['code'].($item['field'] ?? '')) as $warnings)
    @php($issue = $warnings->first())
    <div class="simulator__warning">
        @switch($issue['code'])
            @case('no_history')
                No hay meses completos con historial para esta referencia. Elige otro intervalo o introduce importes a mano.
                @break
            @case('partial_history')
                La media excluye los meses sin historial, de {{ $month($issue['months'][0]) }} a {{ $month(last($issue['months'])) }}.
                @break
            @case('unknown_opening')
                Falta el saldo de partida. Se muestran los flujos y el ahorro, sin estimar el saldo ni el disponible.
                @break
            @case('loan_unavailable')
                Revisa la amortización. El crédito ya no tiene un calendario de pagos disponible.
                @break
            @case('repayment_in_past')
                Revisa la fecha de amortización del {{ $date($issue['date']) }}. Debe ser posterior o igual al inicio del crédito y al último pago registrado.
                @break
            @case('repayment_limited')
                @foreach($warnings as $limited)
                    <p>El {{ $date($limited['date']) }} solo quedaban {{ $money($limited['applied_cents']) }} de los {{ $money($limited['requested_cents']) }} que querías amortizar.</p>
                @endforeach
                @break
            @default
                {{ match ($issue['code']) {
                    'negative_balance' => 'Saldo negativo',
                    'negative_available' => 'Disponible negativo',
                    default => $metrics[$issue['field']].' por debajo de cero',
                } }} en {{ $warnings->count() === 1 ? 'un mes' : $warnings->count().' meses' }}.
                Primer aviso en {{ $month($issue['month']) }} ({{ $money($issue['amount_cents']) }}).
        @endswitch
    </div>
@endforeach
