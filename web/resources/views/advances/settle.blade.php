@extends('layouts.app')

@section('title', $assume ? 'Asumir como gasto propio' : 'Compensar una aportación')

@section('content')
    @php
        $party = $advance->party;
        $payment = $advance->movement;
        $returnUrl = route('advances.show', [$project, $party, 'focus' => $advance->id]).'#advance-'.$advance->id;
        $oldText = fn ($key, $default = '') => is_scalar(old($key)) ? (string) old($key) : $default;
        $money = fn ($cents) => number_format($cents / 100, 2, ',', '.');
        $manual = $oldText('distribution') === 'manual' && ! $errors->has('snapshot');
        $consume = $assume || $oldText('consume_budget') === '1';
        $month = substr($today, 0, 7);
        $categoryId = $oldText('category_id', $assume ? (string) $payment->category_id : '');
        $subcategoryId = $oldText('subcategory_id', $assume ? (string) $payment->subcategory_id : '');
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ $returnUrl }}">← {{ $party->name }}</a>
            <p class="eyebrow">{{ $project->name }} · Adelantos</p>
            <h1 class="page-heading__title">Compensar adelanto</h1>
        </div>
    </header>
    <section class="collection" aria-label="{{ $assume ? 'Gasto propio' : 'Aportación pendiente' }}">
        <div class="collection__summary">
            <div>
                <h2>{{ $assume ? $payment->concept : $party->name }}</h2>
                <span>{{ $assume ? $party->name.' · '.$payment->occurred_on->format('d/m/Y') : $items->count().' '.($items->count() === 1 ? 'gasto pendiente' : 'gastos pendientes') }}</span>
            </div>
            <div class="collection__pending">
                <span>{{ $assume ? 'Por recuperar del gasto' : 'Por recuperar en la ficha' }}</span>
                <strong>{{ $money($pending) }} €</strong>
            </div>
        </div>
        @include('advances._methods', ['formUrl' => route('advances.collect', [$project, $advance]), 'mode' => $method])
        <p class="collection__hint">{{ $assume
            ? 'Elige qué parte del adelanto dejas de reclamar. Ese importe consumirá presupuesto en el mes que elijas. El pago original se conserva.'
            : 'Indica la aportación completa. Puedes cubrirla con varios adelantos de esta ficha. Si queda una diferencia, podrás registrar el pago cuando lo hagas.' }}</p>
        <form class="collection__form" method="post" action="{{ route('advances.settle.store', [$project, $advance, $method]) }}"
              data-settlement="{{ $method }}" data-pending="{{ $pending }}">
            @csrf
            <input type="hidden" name="request_id" value="{{ $requestId }}">
            <div class="collection__fields">
                @include('advances._settlement-fields', [
                    'amountLabel' => $assume ? 'Importe que asumes' : 'Aportación total',
                    'initial' => $assume ? $money($pending) : '',
                    'dateLabel' => $assume ? 'Fecha de la decisión' : 'Fecha de la aportación',
                    'start' => $items->first()->occurred_on,
                    'concept' => $assume ? 'Gasto propio · '.$payment->concept : 'Aportación a '.$party->name,
                ])
            </div>
            @unless ($assume)
                <section class="settlement" aria-labelledby="split-title">
                    <div class="settlement__heading">
                        <h3 id="split-title">Reparto entre adelantos</h3>
                        <label class="sr-only" for="distribution">Método de reparto</label>
                        <select id="distribution" class="field__control" name="distribution">
                            <option value="auto" @selected(! $manual)>Más antiguos primero</option>
                            <option value="manual" @selected($manual)>Reparto manual</option>
                        </select>
                    </div>
                    <p class="collection__hint" data-manual-hint hidden>Escribe cuánto usar de cada gasto. Déjalo vacío para excluirlo.</p>
                    <div class="settlement__rows">
                        @foreach ($items as $item)
                            <div class="settlement__row" data-part data-start="{{ $item->occurred_on }}" data-available="{{ $item->remaining }}">
                                <span>
                                    <strong>{{ $item->concept }}</strong>
                                    <small>{{ \Carbon\CarbonImmutable::parse($item->occurred_on)->format('d/m/Y') }} · Pendiente {{ $money($item->remaining) }} €</small>
                                </span>
                                <span class="settlement__part">
                                    <strong data-auto>—</strong>
                                    <span class="money-field" data-manual hidden>
                                        <label class="sr-only" for="part-{{ $item->id }}">Aplicar a {{ $item->concept }} del {{ $item->occurred_on }}</label>
                                        <input class="field__control money-field__control" id="part-{{ $item->id }}" name="parts[{{ $item->id }}]"
                                               inputmode="decimal" placeholder="0,00" value="{{ $manual ? $oldText('parts.'.$item->id) : '' }}" disabled>
                                        <span class="money-field__suffix">€</span>
                                    </span>
                                    <small data-left></small>
                                </span>
                            </div>
                        @endforeach
                    </div>
                </section>
                <label class="settlement__toggle">
                    <input type="checkbox" class="check__control" name="consume_budget" value="1" @checked($consume)>
                    <span><strong>Consumir presupuesto</strong><small>Se aplicará la aportación completa una sola vez, aunque pagues la diferencia otro día.</small></span>
                </label>
            @endunless
            <fieldset class="settlement__budget" data-budget @if (! $consume) disabled hidden @endif>
                <legend class="sr-only">Imputación al presupuesto</legend>
                <div class="field">
                    <label class="field__label" for="budget-month">Mes del presupuesto</label>
                    <input class="field__control" id="budget-month" type="month" name="budget_month" min="1000-01" max="{{ $month }}"
                           value="{{ $oldText('budget_month', $month) }}" required>
                </div>
                <div class="field">
                    <label class="field__label" for="budget-category">Categoría</label>
                    <select class="field__control" id="budget-category" name="category_id" required>
                        <option value="">Elige una categoría</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected($categoryId === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label class="field__label" for="budget-subcategory">Subcategoría</label>
                    <select class="field__control" id="budget-subcategory" name="subcategory_id">
                        <option value="">Sin subcategoría</option>
                        @foreach ($categories as $category)
                            @foreach ($category->children as $child)
                                <option value="{{ $child->id }}" data-parent="{{ $category->id }}" @selected($subcategoryId === (string) $child->id && $categoryId === (string) $category->id)>{{ $child->name }}</option>
                            @endforeach
                        @endforeach
                    </select>
                </div>
            </fieldset>
            <div aria-live="polite" aria-atomic="true">
                <p class="expense-advance__warning" id="settlement-warning" hidden></p>
                <dl class="expense-advance__preview" data-preview>
                    <div><dt>{{ $assume ? 'Asumes como gasto' : 'Se compensa' }}</dt><dd data-applied>—</dd></div>
                    <div><dt>Por recuperar</dt><dd data-remaining>—</dd></div>
                    <div><dt>{{ $assume ? 'Salida de cuenta' : 'Por pagar' }}</dt><dd data-due>—</dd></div>
                </dl>
                <p class="settlement__effect" data-effect>El saldo de tus cuentas se mantiene.</p>
            </div>
            <input type="hidden" name="snapshot" value="{{ $snapshot }}">
            <div class="collection__actions">
                <a class="button button--quiet" href="{{ $returnUrl }}">Cancelar</a>
                <button class="button button--primary" type="submit">{{ $assume ? 'Confirmar gasto propio' : 'Compensar aportación' }}</button>
            </div>
        </form>
    </section>
@endsection
