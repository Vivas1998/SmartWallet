@if ($contributions->isNotEmpty() || $selected || $contributions->currentPage() > 1)
    <section aria-labelledby="contributions">
        <div class="advance-heading">
            <h2 class="section-heading__title" id="contributions">Aportaciones</h2>
            @if ($selected)
                <a class="text-link" href="{{ route('advances.show', [$project, $party]) }}#contributions">Ver todas las aportaciones</a>
            @endif
        </div>
        @forelse ($contributions as $contribution)
            @php
                $applied = (int) $contribution->allocations->sum('amount_cents');
                $paid = (int) $contribution->payments->sum('amount_cents');
                $due = $contribution->amount_cents - $applied - $paid;
            @endphp
            <details class="advance-payment" @if ($selected === $contribution->id || $due) open @endif>
                <summary>
                    <span class="advance-payment__concept">
                        <strong>{{ $contribution->concept }}</strong>
                        <small>{{ $contribution->occurred_on->format('d/m/Y') }} · Aportación {{ $money($contribution->amount_cents) }}</small>
                    </span>
                    <span @class(['badge', 'badge--success' => ! $due, 'badge--warning' => $due])>{{ $due ? 'Pago pendiente' : 'Saldada' }}</span>
                    <span class="advance-payment__pending">Por pagar <strong>{{ $money($due) }}</strong></span>
                    <x-nav-icon name="down"/>
                </summary>
                <div class="advance-payment__body">
                    <div class="advance-payment__actions">
                        <span>Compensado <strong>{{ $money($applied) }}</strong> · Pagado en cuenta <strong>{{ $money($paid) }}</strong></span>
                        @can('recordMovements', $project)
                            @if ($due && ! $party->archived_at)
                                <a class="button button--primary button--small" href="{{ route('advances.payment', [$project, $contribution]) }}">Registrar el pago de la diferencia</a>
                            @endif
                        @endcan
                    </div>
                    @if ($contribution->budget_month)
                        @include('advances._imputation', ['operation' => $contribution])
                    @else
                        <p>Esta aportación no consume presupuesto.</p>
                    @endif
                    @include('advances._review-link', ['operation' => $contribution])
                    <ul>
                        @foreach ($contribution->allocations as $part)
                            <li>
                                <a class="text-link" href="{{ route('advances.show', [$project, $party, 'focus' => $part->advance_id]) }}#advance-{{ $part->advance_id }}">{{ $part->advance->movement->concept }}</a>
                                <strong>{{ $money($part->amount_cents) }}</strong>
                            </li>
                        @endforeach
                        @foreach ($contribution->payments as $payment)
                            <li>
                                <span>
                                    <a class="text-link" href="{{ route('movements.index', [$project, 'month' => $payment->occurred_on->format('Y-m'), 'movement' => $payment->movement_id]) }}#movement-{{ $payment->movement_id }}">
                                        {{ $payment->occurred_on->format('d/m/Y') }} · Pago desde {{ $payment->movement->account->name }}
                                    </a>
                                    @include('advances._review-link', ['operation' => $payment])
                                </span>
                                <strong>{{ $money($payment->amount_cents) }}</strong>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </details>
        @empty
            @if ($preserved->isEmpty())<p class="advance-empty">No hay aportaciones disponibles en esta selección.</p>@endif
        @endforelse
        @if ($contributions->hasPages())
            <nav class="advance-heading" aria-label="Páginas de aportaciones">
                @if ($contributions->previousPageUrl())<a class="text-link" href="{{ $contributions->previousPageUrl() }}#contributions">← Anterior</a>@endif
                <span>Página {{ $contributions->currentPage() }}</span>
                @if ($contributions->nextPageUrl())<a class="text-link" href="{{ $contributions->nextPageUrl() }}#contributions">Siguiente →</a>@endif
            </nav>
        @endif
    </section>
@endif
