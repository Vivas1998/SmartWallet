@php($funds = $cards['funds'])
<x-dashboard-card title="Fondos" icon="folder" subtitle="Ciclos actuales de fondos activos" :href="route('budgets.funds.index', $project)" link="Ver fondos">
    @if ($funds->isNotEmpty())
        <dl class="summary-card__metrics">
            <div class="summary-card__metric"><dt>Disponible</dt><dd><strong>{{ $formatMoney($funds->sum('available')) }}</strong></dd></div>
            <div class="summary-card__metric"><dt>Por reservar</dt><dd><strong>{{ $formatMoney($funds->sum('pending')) }}</strong></dd></div>
        </dl>
        <ul class="summary-card__list">
            @foreach ($funds->take(3) as $fund)
                <li class="summary-card__line"><span>{{ $fund['name'] }}</span><strong>{{ $formatMoney($fund['available']) }}</strong></li>
            @endforeach
        </ul>
        @if ($funds->count() > 3)<p class="summary-card__caption">Se muestran 3 de {{ $funds->count() }} fondos.</p>@endif
    @else
        <p class="summary-card__empty">No hay fondos activos con un ciclo abierto.</p>
    @endif
</x-dashboard-card>
