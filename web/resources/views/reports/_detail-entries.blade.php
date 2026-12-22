<section class="breakdown__entries" aria-labelledby="operations-title" id="{{ $operationsId ?? 'operaciones' }}">
    <h3 id="operations-title">Operaciones por importe</h3>
    <p class="spending__hint">El importe de la derecha indica cuánto aporta cada operación a la cifra elegida. Pulsa una fila para consultar su origen.</p>
    @forelse($entries as $entry)
        @php
            $operation = $entry->operation_id !== null;
            $kind = match (true) {
                $operation => \App\Enums\AdvanceOperationKind::from($entry->kind)->label(),
                $entry->kind === 'loan' => 'Crédito',
                default => \App\Enums\MovementType::from($entry->kind)->label(),
            };
            $target = match (true) {
                (bool) $entry->advance_id => route('advances.show', [$project, $entry->party_id, 'focus' => $entry->advance_id]).'#advance-'.$entry->advance_id,
                (bool) $entry->party_id => route('advances.show', [$project, $entry->party_id, 'contribution' => $entry->operation_id]).'#contributions',
                default => route('movements.index', [$project, 'month' => substr($entry->bank_date, 0, 7), 'movement' => $entry->movement_id]).'#movement-'.$entry->movement_id,
            };
            $shifted = $operation && substr($entry->bank_date, 0, 7) !== substr($entry->event_on, 0, 7);
        @endphp
        <a class="breakdown__row" href="{{ $target }}">
            <span>
                {{ $entry->concept }}
                <small>
                    {{ $kind }} · {{ \Carbon\CarbonImmutable::parse($entry->bank_date)->format('d/m/Y') }}
                    @if($operation)
                        · Ajuste #{{ $entry->operation_id }}
                        @if($shifted) · Imputado a {{ \Carbon\CarbonImmutable::parse($entry->event_on)->format('m/Y') }} @endif
                    @elseif((int) $entry->bank_cents !== abs((int) $entry->amount))
                        · Movimiento original de {{ $money($entry->bank_cents) }}
                    @endif
                </small>
            </span>
            <strong>{{ $money($entry->amount) }} <span aria-hidden="true">→</span></strong>
        </a>
    @empty
        <p class="compact-empty">No hay operaciones para esta selección.</p>
    @endforelse
    @if($entries->hasPages())
        <nav class="breakdown__pages" aria-label="Páginas de operaciones">
            @if($entries->previousPageUrl())<a class="text-link" href="{{ $entries->previousPageUrl() }}#operaciones">← Anterior</a>@endif
            <span>Página {{ $entries->currentPage() }}</span>
            @if($entries->nextPageUrl())<a class="text-link" href="{{ $entries->nextPageUrl() }}#operaciones">Siguiente →</a>@endif
        </nav>
    @endif
</section>
