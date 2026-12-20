@extends('layouts.app')

@section('title', 'Historial de adelantos')

@section('content')
    @php
        $money = fn ($cents) => number_format($cents / 100, 2, ',', '.').' €';
        $canCancel = auth()->user()->can('recordMovements', $project);
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('advances.index', $project) }}">← Adelantos</a>
            <p class="eyebrow">{{ $project->name }}</p>
            <h1 class="page-heading__title">Historial de adelantos</h1>
            <p class="page-heading__intro">Consulta el reparto de cada operación y quién la registró o anuló.</p>
        </div>
    </header>
    <form class="advance-history__filters" method="get" action="{{ route('advances.history', $project) }}">
        <label class="field"><span class="field__label">Persona o entidad</span>
            <select class="field__control" name="party">
                <option value="">Todas</option>
                @foreach ($parties as $party)
                    <option value="{{ $party->id }}" @selected(request()->integer('party') === $party->id)>{{ $party->name }}{{ $party->archived_at ? ' (archivada)' : '' }}</option>
                @endforeach
            </select>
        </label>
        <label class="field"><span class="field__label">Método</span>
            <select class="field__control" name="method">
                <option value="">Todos</option>
                @foreach (\App\Enums\AdvanceOperationKind::cases() as $kind)
                    <option value="{{ $kind->value }}" @selected(request('method') === $kind->value)>{{ $kind->label() }}</option>
                @endforeach
            </select>
        </label>
        <label class="field"><span class="field__label">Estado</span>
            <select class="field__control" name="state">
                <option value="">Todos</option>
                <option value="active" @selected(request('state') === 'active')>Vigentes</option>
                <option value="cancelled" @selected(request('state') === 'cancelled')>Anuladas</option>
            </select>
        </label>
        <div class="button-group">
            <button type="submit" class="button button--primary">Filtrar</button>
            <a class="text-link" href="{{ route('advances.history', $project) }}">Limpiar</a>
        </div>
    </form>
    <section class="advance-history" aria-label="Operaciones de adelantos">
        @forelse ($operations as $operation)
            @php
                $record = $corrections->get($operation->id);
                $allocationAmounts = $record['allocations'] ?? $operation->allocations->pluck('amount_cents', 'advance_id')->all();
                $parts = $operation->allocations->keyBy('advance_id');
                $entry = $operation->movement;
            @endphp
            <details class="advance-payment">
                <summary>
                    <span class="advance-payment__concept">
                        <strong>{{ $operation->concept }}</strong>
                        <small>{{ $operation->occurred_on->format('d/m/Y') }} · {{ $operation->kind->label() }}@if ($operation->party) · {{ $operation->party->name }}@endif</small>
                    </span>
                    <span @class(['badge', 'badge--success' => ! $operation->voided_at])>{{ $operation->voided_at ? 'Anulada' : 'Vigente' }}</span>
                    <span class="advance-payment__pending"><strong>{{ $money($operation->amount_cents) }}</strong></span>
                    <x-nav-icon name="down"/>
                </summary>
                <div class="advance-payment__body">
                    <p>Registrada por <strong>{{ $operation->creator->name }}</strong> · {{ $operation->created_at->timezone($project->timezone)->format('d/m/Y H:i') }}</p>
                    @if ($operation->voided_at)
                        <p>Anulada por <strong>{{ $operation->voidedBy?->name ?? 'Sistema' }}</strong> · {{ $operation->voided_at->timezone($project->timezone)->format('d/m/Y H:i') }}</p>
                    @endif
                    @if ($operation->budget_month)
                        @include('advances._imputation')
                    @endif
                    @if ($operation->contribution)
                        <p>Aportación · {{ $operation->contribution->concept }}{{ $operation->contribution->voided_at ? ' (anulada)' : '' }}</p>
                    @endif
                    @if ($entry && ! $entry->trashed_at)
                        <a class="text-link" href="{{ route('movements.index', [$project, 'month' => $entry->occurred_on->format('Y-m'), 'movement' => $entry->id]) }}#movement-{{ $entry->id }}">Ver movimiento en {{ $entry->account?->name }}</a>
                    @elseif ($entry)
                        <p>Movimiento en la papelera · {{ $entry->account?->name }}</p>
                    @elseif (isset($record['movement_id']))
                        <p>Movimiento eliminado · #{{ $record['movement_id'] }}</p>
                    @endif
                    @if ($allocationAmounts)
                        <ul>
                            @foreach ($allocationAmounts as $id => $amount)
                                @php($expense = $parts->get($id)?->advance?->movement)
                                <li>
                                    @if ($expense && ! $expense->trashed_at)
                                        <a class="text-link" href="{{ route('advances.show', [$project, $operation->party_id, 'focus' => $id]) }}#advance-{{ $id }}">{{ $expense->concept }}</a>
                                    @else
                                        <span>Adelanto #{{ $id }} · {{ $expense ? 'En la papelera' : 'Desvinculado o eliminado' }}</span>
                                    @endif
                                    <strong>{{ $money($amount) }}</strong>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="advance-payment__actions">
                        @if ($operation->party)
                            <a class="text-link" href="{{ route('advances.show', [$project, $operation->party_id]) }}">Ver ficha de {{ $operation->party->name }}</a>
                        @endif
                        @if (! $operation->voided_at && ! $operation->party?->archived_at)
                            @include('advances._review-link')
                        @endif
                    </div>
                </div>
            </details>
        @empty
            <p class="advance-empty">No hay operaciones con estos filtros.</p>
        @endforelse
        @if ($operations->hasPages())
            <nav class="advance-heading" aria-label="Páginas del historial">
                @if ($operations->previousPageUrl())<a class="text-link" href="{{ $operations->previousPageUrl() }}">← Anterior</a>@endif
                <span>Página {{ $operations->currentPage() }}</span>
                @if ($operations->nextPageUrl())<a class="text-link" href="{{ $operations->nextPageUrl() }}">Siguiente →</a>@endif
            </nav>
        @endif
    </section>
@endsection
