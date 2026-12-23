@php
    $limit = (int) $budget->total_limit_cents;
    $used = $limit > 0 ? $consumedCents / $limit * 100 : null;
    $level = $remainingCents < 0 || $used >= 100 ? 'danger' : ($used >= 80 ? 'warning' : 'normal');
@endphp
<x-dashboard-card title="Presupuesto" icon="wallet" :subtitle="$monthLabel" :href="route('budgets.index', $project)" link="Ver presupuesto">
    <div class="summary-card__budget summary-card__budget--{{ $level }}">
        <div class="summary-card__line">
            <div>
                <span class="summary-card__caption">Disponible</span>
                <strong class="summary-card__amount">{{ $formatMoney($remainingCents) }}</strong>
            </div>
            <strong class="summary-card__badge">
                @if ($used !== null){{ number_format($used, 1, ',', '.') }} % consumido @else Sin límite asignado @endif
            </strong>
        </div>
        <div class="summary-card__track" aria-hidden="true">
            <span style="width: {{ max(0, min(100, $used ?? ($consumedCents > 0 ? 100 : 0))) }}%"></span>
        </div>
        <p class="summary-card__caption">{{ $formatMoney($consumedCents) }} consumidos de {{ $formatMoney($limit) }}</p>
    </div>
</x-dashboard-card>
