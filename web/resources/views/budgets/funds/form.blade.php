@extends('layouts.app')

@section('title', ($fund->exists ? 'Editar fondo' : 'Nuevo fondo').' de '.$project->name)

@section('content')
    @php
        $period = [$project, 'month' => $month->format('Y-m')];
        $back = route('budgets.funds.index', $period);
        $url = $fund->exists ? route('budgets.funds.update', [$project, $fund, 'month' => $month->format('Y-m')]) : route('budgets.funds.store', $period);
        $input = fn (?int $cents) => is_null($cents) ? '' : intdiv($cents, 100).','.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
        $interval = $fund->interval_months;
        $frequency = old('frequency', ! $interval ? 'once' : (isset($fund::INTERVALS[$interval]) ? $interval : 'custom'));
        $start = ($cycle?->start_month ?? $today)->format('Y-m');
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ $back }}">← Fondos</a>
            <h1 class="page-heading__title">{{ $fund->exists ? 'Editar fondo' : 'Nuevo fondo' }}</h1>
            <p class="page-heading__intro">Planifica un pago sin mover dinero entre tus cuentas.</p>
        </div>
    </header>
    @include('budgets._tabs')

    <form class="fund-form" action="{{ $url }}" method="post" data-fund-form
          data-next="{{ $nextMonth?->format('Y-m') }}" data-current="{{ $today->format('Y-m') }}" data-counted="{{ $alreadyCounted }}">
        @csrf
        @if($fund->exists)
            @method('PATCH')
            <input type="hidden" name="cycle_id" value="{{ $cycle->id }}">
        @endif
        <div class="fund-form__fields">
            <section class="management-panel" aria-labelledby="fund-definition">
                <h2 class="management-panel__title" id="fund-definition">Datos del fondo</h2>
                <div class="form-grid">
                    <div class="field field--wide">
                        <label class="field__label" for="fund-name">Nombre</label>
                        <input class="field__control" id="fund-name" name="name" maxlength="120" required
                               value="{{ old('name', $fund->name) }}" placeholder="Seguro del coche">
                    </div>
                    <div class="field">
                        <label class="field__label" for="fund-icon">Icono</label>
                        <select class="field__control" id="fund-icon" name="icon" required>
                            @foreach($fund::ICONS as $key => $label)
                                <option value="{{ $key }}" @selected(old('icon', $fund->icon ?? 'wallet') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="field__label" for="fund-color">Color</label>
                        <input class="field__control field__control--color" id="fund-color" name="color" type="color" value="{{ old('color', $fund->color ?? '#147d68') }}" required>
                    </div>
                    <div class="field">
                        <label class="field__label" for="fund-category">Categoría de gasto</label>
                        <select class="field__control" id="fund-category" name="category_id">
                            <option value="">Sin categoría</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('category_id', $fund->category_id) == $category->id)>{{ $category->name }}{{ $category->isArchived() ? ' · archivada' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="field__label" for="fund-subcategory">Subcategoría</label>
                        <select class="field__control" id="fund-subcategory" name="subcategory_id">
                            <option value="">Sin subcategoría</option>
                            @foreach($categories as $category)
                                @foreach($category->children as $child)
                                    @continue($category->isArchived() && $child->id !== $fund->subcategory_id)
                                    <option value="{{ $child->id }}" data-parent="{{ $category->id }}"
                                            @selected(old('subcategory_id', $fund->subcategory_id) == $child->id)>{{ $child->name }}{{ $child->isArchived() ? ' · archivada' : '' }}</option>
                                @endforeach
                            @endforeach
                        </select>
                    </div>
                </div>
            </section>
            <section class="management-panel" aria-labelledby="fund-cycle">
                <h2 class="management-panel__title" id="fund-cycle">Objetivo y vencimiento</h2>
                @if($locked)
                    <p class="field__hint">El ciclo tiene reservas o pagos. Se mantienen el inicio y el saldo inicial para conservar el historial.</p>
                @endif
                <div class="form-grid">
                    <div class="field">
                        <label class="field__label" for="fund-target">Importe objetivo</label>
                        <div class="money-field">
                            <input class="field__control money-field__control" id="fund-target" name="target" required inputmode="decimal"
                                   placeholder="480,00" value="{{ old('target', $input($cycle?->target_cents)) }}">
                            <span class="money-field__suffix">€</span>
                        </div>
                    </div>
                    <div class="field">
                        <label class="field__label" for="fund-opening">Saldo inicial</label>
                        <div class="money-field">
                            <input class="field__control money-field__control" id="fund-opening" name="opening" inputmode="decimal" @readonly($locked)
                                   value="{{ $locked ? $input($cycle->opening_cents) : old('opening', $input($cycle?->opening_cents ?? 0)) }}" aria-describedby="opening-help">
                            <span class="money-field__suffix">€</span>
                        </div>
                        <small class="field__hint" id="opening-help">Importe reservado al crear el ciclo. Los traspasos posteriores se suman en el historial.</small>
                    </div>
                    <div class="field">
                        <label class="field__label" for="fund-start">Mes de inicio</label>
                        <input class="field__control" type="month" id="fund-start" name="start_month" required @readonly($locked)
                               value="{{ $locked ? $start : old('start_month', $start) }}">
                    </div>
                    <div class="field">
                        <label class="field__label" for="fund-due">Fecha de vencimiento</label>
                        <input class="field__control" type="date" id="fund-due" name="due_on" required value="{{ old('due_on', $cycle?->due_on->toDateString()) }}">
                    </div>
                    <div class="field">
                        <label class="field__label" for="fund-frequency">Periodicidad del pago</label>
                        <select class="field__control" id="fund-frequency" name="frequency" required>
                            <option value="once" @selected($frequency === 'once')>Pago único</option>
                            @foreach($fund::INTERVALS as $months => $label)
                                <option value="{{ $months }}" @selected($frequency == $months)>{{ $label }}</option>
                            @endforeach
                            <option value="custom" @selected($frequency === 'custom')>Personalizada</option>
                        </select>
                    </div>
                    <div class="field" data-fund-custom>
                        <label class="field__label" for="fund-interval">Meses entre pagos</label>
                        <input class="field__control" type="number" id="fund-interval" name="interval_months" min="1" max="65535"
                               value="{{ old('interval_months', $frequency === 'custom' ? $interval : '') }}">
                    </div>
                    <div class="field">
                        <label class="field__label" for="fund-monthly">Cuota mensual fija <span class="field__optional">opcional</span></label>
                        <div class="money-field">
                            <input class="field__control money-field__control" id="fund-monthly" name="monthly" inputmode="decimal"
                                   aria-describedby="quota-help" placeholder="Calcular cuota" value="{{ old('monthly', $input($cycle?->monthly_cents)) }}">
                            <span class="money-field__suffix">€</span>
                        </div>
                        <small class="field__hint" id="quota-help">Déjala vacía para repartir el pendiente hasta el mes de vencimiento incluido.</small>
                    </div>
                    <div class="field field--wide" data-fund-renew>
                        <label class="fund-form__check">
                            <input type="checkbox" name="auto_renew" value="1" @checked(old('auto_renew', ! session()->hasOldInput() && $fund->auto_renew))>
                            Renovar el fondo automáticamente al finalizar el ciclo
                        </label>
                        <small class="field__hint">El siguiente ciclo empieza el día 1 del mes posterior al vencimiento. El sobrante se conserva en el ciclo anterior.</small>
                    </div>
                </div>
            </section>
        </div>
        <aside class="fund-preview" aria-label="Previsión del fondo">
            <div class="fund-preview__identity">
                @foreach($fund::ICONS as $key => $label)
                    <span class="fund-card__icon" data-fund-icon="{{ $key }}" @if(old('icon', $fund->icon ?? 'wallet') !== $key) hidden @endif><x-nav-icon :name="$key"/></span>
                @endforeach
                <strong data-fund-name>{{ $fund->name ?: 'Tu fondo' }}</strong>
            </div>
            <div aria-live="polite" aria-atomic="true">
                <p class="eyebrow">Cuota prevista</p>
                <strong class="fund-preview__amount" data-fund-quota>—</strong>
                <p data-fund-description>Indica el objetivo y las fechas para calcular la cuota.</p>
                <p class="fund-preview__notice" data-fund-notice hidden></p>
            </div>
            <small>El planificador reserva la cuota al comenzar cada mes. Si ya empezó el ciclo, procesará las cuotas pendientes en su próxima ejecución.</small>
            <button type="submit" class="button button--primary">{{ $fund->exists ? 'Guardar cambios' : 'Crear fondo' }}</button>
            <a class="button button--quiet" href="{{ $back }}">Cancelar</a>
        </aside>
    </form>
@endsection
