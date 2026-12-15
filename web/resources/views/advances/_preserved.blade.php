@if ($preserved->isNotEmpty() || $preserved->hasPages())
    <section aria-labelledby="preserved-payments">
        <h2 class="section-heading__title" id="preserved-payments">Pagos conservados</h2>
        <p class="advance-note">Estas aportaciones se anularon. Los pagos siguen en la cuenta y no consumen presupuesto.</p>
        @foreach ($preserved as $operation)
            <div class="advance-history__payment">
                <div>
                    <a class="text-link" href="{{ route('movements.index', [$project, 'month' => $operation->occurred_on->format('Y-m'), 'movement' => $operation->movement_id]) }}#movement-{{ $operation->movement_id }}">{{ $operation->concept }}</a>
                    <small>{{ $operation->occurred_on->format('d/m/Y') }} · {{ $operation->movement->account->name }} · {{ $operation->contribution->concept }}</small>
                </div>
                <strong>{{ $money($operation->amount_cents) }}</strong>
                @include('advances._review-link')
            </div>
        @endforeach
        @if ($preserved->hasPages())
            <nav class="advance-heading" aria-label="Páginas de pagos conservados">
                @if ($preserved->previousPageUrl())<a class="text-link" href="{{ $preserved->previousPageUrl() }}#preserved-payments">← Anterior</a>@endif
                <span>Página {{ $preserved->currentPage() }}</span>
                @if ($preserved->nextPageUrl())<a class="text-link" href="{{ $preserved->nextPageUrl() }}#preserved-payments">Siguiente →</a>@endif
            </nav>
        @endif
    </section>
@endif
