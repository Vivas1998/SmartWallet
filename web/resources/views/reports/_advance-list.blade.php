<ul class="advance-events">
    @foreach ($events as $event)
        @php
            $charge = $event->event_kind === 'charged';
            $label = match ($event->event_kind) {
                'advanced' => 'Adelanto',
                'charged' => 'Presupuesto',
                default => \App\Enums\AdvanceOperationKind::from($event->event_kind)->label(),
            };
            $target = $event->advance_id
                ? route('advances.show', [$project, $event->party_id, 'focus' => $event->advance_id]).'#advance-'.$event->advance_id
                : route('advances.show', [$project, $event->party_id, 'contribution' => $event->operation_id]).'#contributions';
        @endphp
        <li>
            <a class="advance-events__row" href="{{ $target }}">
                <span>
                    <small>{{ \Carbon\CarbonImmutable::parse($event->event_on)->format($charge ? 'm/Y' : 'd/m/Y') }} · {{ $label }} · {{ $event->party_name }}</small>
                    <span>{{ $event->concept }}</span>
                </span>
                <strong>{{ number_format($event->amount / 100, 2, ',', '.') }} € <span aria-hidden="true">→</span></strong>
            </a>
        </li>
    @endforeach
</ul>
@if ($events->hasPages())
    <nav class="advance-heading" aria-label="Páginas de operaciones de adelantos">
        @if ($events->previousPageUrl())<a class="text-link" href="{{ $events->previousPageUrl() }}#{{ $anchor }}">← Anterior</a>@endif
        <span>Página {{ $events->currentPage() }}</span>
        @if ($events->nextPageUrl())<a class="text-link" href="{{ $events->nextPageUrl() }}#{{ $anchor }}">Siguiente →</a>@endif
    </nav>
@endif
