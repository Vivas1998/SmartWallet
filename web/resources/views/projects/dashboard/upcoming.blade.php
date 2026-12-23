@php($payments = $cards['upcoming'])
<x-dashboard-card title="Próximos pagos" icon="calendar" subtitle="Gastos y cuotas · 30 días desde hoy"
                  :href="route('calendar.index', $project)" link="Ver calendario">
    @if ($payments)
        @include('projects.dashboard._payments', ['items' => array_slice($payments, 0, 4)])
        @if (count($payments) > 4)
            @php($more = array_slice($payments, 4))
            <details class="summary-card__more">
                <summary>{{ count($more) === 1 ? '1 pago más' : count($more).' pagos más' }} · {{ $formatMoney(array_sum(array_column($more, 'amount_cents'))) }}</summary>
                @include('projects.dashboard._payments', ['items' => $more])
            </details>
        @endif
        <p class="summary-card__total">Total previsto ({{ count($payments) }}) <strong>{{ $formatMoney(array_sum(array_column($payments, 'amount_cents'))) }}</strong></p>
    @else
        <p class="summary-card__empty">No hay pagos pendientes para los próximos 30 días.</p>
    @endif
</x-dashboard-card>
