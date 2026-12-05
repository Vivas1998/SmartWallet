<label class="field"><span class="field__label">Concepto compartido</span>
    <input class="field__control" name="concept" maxlength="180" value="{{ $item?->concept ?? old('concept') }}" placeholder="Aportación a la casa" required>
</label>
<label class="field"><span class="field__label">Importe (€)</span>
    <input class="field__control" name="amount" inputmode="decimal" value="{{ $item ? number_format($item->amount_cents / 100, 2, ',', '') : old('amount') }}" placeholder="800,00" required>
</label>
