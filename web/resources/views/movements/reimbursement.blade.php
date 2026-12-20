@extends('layouts.app')

@section('title', 'Reembolsar adelantos · '.$project->name)

@section('content')
    @php
        $money = fn ($cents) => number_format($cents / 100, 2, ',', '.').' €';
        $back = route('project-transfers.index', [$project, 'from' => $transfer['start_on'], 'to' => $transfer['start_on']]);
        $selected = $values['party_id'] ?? $items->first()?->party_id;
        $manual = ($values['distribution'] ?? '') === 'manual';
        $consume = ! empty($values['consume_budget']);
        $month = $values['budget_month'] ?? $date->format('Y-m');
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ $back }}">← Entre proyectos</a>
            <p class="eyebrow">{{ $from->project->name }} → {{ $to->project->name }}</p>
            <h1 class="page-heading__title">Reembolsar adelantos</h1>
            <p class="page-heading__intro">{{ $sent ? 'La transferencia ya está registrada. Se conservarán ambos apuntes.' : 'La transferencia se registrará al confirmar el reparto.' }}</p>
        </div>
    </header>
    <section class="collection" aria-label="Reparto de la transferencia">
        <div class="collection__summary">
            <div><h2>{{ $transfer['concept'] }}</h2><span>{{ $date->format('d/m/Y') }} · {{ $from->name }} → {{ $to->name }}</span></div>
            <div class="collection__pending"><span>Total del envío</span><strong>{{ $money($transfer['amount_cents']) }}</strong></div>
        </div>
        @if ($items->isEmpty())
            <p class="advance-empty">No hay adelantos pendientes en esa fecha. En {{ $to->project->name }}, edita los gastos, marca «He adelantado dinero» y agrúpalos en una misma ficha.</p>
            <a class="text-link" href="{{ route('movements.index', $to->project) }}">Ver movimientos de {{ $to->project->name }}</a>
        @else
            <form method="post" class="collection__form" action="{{ route('project-transfers.review', $project) }}" data-reimbursement="{{ $transfer['amount_cents'] }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="collection__fields">
                    <label class="field"><span class="field__label">Ficha en {{ $to->project->name }}</span>
                        <select name="party_id" class="field__control" required>
                            @foreach ($items->unique('party_id') as $item)
                                <option value="{{ $item->party_id }}" @selected($item->party_id == $selected)>{{ $item->party_name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field"><span class="field__label">Reparto</span>
                        <select name="distribution" class="field__control">
                            <option value="auto" @selected(! $manual)>Más antiguos primero</option>
                            <option value="manual" @selected($manual)>Elegir gastos e importes</option>
                        </select>
                    </label>
                </div>
                <p class="collection__hint">Puedes cubrir varios gastos con una sola transferencia. En el reparto manual, deja en blanco los que quieras excluir.</p>
                <div class="settlement__rows">
                    @foreach ($items as $item)
                        @php($part = $values['parts'][$item->id] ?? '')
                        <div class="settlement__row" data-party="{{ $item->party_id }}" data-remaining="{{ $item->remaining }}" @if ($selected != $item->party_id) hidden @endif>
                            <span><strong>{{ $item->concept }}</strong><small>{{ \Carbon\CarbonImmutable::parse($item->occurred_on)->format('d/m/Y') }} · Pendiente {{ $money($item->remaining) }}</small></span>
                            <span class="settlement__part">
                                <strong data-auto>—</strong>
                                <label class="money-field" hidden>
                                    <span class="sr-only">Aplicar en euros a {{ $item->concept }} del {{ $item->occurred_on }}</span>
                                    <input type="text" class="field__control" name="parts[{{ $item->id }}]" inputmode="decimal" value="{{ is_string($part) ? $part : '' }}" placeholder="0,00" disabled>
                                </label>
                            </span>
                        </div>
                    @endforeach
                </div>
                <p class="settlement__effect" data-total aria-live="polite"></p>
                <label class="settlement__toggle">
                    <input class="check__control" type="checkbox" name="consume_budget" value="1" @checked($consume)>
                    <span><strong>Consumir presupuesto de {{ $from->project->name }}</strong><small>Aplica el total una sola vez. La fecha del banco se conserva.</small></span>
                </label>
                <fieldset class="settlement__budget" data-budget @if (! $consume) disabled hidden @endif>
                    <legend class="sr-only">Presupuesto de origen</legend>
                    <label class="field"><span class="field__label">Mes del presupuesto</span>
                        <input type="month" class="field__control" name="budget_month" min="1000-01" max="{{ now($from->project->timezone)->format('Y-m') }}" value="{{ is_string($month) ? $month : '' }}" required>
                    </label>
                    <label class="field"><span class="field__label">Categoría</span>
                        <select class="field__control" name="category_id" required>
                            <option value="">Elige una categoría</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(($values['category_id'] ?? null) == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field"><span class="field__label">Subcategoría</span>
                        <select class="field__control" name="subcategory_id">
                            <option value="">Sin subcategoría</option>
                            @foreach ($categories as $category)
                                @foreach ($category->children as $child)
                                    <option data-parent="{{ $category->id }}" value="{{ $child->id }}" @selected(($values['subcategory_id'] ?? null) == $child->id)>{{ $child->name }}</option>
                                @endforeach
                            @endforeach
                        </select>
                    </label>
                </fieldset>
                <div class="collection__actions">
                    <a class="button button--quiet" href="{{ $back }}">Cancelar</a>
                    <button class="button button--primary" type="submit">Revisar reparto</button>
                </div>
            </form>
        @endif
    </section>
@endsection
