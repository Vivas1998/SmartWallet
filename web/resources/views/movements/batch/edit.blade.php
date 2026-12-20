<form class="batch-panel" data-batch-form>
    <p class="eyebrow">Edición en lote · {{ $rows->count() }} {{ $rows->count() === 1 ? 'movimiento' : 'movimientos' }}</p>
    <h2 class="batch-panel__title" tabindex="-1">Elegir cambios</h2>
    <p class="batch-panel__intro">Solo se propondrán los cambios que indiques. Podrás revisarlos antes de continuar.</p>
    <details class="batch-panel__group">
        <summary>Ver la selección</summary>
        <ul class="batch-panel__selection">
            @foreach ($rows as $row)
                <li>{{ $row->occurred_on->format('d/m/Y') }} · {{ $row->concept }} · {{ $row->type->label() }} de {{ $row->formattedAmount() }}</li>
            @endforeach
        </ul>
    </details>

    @if($events->isNotEmpty() || $cycles->isNotEmpty() || $hasEvent || $hasCycle)
        <h3 class="batch-panel__section">Evento y fondo</h3>
        <div class="batch-panel__grid">
            @if($events->isNotEmpty() || $hasEvent)
                <label class="field">
                    <span class="field__label">Evento o viaje</span>
                    <select class="field__control" name="changes[event_id]">
                        <option value="">Mantener cada evento</option>
                        @if($hasEvent)<option value="clear">Quitar evento</option>@endif
                        @foreach($events as $event)
                            <option value="{{ $event->id }}">{{ $event->name }} · {{ $event->starts_on->format('d/m/Y') }}{{ $event->fund && ! $event->fund->archived_at ? ' · Fondo sugerido · '.$event->fund->name : '' }}</option>
                        @endforeach
                    </select>
                    <small class="field__hint">Incluye compras de otras fechas. Al cambiar o quitar el evento se actualiza su etiqueta.</small>
                </label>
            @endif
            @if($cycles->isNotEmpty() || $hasCycle)
                <label class="field">
                    <span class="field__label">Pagar con un fondo</span>
                    <select class="field__control" name="changes[fund_cycle_id]">
                        <option value="">Mantener cada fondo</option>
                        @if($hasCycle)<option value="clear">Quitar fondo</option>@endif
                        @foreach($cycles as $cycle)
                            <option value="{{ $cycle->id }}">{{ $cycle->fund->name }} · {{ $cycle->start_month->format('m/Y') }} – {{ $cycle->due_on->format('m/Y') }}</option>
                        @endforeach
                    </select>
                    <small class="field__hint">Solo aparecen ciclos compatibles con todas las fechas. El saldo libre se asigna primero a las compras más antiguas.</small>
                </label>
            @endif
        </div>
    @endif
    @if ($mixed)
        <p class="batch-panel__note">Has seleccionado gastos e ingresos. Solo están disponibles las cuentas, los miembros, las etiquetas y los campos compatibles con ambos tipos.</p>
    @endif
    <div class="batch-panel__grid">
        @unless ($mixed)
            <label class="field">
                <span class="field__label">Categoría</span>
                <select class="field__control" name="changes[category_id]" data-batch-category>
                    <option value="">Sin cambios</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" data-clears="{{ $rows->contains(fn ($row) => $row->subcategory_id && $row->category_id !== $category->id) ? 1 : 0 }}">{{ $category->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field">
                <span class="field__label">Subcategoría</span>
                <select class="field__control" name="changes[subcategory_id]" data-batch-child
                        data-current="{{ $currentCategories->count() === 1 ? $currentCategories->first() : '' }}">
                    <option value="">Sin cambios</option>
                    <option value="clear">Quitar subcategoría</option>
                    @foreach ($categories as $category)
                        @foreach ($category->children as $child)
                            <option value="{{ $child->id }}" data-parent="{{ $category->id }}">{{ $child->name }}</option>
                        @endforeach
                    @endforeach
                </select>
            </label>
        @endunless
        <label class="field">
            <span class="field__label">Cuenta</span>
            <select class="field__control" name="changes[financial_account_id]">
                <option value="">Sin cambios</option>
                @foreach ($accounts as $account)
                    <option value="{{ $account->id }}">{{ $account->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="field">
            <span class="field__label">Pagado o recibido por</span>
            <select class="field__control" name="changes[paid_by_user_id]">
                <option value="">Sin cambios</option>
                @foreach ($members as $member)
                    <option value="{{ $member->id }}">{{ $member->name }}</option>
                @endforeach
            </select>
        </label>
    </div>
    @unless ($mixed)
        <p class="batch-panel__note" data-batch-warning role="status" hidden>Se retirarán las subcategorías que no pertenezcan a la nueva categoría. Puedes elegir otra subcategoría para todo el lote.</p>
        @if ($currentCategories->count() > 1)
            <p class="batch__hint">Para asignar una subcategoría a todos, elige primero una categoría común.</p>
        @endif
    @endunless
    @if ($tags->isNotEmpty())
        <details class="batch-panel__group">
            <summary>Etiquetas</summary>
            <div class="batch-panel__grid">
                @foreach ($tags as $tag)
                    <label class="field">
                        <span class="field__label"># {{ $tag->name }}</span>
                        <select class="field__control" name="changes[tags][{{ $tag->id }}]">
                            <option value="">Sin cambios</option>
                            <option value="add">Añadir</option>
                            @if ($assignedTags->contains($tag->id))
                                <option value="remove">Quitar</option>
                            @endif
                        </select>
                    </label>
                @endforeach
            </div>
        </details>
    @endif
    @if ($fields->isNotEmpty())
        <details class="batch-panel__group">
            <summary>Información adicional</summary>
            <div class="batch-panel__grid">
                @foreach ($fields as $field)
                    <div class="field" data-batch-field>
                        <label class="field__label" for="batch-mode-{{ $field->id }}">{{ $field->name }}</label>
                        <select class="field__control" name="changes[fields][{{ $field->id }}][action]" id="batch-mode-{{ $field->id }}">
                            <option value="">Sin cambios</option>
                            <option value="set">Establecer</option>
                            <option value="clear">Vaciar</option>
                        </select>
                        @if ($field->type === \App\Enums\CustomFieldType::Boolean)
                            <select class="field__control" name="changes[fields][{{ $field->id }}][value]" aria-label="Valor de {{ $field->name }}" data-batch-value disabled hidden>
                                <option value="">Elige un valor</option>
                                <option value="1">Sí</option>
                                <option value="0">No</option>
                            </select>
                        @else
                            <input class="field__control" name="changes[fields][{{ $field->id }}][value]" aria-label="Valor de {{ $field->name }}"
                                   type="{{ $field->type === \App\Enums\CustomFieldType::Date ? 'date' : 'text' }}" maxlength="255"
                                   @if ($field->type === \App\Enums\CustomFieldType::Number) inputmode="decimal" @endif data-batch-value disabled hidden>
                        @endif
                    </div>
                @endforeach
            </div>
        </details>
    @endif
    <div class="batch__buttons">
        <button type="button" class="button button--quiet" data-batch-cancel>Cancelar lote</button>
        <button type="button" class="button button--secondary" data-batch-back>Volver a la selección</button>
        <button type="submit" class="button button--primary">Revisar cambios</button>
    </div>
</form>
