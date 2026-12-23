@php($totals = $cards['advances'])
<x-dashboard-card title="Adelantos" icon="advances" subtitle="Saldos pendientes" :href="route('advances.index', $project)" link="Ver adelantos">
    <dl class="summary-card__metrics">
        <div class="summary-card__metric">
            <dt>Por recuperar</dt><dd><strong>{{ $formatMoney($totals['pending']) }}</strong></dd>
        </div>
        <div class="summary-card__metric">
            <dt>Por aportar</dt><dd><strong>{{ $formatMoney($totals['due']) }}</strong></dd>
        </div>
    </dl>
</x-dashboard-card>
