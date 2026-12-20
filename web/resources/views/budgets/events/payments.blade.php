@extends('layouts.app')

@section('title', 'Gastos de '.$event->name)

@section('content')
    @php
        $money = fn ($value) => number_format($value / 100, 2, ',', '.').' €';
        $back = route('budgets.events.index', [$project, 'group' => $event->group($today), 'month' => $month->format('Y-m')]).'#evento-'.$event->id;
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ $back }}">← Eventos y viajes</a>
            <p class="eyebrow">{{ $event::STATES[$event->state($today)] }} · {{ $event->starts_on->format('d/m/Y') }} – {{ $event->ends_on->format('d/m/Y') }}</p>
            <h1 class="page-heading__title">{{ $event->name }}</h1>
            <p class="page-heading__intro">Gasto neto de {{ $money($balance['spent_cents']) }} sobre {{ $money($event->limit_cents) }}. Se incluyen las compras de cualquier fecha.</p>
        </div>
        @if($canLink && ! $event->archived_at && ! $event->finished_at)
            <a class="button button--primary" href="{{ route('movements.create', [$project, 'event' => $event->id]) }}"><x-nav-icon name="plus"/> Añadir gasto</a>
        @endif
    </header>
    @include('budgets._tabs')

    <section class="management-panel fund-history" aria-labelledby="event-payments">
        <h2 class="management-panel__title" id="event-payments">Gastos del evento</h2>
        @if($payments->isEmpty())
            <p class="field__hint">No hay gastos vinculados fuera de la papelera.</p>
            @if($canLink && ! $event->archived_at && ! $event->finished_at)
                <p>Para incluir compras anteriores, abre <a class="text-link" href="{{ route('movements.index', $project) }}">Movimientos</a> y edita el gasto o selecciona varios para cambiar su evento en lote.</p>
            @endif
        @else
            <ul class="fund-history__entries">
                @foreach($payments as $payment)
                    @php
                        $net = ($payment->budget_amount_cents ?? $payment->amount_cents) - (int) $payment->refunded_cents;
                        $covered = min($net, $payment->budgetLink->covered_cents);
                        $fund = $payment->budgetLink->cycle?->fund;
                    @endphp
                    <li class="fund-history__row">
                        <div class="fund-history__payment">
                            <a class="text-link" href="{{ route('movements.index', [$project, 'movement' => $payment->id, 'month' => $payment->occurred_on->format('Y-m')]) }}">{{ $payment->concept }}</a>
                            <small>{{ $payment->occurred_on->format('d/m/Y') }} · {{ $payment->category?->name }}{{ $payment->subcategory ? ' / '.$payment->subcategory->name : '' }}</small>
                            <small>Pago {{ $money($payment->amount_cents) }}
                                @if($payment->refunded_cents) · Devuelto {{ $money($payment->refunded_cents) }} @endif
                                @if($fund) · {{ $fund->name }} cubre {{ $money($covered) }} @endif
                                · Presupuesto mensual {{ $money($net - $covered) }}
                            </small>
                        </div>
                        <strong>{{ $money($net) }} de gasto neto</strong>
                    </li>
                @endforeach
            </ul>
            @if($payments->hasPages())
                <nav class="fund-history__links" aria-label="Gastos del evento">
                    @if($payments->previousPageUrl())<a class="text-link" href="{{ $payments->previousPageUrl() }}">← Más recientes</a>@endif
                    @if($payments->nextPageUrl())<a class="text-link" href="{{ $payments->nextPageUrl() }}">Anteriores →</a>@endif
                </nav>
            @endif
        @endif
    </section>
@endsection
