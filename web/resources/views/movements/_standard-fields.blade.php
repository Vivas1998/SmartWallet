@php
    $retry = session()->hasOldInput('type');
    $value = fn ($key, $fallback = '') => old($key, $defaults[$key] ?? $fallback);
    $rememberAmount = $template && ($retry ? old('remember_amount') : $favorite && isset($defaults['amount']));
    $rememberNotes = $template && ($retry ? old('remember_notes') : $favorite && filled($defaults['notes'] ?? null));
    $rememberFields = $template && $favorite && ! $retry ? array_keys($defaults['custom_fields']) : (array) old('remember_fields', []);
@endphp

@if ($unavailable)
    <div class="alert alert--warning" role="alert">
        <p class="alert__title">{{ isset($draft) ? 'Revisa el borrador antes de continuar' : 'Revisa el favorito antes de continuar' }}</p>
        <p>Hay datos que ya no están disponibles ({{ implode(', ', $unavailable) }}). Vuelve a elegirlos o revisa los campos que han quedado vacíos.</p>
    </div>
@endif

<section class="wizard__section">
    <span class="wizard__step" aria-hidden="true">1</span>
    <div class="wizard__content">
        <h2 class="wizard__title">Datos principales</h2>
        <p class="wizard__intro">{{ $template ? 'Puedes dejar el importe en blanco y completarlo al usar el favorito.' : 'Escribe el importe en positivo. El tipo indica si entra o sale.' }}</p>
        <div class="form-grid">
            @if ($template)
                <div class="field">
                    <label class="field__label" for="favorite-name">Nombre del favorito</label>
                    <input class="field__control" id="favorite-name" name="name" maxlength="120" value="{{ old('name', $favorite?->name ?? $defaults['concept'] ?? '') }}" placeholder="Ej. Frutería" required>
                </div>
            @endif
            <div class="field">
                <label class="field__label" for="movement-type">Tipo</label>
                <select class="field__control" id="movement-type" name="type" data-movement-type required>
                    <option value="expense" @selected($value('type', 'expense') === 'expense')>Gasto</option>
                    <option value="income" @selected($value('type') === 'income')>Ingreso</option>
                </select>
            </div>
            <div class="field">
                <label class="field__label" for="movement-amount">Importe</label>
                <div class="money-field"><input class="field__control money-field__control" id="movement-amount" name="amount" inputmode="decimal" value="{{ $value('amount') }}" placeholder="0,00" @required(! $template || $rememberAmount)><span class="money-field__suffix">€</span></div>
                @if ($template)
                    <label class="check">
                        <input class="check__control" type="checkbox" name="remember_amount" value="1" @checked($rememberAmount)>
                        <span class="check__label">Recordar importe</span>
                    </label>
                @endif
            </div>
            @unless ($template)
                <div class="field">
                    <label class="field__label" for="movement-date">Fecha</label>
                    <input class="field__control" id="movement-date" name="occurred_on" type="date" max="{{ $today }}" value="{{ old('occurred_on', $draft ? ($defaults['occurred_on'] ?? '') : $today) }}" required>
                </div>
            @endunless
            <div class="field">
                <label class="field__label" for="movement-concept">Concepto</label>
                <input class="field__control" id="movement-concept" name="concept" value="{{ $value('concept') }}" maxlength="180" placeholder="Ej. Compra semanal" required>
            </div>
        </div>
    </div>
</section>

<section class="wizard__section">
    <span class="wizard__step" aria-hidden="true">2</span>
    <div class="wizard__content">
        <h2 class="wizard__title">Clasificación y cuenta</h2>
        <p class="wizard__intro">La subcategoría es opcional y se adapta a la categoría principal.</p>
        <div class="form-grid">
            <div class="field">
                <label class="field__label" for="movement-category">Categoría</label>
                <select class="field__control" id="movement-category" name="category_id" data-movement-category required>
                    <option value="">Selecciona una categoría</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" data-category-type="{{ $category->type->value }}" @selected((string) $value('category_id') === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label class="field__label" for="movement-subcategory">Subcategoría <span class="field__optional">opcional</span></label>
                <select class="field__control" id="movement-subcategory" name="subcategory_id" data-movement-subcategory>
                    <option value="">Sin subcategoría</option>
                    @foreach ($categories as $category)
                        @foreach ($category->children as $subcategory)
                            <option value="{{ $subcategory->id }}" data-parent-id="{{ $category->id }}" data-category-type="{{ $subcategory->type->value }}" @selected((string) $value('subcategory_id') === (string) $subcategory->id)>{{ $subcategory->name }}</option>
                        @endforeach
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label class="field__label" for="movement-account">Cuenta</label>
                <select class="field__control" id="movement-account" name="financial_account_id" data-movement-account required>
                    <option value="">Selecciona una cuenta</option>
                    @foreach ($accounts as $account)
                        <option value="{{ $account->id }}" data-account-type="{{ $account->type->value }}" @unless ($template) data-balance="{{ $account->currentBalanceCents() }}" @endunless @selected((string) $value('financial_account_id') === (string) $account->id)>{{ $account->name }} · {{ $account->type->label() }}</option>
                    @endforeach
                </select>
                @unless ($template)
                    <output class="favorite-balance" data-balance-preview for="movement-amount movement-type movement-account" aria-live="polite"></output>
                @endunless
            </div>
            <div class="field">
                <label class="field__label" for="movement-payer">Pagado o recibido por</label>
                <select class="field__control" id="movement-payer" name="paid_by_user_id" required>
                    <option value="">Selecciona un miembro</option>
                    @foreach ($members as $member)
                        <option value="{{ $member->id }}" @selected((string) $value('paid_by_user_id', auth()->id()) === (string) $member->id)>{{ $member->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field field--wide">
                <label class="field__label" for="movement-notes">Notas <span class="field__optional">opcional</span></label>
                <textarea class="field__control field__control--textarea" id="movement-notes" name="notes" maxlength="5000">{{ $value('notes') }}</textarea>
                @if ($template)
                    <label class="check">
                        <input class="check__control" type="checkbox" name="remember_notes" value="1" @checked($rememberNotes)>
                        <span class="check__label">Reutilizar estas notas</span>
                    </label>
                @endif
            </div>
            @unless ($template)
                @include('movements._advance')
            @endunless
            @include('movements._event')
            @if ($template)
                @if($budgetFunds->isNotEmpty())
                    <div class="field field--wide fund-payment" data-favorite-fund>
                        <label class="field__label" for="favorite-fund">Fondo habitual <span class="field__optional">opcional</span></label>
                        <select class="field__control" id="favorite-fund" name="fund_id">
                            <option value="">Sin fondo</option>
                            @foreach($budgetFunds as $fund)
                                <option value="{{ $fund->id }}" @selected($value('fund_id') == $fund->id)>{{ $fund->name }}</option>
                            @endforeach
                        </select>
                        <small class="field__hint">Al usar el favorito se propondrá el ciclo vigente. La cobertura se calcula al guardar el gasto.</small>
                    </div>
                @endif
            @else
                @include('movements._fund')
            @endif
            @include('movements._tags', ['selectedTagIds' => $retry ? [] : $defaults['tag_ids']])
            @unless ($template)
                @include('movements._calendar-toggle', ['movement' => null])
            @endunless
            @include('movements._custom-fields')
        </div>
    </div>
</section>
