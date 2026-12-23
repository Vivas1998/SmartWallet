<fieldset class="simulator__change" data-row>
    <legend>Cambio <span data-number>{{ $index + 1 }}</span></legend>
    <div class="simulator__fields">
        <label class="field simulator__wide"><span class="field__label">Concepto</span>
            <input class="field__control" name="changes[{{ $index }}][name]" maxlength="100" required placeholder="Ej. Subida de alquiler" value="{{ $change['name'] ?? '' }}">
        </label>
        <label class="field"><span class="field__label">Tipo de cambio</span>
            <select class="field__control" name="changes[{{ $index }}][kind]" data-kind>
                @foreach(\App\Http\Requests\ScenarioRequest::KINDS as $value => $label)
                    <option value="{{ $value }}" @selected(($change['kind'] ?? 'expense') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="field"><span class="field__label">Importe (€)</span>
            <input class="field__control" inputmode="decimal" name="changes[{{ $index }}][amount]" required value="{{ $change['amount'] ?? '' }}" placeholder="0,00">
        </label>
        <label class="field"><span class="field__label">Fecha de inicio</span>
            <input class="field__control" type="date" name="changes[{{ $index }}][start_on]" data-start required value="{{ $change['start_on'] ?? '' }}">
        </label>
        <label class="field" data-for="flow"><span class="field__label">Variación</span>
            <select class="field__control" name="changes[{{ $index }}][direction]">
                <option value="increase">Aumentar</option>
                <option value="decrease" @selected(($change['direction'] ?? '') === 'decrease')>Reducir</option>
            </select>
        </label>
        <label class="field" data-for="flow"><span class="field__label">Frecuencia</span>
            <select class="field__control" name="changes[{{ $index }}][frequency]" data-frequency>
                <option value="monthly">Cada mes</option>
                <option value="once" @selected(($change['frequency'] ?? '') === 'once')>Una vez</option>
            </select>
        </label>
        <label class="field" data-for="monthly"><span class="field__label">Fin opcional</span>
            <input class="field__control" type="date" name="changes[{{ $index }}][end_on]" data-end value="{{ $change['end_on'] ?? '' }}">
        </label>
        <label class="field" data-for="loan"><span class="field__label">TIN anual (%)</span>
            <input class="field__control" inputmode="decimal" name="changes[{{ $index }}][rate]" required placeholder="Ej. 3,50" value="{{ $change['rate'] ?? '' }}">
        </label>
        <label class="field" data-for="loan"><span class="field__label">Plazo en meses</span>
            <input class="field__control" type="number" min="1" max="600" name="changes[{{ $index }}][term_months]" required value="{{ $change['term_months'] ?? '' }}">
        </label>
        <label class="field simulator__wide" data-for="repayment"><span class="field__label">Crédito en curso</span>
            <select class="field__control" name="changes[{{ $index }}][loan_id]" required>
                <option value="">{{ $loans->isEmpty() ? 'Sin créditos disponibles' : 'Elige un crédito' }}</option>
                @foreach($loans as $id => $name)
                    <option value="{{ $id }}" @selected((string) ($change['loan_id'] ?? '') === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <p class="simulator__hint simulator__full" data-for="loan">El importe se recibe el día indicado y la primera cuota llega al mes siguiente. Si financias una compra, añade también el gasto.</p>
        <p class="simulator__hint simulator__full" data-for="repayment">Se mantiene la cuota y se acorta el plazo. Incluye la cuota habitual en la referencia de partida.</p>
        <p class="simulator__hint simulator__full" data-for="savings">Apartar dinero reduce el disponible para gastar y conserva el saldo conjunto de tus cuentas.</p>
    </div>
    <button class="text-link simulator__remove" type="button" data-remove>Quitar cambio</button>
</fieldset>
