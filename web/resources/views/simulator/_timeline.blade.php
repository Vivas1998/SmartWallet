<section class="simulator__panel" data-evolution>
    <div class="simulator__bar">
        <h2>Evolución mensual</h2>
        <label><span class="sr-only">Indicador del gráfico</span>
            <select class="field__control" data-metric>
                <option value="savings">Ahorro acumulado</option>
                @if($ready->contains(fn ($item) => $item['opening']['amount_cents'] !== null))
                    <option value="balance">Saldo al cierre</option>
                    <option value="available">Disponible al cierre</option>
                @endif
            </select>
        </label>
    </div>
    <p class="simulator__hint">La línea continua muestra la proyección. La discontinua indica cómo evolucionaría la referencia sin cambios. Elige un mes con el deslizador o las flechas del teclado para ver los importes.</p>
    <div class="simulator__plot" aria-hidden="true">
        <span data-high></span>
        <svg data-plot viewBox="0 0 1000 200" preserveAspectRatio="none"></svg>
        <span data-low></span>
    </div>
    <div class="simulator__scrub">
        <input aria-label="Mes del gráfico" type="range" min="0" data-cursor>
        <div class="simulator__bar"><span data-first></span><strong data-month></strong><span data-last></span></div>
    </div>
    <div class="simulator__grid" aria-live="polite">
        @foreach($ready as $number => $plan)
            <div class="simulator__point simulator__series--{{ $number + 1 }}" data-plan="{{ $number }}">
                <span><span class="simulator__badge">{{ $number + 1 }}</span> {{ $plan['scenario']['name'] }}</span>
                <strong data-value></strong>
                <span class="simulator__hint" data-base></span>
            </div>
        @endforeach
    </div>
</section>
<section class="simulator__panel" data-breakdown>
    <div class="simulator__bar">
        <h2>Detalle de la simulación</h2>
        <div class="simulator__actions">
            <label><span class="sr-only">Agrupar por</span>
                <select class="field__control" data-unit>
                    <option value="years">Por año</option>
                    <option value="months">Por mes</option>
                </select>
            </label>
            <label><span class="sr-only">Valores de la tabla</span>
                <select class="field__control" data-flow>
                    <option value="projected">Proyección</option>
                    <option value="reference">Sin cambios</option>
                    <option value="delta">Diferencia</option>
                </select>
            </label>
        </div>
    </div>
    <p class="simulator__hint">El ahorro se genera con los ingresos menos los gastos. El saldo incluye la inversión y la financiación. El disponible descuenta el ahorro extra apartado. Cada año incluye solo los meses simulados.</p>
    @foreach(['years' => 'Año', 'months' => 'Mes'] as $unit => $label)
        @php
            $periods = $ready->flatMap(fn ($plan) => array_keys($plan[$unit]))->unique()->sort();
            $columns = $metrics + ['balance' => 'Saldo final', 'available' => 'Disponible'];
        @endphp
        <div class="simulator__table-wrap" data-mode="projected" data-unit-table="{{ $unit }}"
             role="region" aria-labelledby="results-{{ $unit }}" tabindex="0" @if($unit === 'months') hidden @endif>
            <table class="simulator__table">
                <caption id="results-{{ $unit }}" class="sr-only">Resultados por {{ mb_strtolower($label) }} y escenario</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ $label }}</th>
                        @foreach($columns as $heading)<th scope="col">{{ $heading }}</th>@endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($periods as $key)
                        @foreach($ready as $number => $plan)
                            @continue(!isset($plan[$unit][$key]))
                            @php
                                $period = $plan[$unit][$key];
                                $known = $period['balance_cents'] !== null;
                                $values = [
                                    'projected' => $period['projected'] + ['balance' => $period['balance_cents'], 'available' => $period['available_cents']],
                                    'reference' => $period['reference'] + ['balance' => $period['reference_balance_cents'], 'available' => $period['reference_balance_cents']],
                                    'delta' => $period['delta'] + ['balance' => $known ? $period['delta']['cash_change_cents'] : null,
                                        'available' => $known ? $period['delta']['available_change_cents'] : null],
                                ];
                            @endphp
                            <tr class="simulator__series--{{ $number + 1 }}"
                                @if($unit === 'months')
                                    data-key="{{ $key }}" data-series="{{ $number }}"
                                    data-savings="{{ $period['cumulative_savings_cents'] }}" data-without="{{ $period['cumulative_savings_cents'] - $period['cumulative_delta']['savings_cents'] }}"
                                    data-balance="{{ $period['balance_cents'] }}" data-available="{{ $period['available_cents'] }}" data-opening="{{ $period['reference_balance_cents'] }}"
                                @endif>
                                <th scope="row">
                                    <span class="simulator__badge">{{ $number + 1 }}</span>
                                    <span class="sr-only">{{ $plan['scenario']['name'] }}</span>
                                    {{ $unit === 'months' ? $month($key) : $key }}
                                </th>
                                @foreach($columns as $field => $heading)
                                    <td data-label="{{ $heading }}">
                                        @foreach($values as $mode => $amounts)
                                            <span data-amount="{{ $mode }}" @class(['simulator__negative' => $amounts[$field] < 0])>{{ $money($amounts[$field], $mode === 'delta') }}</span>
                                        @endforeach
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
</section>
