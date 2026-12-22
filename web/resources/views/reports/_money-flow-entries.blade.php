<section class="money-flow__panel money-flow__detail" id="operaciones" aria-labelledby="flow-entries-title">
    <div class="money-flow__heading">
        <h2 class="section-heading__title" id="flow-entries-title">{{ $rows[$group]['label'] ?? 'Operaciones' }}</h2>
        <a class="text-link" href="{{ $url() }}#flows-title">Cerrar detalle</a>
    </div>
    @if($funds->isNotEmpty())
        <p class="money-flow__hint">Cada importe abre el historial de su fondo. Estos ajustes cambian el consumo sin crear otro movimiento bancario.</p>
        @foreach($funds as $fund)
            <a class="breakdown__row" href="{{ route('budgets.funds.history', [$project, $fund['fund'], 'month' => $fund['period'], 'cycle' => $fund['cycle']]) }}">
                <span>{{ $fund['name'] }}</span><strong>{{ $money($fund['amount']) }} →</strong>
            </a>
        @endforeach
    @elseif($entries && $group === 'adjustments')
        <p class="money-flow__hint">Estos cargos se imputan al presupuesto del mes sin otra salida de dinero en las cuentas.</p>
        @include('reports._detail-entries', ['operationsId' => 'ajustes'])
    @elseif($entries && $entries->isNotEmpty())
        <p class="money-flow__hint">Pulsa un concepto para abrir el movimiento original. La variación solo refleja las cuentas seleccionadas.</p>
        <table class="money-flow__table">
            <thead><tr><th scope="col">Movimiento</th><th scope="col">Variación del saldo</th><th scope="col">Consumo de presupuesto</th></tr></thead>
            <tbody>
                @foreach($entries as $entry)
                    <tr>
                        <th scope="row">
                            <a class="text-link" href="{{ route('movements.index', [$project, 'month' => $report['key'], 'movement' => $entry->id]) }}#movement-{{ $entry->id }}">{{ $entry->concept }}</a>
                            <small>{{ \Carbon\CarbonImmutable::parse($entry->occurred_on)->format('d/m/Y') }} · {{ $accounts[$entry->financial_account_id]->name }}
                                @if($entry->destination_account_id && $accounts->has($entry->destination_account_id)) → {{ $accounts[$entry->destination_account_id]->name }} @endif
                                · {{ $money($entry->amount_cents) }}
                            </small>
                            @if($group === 'advances')
                                <small>Adelantado a terceros · {{ $money($entry->amount_cents - $entry->budget_amount_cents) }}</small>
                            @elseif($group === 'recovered' && $entry->budget_amount_cents !== null)
                                <small>Importe recuperado · {{ $money($entry->amount_cents - $entry->budget_amount_cents) }}</small>
                            @endif
                            @if($entry->budget_month && substr($entry->budget_month, 0, 7) !== $report['key'])
                                <small>Imputado a {{ \Carbon\CarbonImmutable::parse($entry->budget_month)->format('m/Y') }}</small>
                            @endif
                            @if($entry->covered_cents)
                                <small>Descuento en la fila de pagos cubiertos · {{ $money($entry->covered_cents) }}</small>
                            @endif
                        </th>
                        <td data-label="Variación del saldo">{{ $signed($entry->cash_cents) }}</td>
                        <td data-label="Consumo">{{ $money($entry->consumption_cents) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if($entries->hasPages())
            <nav class="breakdown__pages" aria-label="Páginas de operaciones">
                @if($entries->previousPageUrl())<a class="text-link" href="{{ $entries->previousPageUrl() }}#operaciones">← Anterior</a>@endif
                <span>Página {{ $entries->currentPage() }}</span>
                @if($entries->nextPageUrl())<a class="text-link" href="{{ $entries->nextPageUrl() }}#operaciones">Siguiente →</a>@endif
            </nav>
        @endif
    @else
        <p class="compact-empty">No hay operaciones en esta página para el periodo elegido.</p>
    @endif
</section>
