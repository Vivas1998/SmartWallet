@php
    $ratio = $spent / $limit;
    $percent = (int) floor(round($ratio * 100, 8));
    $tone = $spent >= $limit ? 'danger' : ($ratio >= .8 ? 'warning' : 'normal');
@endphp
<div class="event-meter event-meter--{{ $tone }}">
    <div class="progress-bar" role="progressbar" aria-label="Consumo de {{ $label }}" aria-valuemin="0" aria-valuemax="100"
         aria-valuenow="{{ min(100, $percent) }}" aria-valuetext="{{ $percent }} % consumido">
        <span class="progress-bar__value" style="width: {{ min(100, $percent) }}%"></span>
    </div>
    <div class="event-meter__caption">
        <span>{{ $percent }} % consumido</span>
        @if($spent > $limit)
            <strong>Exceso de {{ $money($spent - $limit) }}</strong>
        @elseif($spent === $limit)
            <strong>Límite alcanzado</strong>
        @elseif($tone === 'warning')
            <strong>Quedan {{ $money($limit - $spent) }}</strong>
        @endif
    </div>
</div>
