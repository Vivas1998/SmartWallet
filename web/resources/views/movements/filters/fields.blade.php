@php($value = fn ($key) => data_get($values, $key))
<div class="filter-panel__grid filter-panel__grid--movements">
    <div class="field"><label class="field__label" for="filter-type">Tipo</label><select class="field__control" id="filter-type" name="type"><option value="">Todos</option>@foreach (\App\Enums\MovementType::cases() as $type)<option value="{{ $type->value }}" @selected($value('type') === $type->value)>{{ $type->label() }}</option>@endforeach</select></div>
    <div class="field"><label class="field__label" for="filter-account">Cuenta</label><select class="field__control" id="filter-account" name="account"><option value="">Todas</option>@foreach ($accounts as $account)<option value="{{ $account->id }}" @selected((string) $value('account') === (string) $account->id)>{{ $account->name }}{{ $account->archived_at ? ' (archivada)' : '' }}</option>@endforeach</select></div>
    <div class="field"><label class="field__label" for="filter-category">Categoría</label><select class="field__control" id="filter-category" name="category"><option value="">Todas</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) $value('category') === (string) $category->id)>{{ $category->name }}{{ $category->archived_at ? ' (archivada)' : '' }}</option>@endforeach</select></div>
    <div class="field"><label class="field__label" for="filter-member">Miembro</label><select class="field__control" id="filter-member" name="member"><option value="">Todos</option>@foreach ($members as $member)<option value="{{ $member->id }}" @selected((string) $value('member') === (string) $member->id)>{{ $member->name }}</option>@endforeach</select></div>
    <div class="field filter-panel__wide"><label class="field__label" for="filter-tag">Etiqueta</label><select class="field__control" id="filter-tag" name="tag"><option value="">Todas</option>@foreach ($tags as $tag)<option value="{{ $tag->id }}" @selected((string) $value('tag') === (string) $tag->id)># {{ $tag->name }}{{ $tag->archived_at ? ' (archivada)' : '' }}</option>@endforeach</select></div>
@if($budgetFunds->isNotEmpty())
    <div class="field filter-panel__wide"><label class="field__label" for="filter-fund">Fondo</label><select class="field__control" id="filter-fund" name="fund"><option value="">Todos</option>@foreach ($budgetFunds as $fund)<option value="{{ $fund->id }}" @selected((string) $value('fund') === (string) $fund->id)>{{ $fund->name }}{{ $fund->archived_at ? ' (archivado)' : '' }}</option>@endforeach</select></div>
@endif
@if($budgetEvents->isNotEmpty())
    <div class="field filter-panel__wide"><label class="field__label" for="filter-event">Evento o viaje</label><select class="field__control" id="filter-event" name="event"><option value="">Todos</option>@foreach ($budgetEvents as $event)<option value="{{ $event->id }}" @selected((string) $value('event') === (string) $event->id)>{{ $event->name }} · {{ $event->starts_on->format('m/Y') }}{{ $event->archived_at ? ' (archivado)' : '' }}</option>@endforeach</select></div>
@endif
    <div class="field filter-panel__wide">
        <label class="field__label" for="filter-advance-party">Persona o entidad</label>
        <select class="field__control" id="filter-advance-party" name="advance_party">
            <option value="">Todas las fichas</option>
            @foreach ($advanceParties as $party)
                <option value="{{ $party->id }}" @selected((int) $value('advance_party') === $party->id)>{{ $party->name }}{{ $party->archived_at ? ' (archivada)' : '' }}</option>
            @endforeach
        </select>
    </div>
    <div class="field filter-panel__wide">
        <label class="field__label" for="filter-advance-state">Estado del gasto</label>
        <select class="field__control" id="filter-advance-state" name="advance_state">
            <option value="">Todos los estados</option>
            @foreach ($advanceStates as $state => $label)
                <option value="{{ $state }}" @selected($value('advance_state') === $state)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    @unless ($editing)
        <div class="field"><label class="field__label" for="filter-from">Desde <span class="field__optional">opcional</span></label><input class="field__control" id="filter-from" name="from" type="date" value="{{ $value('from') }}"></div>
        <div class="field"><label class="field__label" for="filter-to">Hasta <span class="field__optional">opcional</span></label><input class="field__control" id="filter-to" name="to" type="date" value="{{ $value('to') }}"></div>
    @endunless
    <div class="field filter-panel__search"><label class="field__label" for="filter-search">Buscar concepto</label><input class="field__control" id="filter-search" name="search" maxlength="180" value="{{ $value('search') }}"></div>
    @unless ($editing)
        <button class="button button--secondary filter-panel__button" type="submit">Aplicar filtros</button>
    @endunless
</div>
@if ($customFieldDefinitions->isNotEmpty())
    <details class="custom-filter-panel" @if($hasCustomFilters) open @endif>
        <summary><strong>Filtros de información adicional</strong><small>Texto contenido, intervalos y valores sí/no</small></summary>
        <div class="custom-filter-panel__grid">
            @foreach ($customFieldDefinitions as $definition)
                <fieldset class="custom-filter-field">
                    <legend>{{ $definition->name }}@if($definition->isArchived()) <span class="field__optional">archivado</span>@endif</legend>
                    @if ($definition->type === \App\Enums\CustomFieldType::Text)
                        <label class="field"><span class="field__label">Contiene</span><input class="field__control" name="custom_filters[{{ $definition->id }}][value]" value="{{ $value('custom_filters.'.$definition->id.'.value') }}" maxlength="255"></label>
                    @elseif ($definition->type === \App\Enums\CustomFieldType::Number)
                        <div class="custom-filter-field__range"><label class="field"><span class="field__label">Mínimo</span><input class="field__control" name="custom_filters[{{ $definition->id }}][min]" value="{{ $value('custom_filters.'.$definition->id.'.min') }}" inputmode="decimal"></label><label class="field"><span class="field__label">Máximo</span><input class="field__control" name="custom_filters[{{ $definition->id }}][max]" value="{{ $value('custom_filters.'.$definition->id.'.max') }}" inputmode="decimal"></label></div>
                    @elseif ($definition->type === \App\Enums\CustomFieldType::Date)
                        <div class="custom-filter-field__range"><label class="field"><span class="field__label">Desde</span><input class="field__control" name="custom_filters[{{ $definition->id }}][from]" value="{{ $value('custom_filters.'.$definition->id.'.from') }}" type="date"></label><label class="field"><span class="field__label">Hasta</span><input class="field__control" name="custom_filters[{{ $definition->id }}][to]" value="{{ $value('custom_filters.'.$definition->id.'.to') }}" type="date"></label></div>
                    @else
                        <label class="field"><span class="field__label">Valor</span><select class="field__control" name="custom_filters[{{ $definition->id }}][value]"><option value="">Cualquiera</option><option value="1" @selected($value('custom_filters.'.$definition->id.'.value') === '1')>Sí</option><option value="0" @selected($value('custom_filters.'.$definition->id.'.value') === '0')>No</option></select></label>
                    @endif
                </fieldset>
            @endforeach
        </div>
    </details>
@endif
