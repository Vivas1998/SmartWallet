@php
    $zero = $scale->position(0);
    $edge = $scale->position($value);
@endphp
<span class="report-bar report-bar--{{ $tone }}" aria-hidden="true"
      style="--origin: {{ $zero }}%; --offset: {{ min($zero, $edge) }}%; --length: {{ abs($edge - $zero) }}%">
    @if($value !== 0)<span class="report-bar__fill"></span>@endif
    @if($scale->minimum < 0)<span class="report-bar__zero"></span>@endif
</span>
