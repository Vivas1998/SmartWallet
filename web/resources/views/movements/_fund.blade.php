@if(isset($fundCycles) && $fundCycles->isNotEmpty())
    @php
        $linked = isset($movement) ? $movement->budgetLink : null;
        $selected = old('fund_cycle_id', $defaults['fund_cycle_id'] ?? $linked?->cycle_id);
        $own = isset($movement) ? ($movement->budget_amount_cents ?? $movement->amount_cents) : 0;
    @endphp
    <div class="field field--wide fund-payment" data-fund-payment
         data-refunds="{{ json_encode($fundRefunds) }}" data-original="{{ $linked?->cycle_id }}"
         data-own="{{ $own }}" data-covered="{{ $linked?->covered_cents ?? 0 }}"
         data-month="{{ isset($movement) ? $movement->occurred_on->format('Y-m') : '' }}">
        @if(isset($movement))
            <input type="hidden" name="fund_original" value="{{ $linked?->cycle_id ?? 'none' }}">
        @endif
        <label class="field__label" for="fund-cycle">Pagar con un fondo <span class="field__optional">opcional</span></label>
        <select class="field__control" id="fund-cycle" name="fund_cycle_id" aria-describedby="fund-help fund-estimate">
            <option value="">Sin fondo</option>
            @foreach($fundCycles as $cycle)
                <option value="{{ $cycle->id }}" @selected(is_scalar($selected) && (string) $selected === (string) $cycle->id)
                        data-fund="{{ $cycle->fund_id }}" data-start="{{ $cycle->start_month->format('Y-m') }}" data-end="{{ $cycle->lastPaymentMonth() }}"
                        data-archived="{{ (int) (bool) $cycle->fund->archived_at }}"
                        data-balances="{{ json_encode(array_map('strval', $fundBalances[$cycle->id])) }}">
                    {{ $cycle->fund->name }} · {{ $cycle->start_month->isSameMonth($cycle->due_on) ? '' : $cycle->start_month->format('m/Y').' – ' }}{{ $cycle->due_on->format('m/Y') }}{{ $cycle->closed_at ? ' · Cerrado' : '' }}{{ $cycle->fund->archived_at ? ' · Archivado' : '' }}
                </option>
            @endforeach
        </select>
        <small class="field__hint" id="fund-help">El pago completo sale de la cuenta. El fondo cubre tu parte hasta el saldo disponible en el mes del gasto.</small>
        <div id="fund-estimate" aria-live="polite" aria-atomic="true">
            <dl class="fund-payment__values" data-fund-split hidden>
                <div><dt>Cubre el fondo</dt><dd data-funded></dd></div>
                <div><dt>Consume presupuesto</dt><dd data-unfunded></dd></div>
            </dl>
            <p class="fund-payment__warning" data-fund-warning hidden></p>
        </div>
    </div>
@endif
