@php
    $goals = $cards['savings'];
@endphp
<x-dashboard-card title="Ahorro" icon="target" subtitle="Objetivos activos" :href="route('savings-goals.index', $project)" link="Ver objetivos">
    @if ($goals->isNotEmpty())
        <ul class="summary-card__list">
            @foreach ($goals->take(3) as $goal)
                @php
                    $saved = (int) $goal->saved_cents;
                    $progress = $goal->target_amount_cents > 0 ? max(0, round(100 * $saved / $goal->target_amount_cents)) : 0;
                @endphp
                <li>
                    <div class="summary-card__line"><strong>{{ $goal->name }}</strong><span>{{ $progress }} %</span></div>
                    <div class="summary-card__track" aria-hidden="true"><span style="width: {{ min(100, $progress) }}%"></span></div>
                    <span class="summary-card__caption">{{ $formatMoney($saved) }} de {{ $formatMoney($goal->target_amount_cents) }}</span>
                </li>
            @endforeach
        </ul>
        @if ($goals->count() > 3)<p class="summary-card__caption">Se muestran 3 de {{ $goals->count() }} objetivos.</p>@endif
    @else
        <p class="summary-card__empty">No hay objetivos de ahorro activos.</p>
    @endif
</x-dashboard-card>
