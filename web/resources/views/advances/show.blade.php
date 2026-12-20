@extends('layouts.app')

@section('title', 'Adelantos de '.$party->name)

@section('content')
    @php
        $money = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';
        $canCancel = ! $party->archived_at && auth()->user()->can('recordMovements', $project);
    @endphp
    <header class="page-heading page-heading--compact advance-header">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('advances.index', $project) }}">← Adelantos</a>
            <p class="eyebrow">{{ $project->name }} · {{ $party->archived_at ? 'Ficha archivada' : 'Persona o entidad' }}</p>
            <h1 class="page-heading__title">{{ $party->name }}</h1>
        </div>
        @can('manageAdvanceParties', $project)
            <div class="advance-header__actions">
                @if ($party->archived_at)
                    <form action="{{ route('advances.restore', [$project, $party]) }}" method="post">
                        @csrf
                        <button class="button button--primary" type="submit">Reactivar</button>
                    </form>
                @else
                    <button class="button button--secondary" type="button" aria-controls="advance-editor" data-advance-toggle hidden>Cambiar nombre</button>
                    @if (! $summary['pending'] && ! $summary['due'])
                        <form action="{{ route('advances.archive', [$project, $party]) }}" method="post"
                              data-confirm="¿Archivar «{{ $party->name }}»?"
                              data-confirm-message="Su historial se conservará. Podrás reactivarla desde la lista de personas y entidades archivadas."
                              data-confirm-label="Archivar">
                            @csrf
                            <button class="button button--quiet" type="submit">Archivar</button>
                        </form>
                    @endif
                @endif
            </div>
        @endcan
    </header>
    @if ($project->isArchived())
        <p class="alert alert--warning">Proyecto archivado. Esta ficha es de solo lectura.</p>
    @elseif (! $party->archived_at)
        @can('manageAdvanceParties', $project)
            @include('advances._editor')
        @endcan
    @endif
    @include('advances._summary')
    @can('manageAdvanceParties', $project)
        @if (! $party->archived_at && ($summary['pending'] || $summary['due']))
            <p class="advance-note">Podrás archivar esta ficha cuando no queden importes pendientes.</p>
        @endif
    @endcan

    @can('viewPrivateDetails', $project)
        <p class="advance-note"><a class="text-link" href="{{ route('advances.history', [$project, 'party' => $party->id]) }}">Ver historial de esta ficha</a></p>
    @endcan
    @include('advances._contributions')
    @include('advances._preserved')
    <section aria-labelledby="advance-payments">
        <div class="advance-heading"><h2 class="section-heading__title" id="advance-payments">Gastos adelantados</h2></div>
        @forelse ($advances as $advance)
            @php
                $payment = $advance->movement;
                $applied = (int) $advance->activeAllocations->sum('amount_cents');
                $remaining = $advance->amount_cents - $applied;
            @endphp
            <details class="advance-payment" id="advance-{{ $advance->id }}" @if ($advance->id === $focus) open @endif>
                <summary>
                    <span class="advance-payment__concept">
                        <strong>{{ $payment->concept }}</strong>
                        <small>{{ $payment->occurred_on->format('d/m/Y') }} · Adelantado {{ $money($advance->amount_cents) }}</small>
                    </span>
                    <span @class(['badge', 'badge--success' => ! $remaining, 'badge--warning' => $remaining])>
                        {{ ! $remaining ? 'Resuelto' : ($applied ? 'Parcialmente resuelto' : 'Pendiente') }}
                    </span>
                    <span class="advance-payment__pending">Por recuperar <strong>{{ $money($remaining) }}</strong></span>
                    <x-nav-icon name="down"/>
                </summary>
                <div class="advance-payment__body">
                    <div class="advance-payment__actions">
                        <a class="text-link" href="{{ route('movements.index', [$project, 'month' => $payment->occurred_on->format('Y-m'), 'movement' => $payment->id]) }}#movement-{{ $payment->id }}">Ver gasto original</a>
                        @if ($canCancel && $remaining > 0)
                                <a class="button button--primary button--small" href="{{ route('advances.collect', [$project, $advance]) }}">Compensar</a>
                        @endif
                    </div>
                    <p>{{ $payment->account?->name }} · {{ $payment->category?->name }}@if ($payment->subcategory) / {{ $payment->subcategory->name }}@endif</p>
                    <p>Pago original <strong>{{ $money($payment->amount_cents) }}</strong> · Parte propia inicial <strong>{{ $money($payment->amount_cents - $advance->amount_cents) }}</strong></p>
                    @if ($advance->activeAllocations->isNotEmpty())
                        @php($parts = $advance->activeAllocations->groupBy(fn ($part) => $part->operation->kind->value)->map->sum('amount_cents'))
                        <p>Recuperado en cuenta <strong>{{ $money($parts->get('reimbursement', 0) + $parts->get('linked_income', 0) + $parts->get('transfer_received', 0)) }}</strong>
                            · Compensado <strong>{{ $money($parts->get('contribution', 0)) }}</strong>
                            · Asumido <strong>{{ $money($parts->get('assumed_expense', 0)) }}</strong></p>
                        <ul>
                            @foreach ($advance->activeAllocations->sortByDesc('operation.occurred_on') as $allocation)
                                <li>
                                    <span>
                                        {{ $allocation->operation->occurred_on->format('d/m/Y') }} · {{ $allocation->operation->kind->label() }} · {{ $allocation->operation->concept }}
                                        @if ($receipt = $allocation->operation->movement)
                                            <a class="expense-advance__link" href="{{ route('movements.index', [$project, 'month' => $receipt->occurred_on->format('Y-m'), 'movement' => $receipt->id]) }}#movement-{{ $receipt->id }}">Ver cobro en {{ $receipt->account?->name }}</a>
                                        @elseif ($allocation->operation->kind === \App\Enums\AdvanceOperationKind::Contribution)
                                            <a class="expense-advance__link" href="{{ route('advances.show', [$project, $party, 'contribution' => $allocation->operation_id]) }}#contributions">Ver reparto de la aportación</a>
                                        @elseif ($allocation->operation->budget_month)
                                            @include('advances._imputation', ['operation' => $allocation->operation])
                                        @endif
                                        @include('advances._review-link', ['operation' => $allocation->operation])
                                    </span>
                                    <strong>{{ $money($allocation->amount_cents) }}</strong>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p>Aún no se ha aplicado ninguna compensación.</p>
                    @endif
                </div>
            </details>
        @empty
            <p class="advance-empty">Esta ficha todavía no tiene gastos adelantados.</p>
        @endforelse
        @if ($advances->hasPages())
            <nav class="advance-heading" aria-label="Páginas de gastos adelantados">
                @if ($advances->previousPageUrl())<a class="button button--secondary" href="{{ $advances->previousPageUrl() }}#advance-payments">← Anterior</a>@endif
                <span>Página {{ $advances->currentPage() }} de {{ $advances->lastPage() }}</span>
                @if ($advances->nextPageUrl())<a class="button button--secondary" href="{{ $advances->nextPageUrl() }}#advance-payments">Siguiente →</a>@endif
            </nav>
        @endif
    </section>
@endsection
