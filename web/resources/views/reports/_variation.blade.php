@php
    $delta = $change['difference_cents'];
    $rate = $change['change_basis_points'];
    $amount = $delta === null ? null : ($delta > 0 ? '+' : '').$money($delta);
    $percentage = $rate === null
        ? 'sin base porcentual'
        : ($rate > 0 ? '+' : '').number_format($rate / 100, $rate % 10 === 0 ? 1 : 2, ',', '.').' %';
@endphp
@if($delta === null)
    Sin histórico para comparar
@elseif(isset($detailUrl))
    <a class="report-figure" href="{{ $detailUrl }}">{{ $amount.' · '.$percentage }}</a>
@else
    {{ $amount.' · '.$percentage }}
@endif
