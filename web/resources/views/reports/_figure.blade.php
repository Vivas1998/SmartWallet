@if($part[$key] !== null)
    <a class="report-figure" href="{{ $detail($key, $side, $scope ?? []) }}">{{ str_ends_with($key, '_hundredths') ? $number($part[$key]) : $money($part[$key]) }}<span class="sr-only"> · {{ match ($key) {
        'net_cents' => 'Gasto neto', 'count_hundredths' => 'Compras', 'weekly_hundredths' => 'Compras por semana',
        'ticket_cents' => 'Importe medio', 'purchase_cents' => 'Importe en compras', 'refund_cents' => 'Devoluciones', default => 'Otros cargos',
    } }} del {{ $side === 'current' ? 'periodo elegido' : 'periodo de referencia' }}</span></a>
@else
    —
@endif
