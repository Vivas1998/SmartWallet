@extends('layouts.app')

@section('title', 'Ciclos y reservas de '.$fund->name)

@section('content')
    @php
        $period = ['month' => $month->format('Y-m')];
        $params = [$project, $fund] + $period;
        $money = fn ($value) => number_format($value / 100, 2, ',', '.').' €';
        $monthName = fn ($date) => ucfirst($date->locale('es')->translatedFormat('F Y'));
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('budgets.funds.index', [$project] + $period + ($fund->archived_at ? ['archived' => 1] : [])) }}">← Fondos</a>
            <p class="eyebrow">Ciclos y reservas</p>
            <h1 class="page-heading__title">{{ $fund->name }}</h1>
            <p class="page-heading__intro">Cada reserva pertenece al presupuesto de su mes. El saldo bancario cambia al registrar el pago.</p>
        </div>
    </header>
    @include('budgets._tabs')
    <section class="management-panel fund-history" aria-labelledby="cycle-period">
        <div class="management-panel__heading">
            <div>
                <span class="eyebrow">{{ $cycle->closed_at ? 'Ciclo cerrado' : 'Ciclo actual' }}{{ $fund->archived_at ? ' · Fondo archivado' : '' }}</span>
                <h2 class="management-panel__title" id="cycle-period">{{ $monthName($cycle->start_month) }} – {{ $cycle->due_on->format('d/m/Y') }}</h2>
            </div>
            @if($previous || $next)
                <nav class="fund-history__links" aria-label="Cambiar ciclo">
                    @if($previous)<a class="button button--secondary button--small" href="{{ route('budgets.funds.history', $params + ['cycle' => $previous]) }}">← Ciclo anterior</a>@endif
                    @if($next)<a class="button button--secondary button--small" href="{{ route('budgets.funds.history', $params + ['cycle' => $next]) }}">Ciclo siguiente →</a>@endif
                </nav>
            @endif
        </div>
        <dl class="fund-card__values">
            <div><dt>Objetivo</dt><dd>{{ $money($cycle->target_cents) }}</dd></div>
            <div><dt>Saldo inicial</dt><dd>{{ $money($balance['opening_cents']) }}</dd></div>
            <div><dt>Pagado con el fondo</dt><dd>{{ $money($balance['covered_cents']) }}</dd></div>
            <div><dt>Disponible en este ciclo</dt><dd>{{ $money($balance['available_cents']) }}</dd></div>
        </dl>
        @if($balance['opening_cents'] > $cycle->opening_cents)
            <p class="field__hint">El saldo inicial incluye {{ $money($balance['opening_cents'] - $cycle->opening_cents) }} del ciclo anterior.</p>
        @endif
        @if($cycle->closed_at && $balance['available_cents'] > 0)
            <p class="field__hint">El saldo disponible se conserva en este ciclo. El nuevo ciclo tiene su propio saldo.</p>
        @endif
    </section>
    @can('manageBudgetFunds', $project)
        @if($carryLimit > 0)
            <details class="management-panel fund-history" @if(old('next_cycle_id')) open @endif>
                <summary class="fund-impact__summary">Pasar saldo al ciclo siguiente</summary>
                <p class="field__hint">Puedes trasladar hasta {{ $money($carryLimit) }} al saldo inicial del siguiente ciclo. El traspaso mantiene el presupuesto mensual y los saldos bancarios.</p>
                <form method="post" class="fund-history__entry-form" action="{{ route('budgets.funds.carry', $params) }}"
                      data-confirm="¿Pasar saldo al ciclo siguiente?" data-confirm-label="Pasar saldo"
                      data-confirm-message="El traspaso quedará registrado en ambos ciclos de «{{ $fund->name }}».">
                    @csrf
                    <input type="hidden" name="request_id" value="{{ (string) Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="cycle_id" value="{{ $cycle->id }}">
                    <input type="hidden" name="next_cycle_id" value="{{ $next }}">
                    <div class="field">
                        <label class="field__label" for="carry-amount">Importe a trasladar en euros</label>
                        <input class="field__control" id="carry-amount" name="amount" inputmode="decimal" required
                               value="{{ old('next_cycle_id') ? old('amount') : number_format($carryLimit / 100, 2, '.', '') }}">
                    </div>
                    <div class="form-actions"><button type="submit" class="button button--primary">Pasar saldo</button></div>
                </form>
            </details>
        @endif
        @if(!$fund->archived_at && $cycle->start_month->format('Y-m') <= $currentMonth && ($balance['available_cents'] || (! $cycle->closed_at && $balance['pending_cents'])))
            <details class="management-panel fund-history" @if($errors->any() && ! old('next_cycle_id')) open @endif>
                <summary class="fund-impact__summary">{{ $cycle->closed_at ? 'Liberar saldo del ciclo' : 'Ajustar reservas' }}</summary>
                <p class="field__hint">Reservar reduce el presupuesto disponible del mes elegido. Liberar devuelve dinero a ese presupuesto. El saldo bancario se mantiene.</p>
                <form method="post" class="fund-history__entry-form" action="{{ route('budgets.funds.entry', [$project, $fund]) }}"
                      data-confirm="¿Aplicar el ajuste al fondo?" data-confirm-choice="kind" data-confirm-label="Aplicar ajuste"
                      data-confirm-message=":selection en «{{ $fund->name }}». El ajuste quedará en el historial del proyecto.">
                    @csrf
                    <input type="hidden" name="request_id" value="{{ (string) Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="cycle_id" value="{{ $cycle->id }}">
                    <div class="form-grid">
                        <div class="field">
                            <label class="field__label" for="entry-kind">Operación</label>
                            <select class="field__control" id="entry-kind" name="kind" required>
                                @if(!$cycle->closed_at && $balance['pending_cents'])
                                    <option value="manual" @selected(old('kind') === 'manual')>Reservar dinero</option>
                                @endif
                                @if($balance['available_cents'])
                                    <option value="release" @selected(old('kind') === 'release')>Liberar dinero</option>
                                @endif
                            </select>
                        </div>
                        <div class="field">
                            <label class="field__label" for="entry-month">Mes del presupuesto</label>
                            <input class="field__control" id="entry-month" type="month" name="budget_month" required
                                   min="{{ $cycle->start_month->format('Y-m') }}" max="{{ $currentMonth }}"
                                   value="{{ old('budget_month', max($cycle->start_month->format('Y-m'), min($currentMonth, $month->format('Y-m')))) }}">
                        </div>
                        <div class="field">
                            <label class="field__label" for="entry-amount">Importe en euros</label>
                            <input class="field__control" id="entry-amount" name="amount" inputmode="decimal" placeholder="0,00" required value="{{ old('amount') }}">
                        </div>
                    </div>
                    <button class="button button--primary" type="submit">Guardar ajuste</button>
                </form>
            </details>
        @endif
    @endcan
    @if($payments->isNotEmpty())
        <section class="management-panel fund-history" aria-labelledby="fund-payments">
            <h2 class="management-panel__title" id="fund-payments">Pagos del ciclo</h2>
            <ul class="fund-history__entries">
                @foreach($payments as $payment)
                    @php
                        $net = ($payment->budget_amount_cents ?? $payment->amount_cents) - (int) $payment->refunded_cents;
                        $covered = min($net, $payment->budgetLink->covered_cents);
                    @endphp
                    <li class="fund-history__row">
                        <div class="fund-history__payment">
                            <a class="text-link" href="{{ route('movements.index', [$project, 'movement' => $payment->id, 'month' => $payment->occurred_on->format('Y-m')]) }}">{{ $payment->concept }}</a>
                            <small>{{ $payment->occurred_on->format('d/m/Y') }} · Gasto propio neto {{ $money($net) }} · Presupuesto {{ $money($net - $covered) }}</small>
                        </div>
                        <strong>{{ $money($covered) }} cubiertos</strong>
                    </li>
                @endforeach
            </ul>
            @if($payments->hasPages())
                <nav class="fund-history__links" aria-label="Más pagos">
                    @if($payments->previousPageUrl())<a class="text-link" href="{{ $payments->previousPageUrl() }}">← Pagos recientes</a>@endif
                    @if($payments->nextPageUrl())<a class="text-link" href="{{ $payments->nextPageUrl() }}">Pagos anteriores →</a>@endif
                </nav>
            @endif
        </section>
    @endif
    <section class="management-panel fund-history" aria-labelledby="cycle-entries">
        <h2 class="management-panel__title" id="cycle-entries">Reservas del ciclo</h2>
        @if($entries->isEmpty())
            <p class="field__hint">Este ciclo todavía no tiene reservas registradas.</p>
        @else
            <ul class="fund-history__entries">
                @foreach($entries as $entry)
                    <li class="fund-history__row">
                        <div>
                            <strong>{{ $monthName($entry->budget_month) }}</strong>
                            <small>{{ $entry->kind->label() }} · {{ $entry->created_at->setTimezone($project->timezone)->format('d/m/Y H:i') }}</small>
                        </div>
                        <strong>{{ $money($entry->kind->signedCents($entry->amount_cents)) }}</strong>
                    </li>
                @endforeach
            </ul>
            @if($entries->hasPages())
                <nav class="fund-history__links" aria-label="Más reservas">
                    @if($entries->previousPageUrl())<a class="text-link" href="{{ $entries->previousPageUrl() }}">← Más recientes</a>@endif
                    @if($entries->nextPageUrl())<a class="text-link" href="{{ $entries->nextPageUrl() }}">Más antiguas →</a>@endif
                </nav>
            @endif
        @endif
    </section>
@endsection
