@php($scope = ['group' => (int) $row['category_id']])
<details class="spending-row">
    <summary class="spending-row__summary">
        <span class="spending-row__category"><i aria-hidden="true" style="--category-color: {{ $row['color'] }}"></i>{{ $row['name'] }}</span>
        @foreach(['net_cents' => 'Gasto neto', 'count_hundredths' => 'Compras', 'ticket_cents' => 'Importe medio'] as $key => $label)
            @php($format = $key === 'count_hundredths' ? $number : $money)
            <span class="spending-row__value">
                <small>{{ $label }}</small>
                <strong>{{ $format($row['current'][$key]) }}</strong>
                <span><span class="sr-only">Referencia </span>{{ $format($row['baseline'][$key]) }}</span>
            </span>
        @endforeach
        @php($delta = $row['change']['difference_cents'])
        <span class="spending-row__change {{ $delta > 0 ? 'spending-row__change--up' : ($delta < 0 ? 'spending-row__change--down' : '') }}">
            <small>Variación</small><strong>@include('reports._variation', ['change' => $row['change']])</strong>
        </span>
    </summary>
    <div class="spending-row__body">
        @if($row['effects'])
            <h3>Variación del gasto neto</h3>
            @if($explanation = $explainer->describe($row))
                <p class="spending__hint">{{ $explanation }}</p>
            @endif
            <dl class="spending-row__effects">
                @foreach($row['effects'] as $kind => $value)
                    @if($value || in_array($kind, ['frequency', 'ticket', 'unpaired'], true))
                        <div><dt>{{ $effects[$kind] }}</dt><dd><a class="report-figure" href="{{ $detail($kind, $kind === 'unpaired' && $value < 0 ? 'baseline' : 'current', $scope) }}">{{ $signed($value) }}</a></dd></div>
                    @endif
                @endforeach
                <div><dt>Cambio total</dt><dd><a class="report-figure" href="{{ $detail('net_cents', 'current', $scope) }}">{{ $signed($delta) }}</a></dd></div>
            </dl>
        @endif
        <div class="movement-table-wrap report-table-wrap" role="region" aria-label="Detalle de {{ $row['name'] }}" tabindex="0">
            <table class="movement-table report-table">
                <thead>
                    <tr><th scope="col">Concepto</th><th scope="col" class="movement-table__amount">Periodo elegido</th><th scope="col" class="movement-table__amount">Referencia</th></tr>
                </thead>
                <tbody>
                    @foreach(['net_cents' => 'Gasto neto', 'purchase_cents' => 'Importe en compras', 'count_hundredths' => 'Compras', 'ticket_cents' => 'Importe medio', 'weekly_hundredths' => 'Compras por semana', 'refund_cents' => 'Devoluciones', 'other_cents' => 'Otros cargos'] as $key => $label)
                        <tr>
                            <td data-label="Concepto">{{ $label }}</td>
                            <td class="movement-table__amount" data-label="Periodo elegido">@include('reports._figure', ['part' => $row['current'], 'side' => 'current'])</td>
                            <td class="movement-table__amount" data-label="Referencia">@include('reports._figure', ['part' => $row['baseline'], 'side' => 'baseline'])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($row['subcategories']->isNotEmpty())
            <h3>Subcategorías</h3>
            <div class="movement-table-wrap report-table-wrap" role="region" aria-label="Subcategorías de {{ $row['name'] }}" tabindex="0">
                <table class="movement-table report-table">
                    <thead>
                        <tr><th scope="col">Subcategoría</th><th scope="col">Periodo</th><th scope="col" class="movement-table__amount">Gasto neto</th><th scope="col" class="movement-table__amount">Compras</th><th scope="col" class="movement-table__amount">Importe medio</th></tr>
                    </thead>
                    <tbody>
                        @foreach($row['subcategories'] as $child)
                            @foreach(['current' => 'Elegido', 'baseline' => 'Referencia'] as $side => $label)
                                <tr>
                                    <td data-label="Subcategoría"><strong>{{ $child['name'] }}</strong></td>
                                    <td data-label="Periodo">{{ $label }}</td>
                                    @foreach(['net_cents' => 'Gasto neto', 'count_hundredths' => 'Compras', 'ticket_cents' => 'Importe medio'] as $key => $column)
                                        <td class="movement-table__amount" data-label="{{ $column }}">@include('reports._figure', ['part' => $child[$side], 'scope' => $scope + ['child' => (int) $child['subcategory_id']]])</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</details>
