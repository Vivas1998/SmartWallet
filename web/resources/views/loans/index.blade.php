@extends('layouts.app')

@php
    $pageTitle = 'Créditos';
@endphp
@section('title', $pageTitle)

@section('content')
    @php
        $money = fn ($cents) => number_format($cents / 100, 2, ',', '.').' €';
        $decimal = fn ($cents) => number_format($cents / 100, 2, ',', '');
        $today = now('Europe/Madrid')->toDateString();
    @endphp
    @include('loans._header')
    <div class="loans">
        <div class="account-summaries">
            <article class="account-summary"><small>Capital pendiente</small><strong>{{ $money($active->sum('remaining_cents')) }}</strong></article>
            <article class="account-summary"><small>Próximas cuotas</small><strong>{{ $money($plans->sum('first')) }}</strong><span>Una por crédito activo</span></article>
            <article class="account-summary"><small>Intereses previstos</small><strong>{{ $money($plans->sum('interest')) }}</strong></article>
            <article class="account-summary"><small>Créditos activos</small><strong>{{ $active->count() }}</strong></article>
        </div>
        <div class="loans__grid">
            @forelse($active as $loan)
                <article class="loan-card" style="--loan-color: {{ $loan->color }}">
                    <div class="loan-card__heading">
                        <span class="loan-card__icon" aria-hidden="true">{{ \App\Models\Loan::ICONS[$loan->icon] }}</span>
                        <div><small>{{ $loan->lender ?: \App\Models\Loan::KINDS[$loan->kind] }}</small>
                            <h2><a href="{{ route('loans.show', [$project,$loan]) }}">{{ $loan->name }}</a></h2></div>
                    </div>
                    <p><strong class="loan-card__amount">{{ $money($loan->remaining_cents) }}</strong> de {{ $money($loan->original_cents) }}</p>
                    <progress class="loan-card__progress" value="{{ $loan->progress() }}" max="100" aria-label="Capital amortizado"></progress>
                    <small>{{ number_format($loan->progress(), 2, ',', '.') }} % amortizado · {{ $plans[$loan->id]['months'] }} cuotas pendientes</small>
                    <dl class="loans__facts">
                        <div><dt>Próxima cuota</dt><dd>{{ $money($plans[$loan->id]['first']) }}</dd></div>
                        <div><dt>Vencimiento</dt><dd class="{{ $loan->next_on->toDateString() < $today ? 'text-danger' : '' }}">{{ $loan->next_on->format('d/m/Y') }}{{ $loan->next_on->toDateString() < $today ? ' · Vencida' : '' }}</dd></div>
                        <div><dt>TIN anual</dt><dd>{{ str_replace('.', ',', (string) ($loan->rate_milli / 1000)) }} %</dd></div>
                    </dl>
                    @if($loan->attention)<p class="alert alert--warning">{{ $loan->attention }}</p>@endif
                    <div class="loans__actions">
                        <a class="button button--secondary" href="{{ route('loans.show', [$project,$loan]) }}">Ver detalles</a>
                        @include('loans._actions')
                    </div>
                </article>
            @empty
                <p class="empty-state">No hay créditos activos. Puedes incorporar un préstamo que ya estés pagando con su capital pendiente actual.</p>
            @endforelse
        </div>
        @if($finished->isNotEmpty())
            <details class="account-archive">
                <summary class="button button--secondary account-archive__toggle"><span class="account-archive__show">Mostrar finalizados</span><span class="account-archive__hide">Ocultar finalizados</span> ({{ $finished->count() }})</summary>
                @foreach($finished as $loan)
                    <p><a class="text-link" href="{{ route('loans.show', [$project,$loan]) }}">{{ $loan->name }} · {{ $money($loan->original_cents) }} amortizados</a></p>
                @endforeach
            </details>
        @endif
    </div>
@endsection
