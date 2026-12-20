@php
    $locked = $appliedCents > 0;
    $enabled = $locked || in_array(old('has_advance', $defaults['has_advance'] ?? ($advance ? '1' : '0')), [true, 1, '1'], true);
    $partyId = $locked ? $advance->party_id : old('advance_party_id', $defaults['advance_party_id'] ?? $advance?->party_id ?? ($advanceParties->isEmpty() ? 'new' : ''));
    $partyId = is_scalar($partyId) ? (string) $partyId : '';
    $expected = old('advance_amount', $defaults['advance_amount'] ?? ($advance ? number_format($advance->amount_cents / 100, 2, ',', '.') : ''));
    $name = old('advance_party_name', $defaults['advance_party_name'] ?? '');
@endphp
<fieldset class="expense-advance field--wide" data-expense-advance
          data-applied="{{ $appliedCents }}" data-refunded="{{ $refundedCents }}">
    <legend class="sr-only">Adelanto de un gasto</legend>
    @if (isset($movement))
        <input type="hidden" name="advance_original" value="{{ $advance?->editKey() ?? 'none' }}">
    @endif
    <input type="hidden" name="has_advance" value="{{ $locked ? '1' : '0' }}">
    <label class="expense-advance__toggle">
        <input class="check__control" type="checkbox" name="has_advance" value="1" data-advance-check
               aria-controls="expense-advance-fields" @checked($enabled) @disabled($locked)>
        <span>
            <strong>He adelantado dinero</strong>
            <small>La cuenta registra el pago completo. Solo tu parte consume presupuesto.</small>
        </span>
    </label>
    @if ($advance && ! $locked)
        <p class="expense-advance__notice" data-advance-remove hidden>Al guardar, todo el pago pasará a ser gasto propio. Se conservarán el movimiento y sus devoluciones.</p>
    @endif
    <div id="expense-advance-fields" class="expense-advance__body" data-advance-fields>
        @if ($locked)
            <p class="expense-advance__notice">Ya se han aplicado {{ number_format($appliedCents / 100, 2, ',', '.') }} €.
                Puedes corregir el importe respetando ese mínimo. Para cambiar de persona o quitar el adelanto, primero hay que anular las compensaciones.</p>
        @endif
        <div class="expense-advance__grid">
            <div class="field">
                <label class="field__label" for="advance-party">Persona o entidad</label>
                @if ($locked)
                    <input type="hidden" name="advance_party_id" value="{{ $partyId }}">
                @endif
                <select id="advance-party" class="field__control" data-advance-party
                        @if ($locked) disabled @else name="advance_party_id" @endif>
                    <option value="">Selecciona una persona o entidad</option>
                    @foreach ($advanceParties as $party)
                        <option value="{{ $party->id }}" @selected($partyId === (string) $party->id)>{{ $party->name }}{{ $party->archived_at ? ' (archivada)' : '' }}</option>
                    @endforeach
                    @unless ($locked)
                        <option value="new" @selected($partyId === 'new')>+ Nueva persona o entidad</option>
                    @endunless
                </select>
                <div class="field" data-advance-name-field>
                    <label class="field__label" for="advance-name">Nombre de la nueva ficha</label>
                    <input class="field__control" id="advance-name" name="advance_party_name" maxlength="120" autocomplete="off"
                           value="{{ is_string($name) ? $name : '' }}" placeholder="Ej. Juan o Cuenta común">
                    <small class="field__hint">Se guardará en este proyecto sin darle acceso.</small>
                </div>
            </div>
            <div class="field">
                <div class="field__label-row">
                    <label class="field__label" for="advance-amount">Importe adelantado</label>
                    <button class="expense-advance__max" type="button" data-advance-max hidden>{{ $refundedCents ? 'Usar máximo' : 'Usar total' }}</button>
                </div>
                <div class="money-field">
                    <input id="advance-amount" class="field__control money-field__control" name="advance_amount"
                           inputmode="decimal" value="{{ is_scalar($expected) ? $expected : '' }}" placeholder="0,00" aria-describedby="advance-warning">
                    <span class="money-field__suffix">€</span>
                </div>
            </div>
        </div>
        @if ($refundedCents)
            <p class="expense-advance__notice">El comercio ya ha devuelto {{ number_format($refundedCents / 100, 2, ',', '.') }} €.
                Esa parte debe quedar fuera del adelanto. Las devoluciones reducen el gasto en el mes en que se reciben.</p>
        @endif
        <div aria-live="polite" aria-atomic="true">
            <p class="expense-advance__warning" id="advance-warning" hidden></p>
            <dl class="expense-advance__preview" data-advance-preview hidden>
                <div><dt>Pago total</dt><dd data-advance-paid></dd></div>
                <div><dt>Por recuperar</dt><dd data-advance-pending></dd></div>
                <div><dt>{{ isset($fundCycles) && $fundCycles->isNotEmpty() ? 'Tu parte' : 'Consume presupuesto' }}</dt><dd data-advance-own></dd></div>
            </dl>
        </div>
        <noscript>Indica la persona y el importe que esperas recuperar. El gasto propio es el total pagado menos el adelanto.</noscript>
    </div>
</fieldset>
