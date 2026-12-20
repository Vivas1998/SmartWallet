@extends('layouts.app')

@section('title', ($event->exists ? 'Editar evento' : 'Nuevo evento').' de '.$project->name)

@section('content')
    @php
        $period = [$project, 'month' => $month->format('Y-m'), 'group' => $group];
        $back = route('budgets.events.index', $period).($event->exists ? '#evento-'.$event->id : '');
        $url = $event->exists ? route('budgets.events.update', $period + ['event' => $event]) : route('budgets.events.store', $period);
        $input = fn (?int $cents) => is_null($cents) ? '' : intdiv($cents, 100).','.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
        $value = fn ($key, $default) => is_string(old($key, $default)) ? old($key, $default) : '';
        $icon = $value('icon', $event->icon ?? 'travel');
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ $back }}">← Eventos y viajes</a>
            <h1 class="page-heading__title">{{ $event->exists ? 'Editar evento' : 'Nuevo evento' }}</h1>
            <p class="page-heading__intro">Fija cuánto quieres gastar en un viaje, una celebración o cualquier otro plan.</p>
        </div>
    </header>
    @include('budgets._tabs')

    <form class="fund-form" action="{{ $url }}" method="post" data-event-form data-today="{{ $today->toDateString() }}">
        @csrf
        @if($event->exists)
            @method('PATCH')
        @endif
        <div class="fund-form__fields">
            <section class="management-panel" aria-labelledby="event-definition">
                <h2 class="management-panel__title" id="event-definition">Datos del evento</h2>
                <div class="form-grid">
                    <div class="field field--wide">
                        <label class="field__label" for="event-name">Nombre</label>
                        <input class="field__control" id="event-name" name="name" maxlength="120" required
                               value="{{ $value('name', $event->name) }}" placeholder="Viaje a Italia">
                        <small class="field__hint">El evento tendrá su propia etiqueta con este nombre o una variante disponible.</small>
                    </div>
                    <div class="field">
                        <label class="field__label" for="event-icon">Icono</label>
                        <select class="field__control" id="event-icon" name="icon" required>
                            @foreach($event::ICONS as $key => $label)
                                <option value="{{ $key }}" @selected($icon === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="field__label" for="event-color">Color</label>
                        <input class="field__control field__control--color" id="event-color" name="color" type="color" value="{{ $value('color', $event->color ?? '#147d68') }}" required>
                    </div>
                    <div class="field">
                        <label class="field__label" for="event-start">Fecha de inicio</label>
                        <input class="field__control" id="event-start" name="starts_on" type="date" min="1000-01-01" max="9999-12-31"
                               value="{{ $value('starts_on', ($event->starts_on ?? $today)->toDateString()) }}" required>
                    </div>
                    <div class="field">
                        <label class="field__label" for="event-end">Fecha de fin incluida</label>
                        <input class="field__control" id="event-end" name="ends_on" type="date" max="9999-12-31"
                               value="{{ $value('ends_on', $event->ends_on?->toDateString()) }}" required>
                    </div>
                    <div class="field field--wide">
                        <label class="field__label" for="event-total">Presupuesto total</label>
                        <div class="money-field">
                            <input class="field__control money-field__control" id="event-total" name="total_limit" inputmode="decimal"
                                   placeholder="1.500,00" value="{{ $value('total_limit', $input($event->limit_cents)) }}" required>
                            <span class="money-field__suffix">€</span>
                        </div>
                    </div>
                    <div class="field field--wide">
                        <label class="field__label" for="event-fund">Fondo asociado <span class="field__optional">opcional</span></label>
                        <select class="field__control" id="event-fund" name="fund_id" aria-describedby="event-fund-help">
                            <option value="">Sin fondo asociado</option>
                            @foreach($funds as $fund)
                                <option value="{{ $fund->id }}" @selected(old('fund_id', $event->fund_id) == $fund->id)>{{ $fund->name }}{{ $fund->archived_at ? ' · Archivado' : '' }}</option>
                            @endforeach
                        </select>
                        <small class="field__hint" id="event-fund-help">Se sugerirá al registrar gastos. Cada pago conserva el fondo y la cobertura que elijas.</small>
                    </div>
                </div>
            </section>
            <section class="management-panel" aria-labelledby="event-limits">
                <h2 class="management-panel__title" id="event-limits">Límites por categoría <span class="field__optional">opcionales</span></h2>
                <p class="field__hint">Cada límite incluye todas sus subcategorías. Deja el importe en blanco para quitarlo.</p>
                <div class="form-grid">
                    @forelse($categories as $category)
                        @php
                            $id = $category->id;
                            $amount = $input($limits->get($id));
                        @endphp
                        <div class="field">
                            <label class="field__label" for="event-limit-{{ $id }}">{{ $category->name }}{{ $category->isArchived() ? ' · Archivada' : '' }}</label>
                            @if($category->isArchived())
                                <select class="field__control" id="event-limit-{{ $id }}" name="limits[{{ $id }}]" data-event-limit>
                                    <option value="{{ $amount }}">Mantener {{ $amount }} €</option>
                                    <option value="" @selected(! $value("limits.$id", $amount))>Quitar límite</option>
                                </select>
                            @else
                                <div class="money-field">
                                    <input class="field__control money-field__control" id="event-limit-{{ $id }}" name="limits[{{ $id }}]" data-event-limit
                                           inputmode="decimal" placeholder="Sin límite" value="{{ $value("limits.$id", $amount) }}">
                                    <span class="money-field__suffix">€</span>
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="field field--wide">El proyecto aún no tiene categorías de gasto activas.</p>
                    @endforelse
                </div>
            </section>
        </div>
        <aside class="fund-preview" aria-label="Resumen del evento">
            <div class="fund-preview__identity">
                @foreach($event::ICONS as $key => $label)
                    <span class="fund-card__icon" data-event-icon="{{ $key }}" @if($icon !== $key) hidden @endif><x-nav-icon :name="$key"/></span>
                @endforeach
                <strong data-event-name>{{ $event->name ?: 'Tu evento' }}</strong>
            </div>
            <div aria-live="polite" aria-atomic="true">
                <p class="eyebrow" data-event-state>Presupuesto total</p>
                <strong class="fund-preview__amount" data-event-total>—</strong>
                <p data-event-distribution></p>
                <p class="fund-preview__notice" data-event-notice hidden></p>
            </div>
            <small>Los límites sirven de aviso. No aumentan el presupuesto del evento ni impiden registrar gastos.</small>
            <button type="submit" class="button button--primary">{{ $event->exists ? 'Guardar cambios' : 'Crear evento' }}</button>
            <a class="button button--quiet" href="{{ $back }}">Cancelar</a>
        </aside>
    </form>
@endsection
