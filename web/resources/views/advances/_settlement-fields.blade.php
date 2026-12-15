<div class="field">
    <label class="field__label" for="settlement-amount">{{ $amountLabel }}</label>
    <div class="money-field">
        <input class="field__control money-field__control" id="settlement-amount" name="amount" required inputmode="decimal"
               aria-describedby="settlement-warning" value="{{ $oldText('amount', $initial) }}" placeholder="0,00">
        <span class="money-field__suffix">€</span>
    </div>
</div>
<div class="field">
    <label class="field__label" for="settlement-date">{{ $dateLabel }}</label>
    <input class="field__control" id="settlement-date" name="occurred_on" type="date" min="{{ $start }}"
           max="{{ $today }}" value="{{ $oldText('occurred_on', $today) }}" required>
</div>
<div class="field field--wide">
    <label class="field__label" for="settlement-concept">Concepto</label>
    <input class="field__control" id="settlement-concept" name="concept" maxlength="180" required
           value="{{ $oldText('concept', mb_substr($concept, 0, 180)) }}">
</div>
