@extends('layouts.app')

@section('title', 'Evolución del patrimonio de '.$project->name)

@section('content')
    @php
        $dateLabel = fn (string $iso) => implode('/', array_reverse(explode('-', $iso)));
        $money = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';
        $statusLabel = ['no_data' => 'Sin datos', 'incomplete' => 'Incompleto'];
        $amount = fn (array $row) => $row['status'] === 'complete' ? $money($row['net_cents']) : $statusLabel[$row['status']];
        $detailUrl = fn (string $date) => route('net-worth.history', [$project, ...$query, 'date' => $date]).'#desglose';
        $end = $today->toDateString();
        $scope = $detail['includeArchived'] ? [$project, 'archived' => 1] : [$project];
    @endphp
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Situación financiera · {{ $project->name }}</p>
            <h1 class="page-heading__title">Patrimonio</h1>
            <p class="page-heading__intro">Consulta cómo han cambiado tus saldos y deudas a lo largo del tiempo.</p>
        </div>
    </header>

    @include('projects.worth._tabs', ['includeArchived' => $detail['includeArchived']])
    <div class="net-worth worth-history">
        <section class="worth-history__panel" aria-labelledby="history-heading">
            <div class="worth-history__heading">
                <h2 id="history-heading">Evolución del patrimonio</h2>
                <nav class="worth-history__presets" aria-label="Periodos rápidos">
                    @foreach($presets as $label => $start)
                        <a href="{{ route('net-worth.history', [...$scope, 'from' => $start->toDateString(), 'through' => $end]) }}"
                            @if($query['from'] === $start->toDateString() && $query['through'] === $end && $query['frequency'] === 'auto') aria-current="true" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            </div>
            <form method="get" action="{{ route('net-worth.history', $project) }}" class="worth-history__filters">
                @foreach(['from' => 'Desde', 'through' => 'Hasta'] as $name => $label)
                    <label>
                        <span class="field__label">{{ $label }}</span>
                        <input class="field__control" type="date" name="{{ $name }}" value="{{ $query[$name] }}" min="1900-01-01" max="{{ $end }}" required>
                    </label>
                @endforeach
                <label>
                    <span class="field__label">Frecuencia</span>
                    <select class="field__control" name="frequency">
                        @foreach($frequencies as $key => $label)
                            <option value="{{ $key }}" @selected($query['frequency'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="worth-history__check">
                    <input type="checkbox" name="archived" value="1" @checked($detail['includeArchived'])>
                    Incluir archivadas
                </label>
                <button type="submit" class="button button--primary">Aplicar</button>
            </form>
            <p class="worth-history__note">Frecuencia {{ mb_strtolower($frequencies[$frequency]) }} · {{ $detail['includeAdvances'] ? 'Adelantos incluidos' : 'Adelantos excluidos' }} según tu
                <a class="text-link" href="{{ route('net-worth.show', $scope) }}#worth-advances">preferencia personal</a>.
            </p>

            @if($chart)
                <div class="worth-history__stats">
                    <div>
                        <span>Patrimonio al {{ $dateLabel($query['through']) }}</span>
                        <strong>{{ $amount($timeline->last()) }}</strong>
                    </div>
                    @foreach($extremes as $label => $row)
                        <a href="{{ $detailUrl($row['date']) }}">
                            <span>{{ $label }} · {{ $dateLabel($row['date']) }}</span>
                            <strong>{{ $amount($row) }}</strong>
                        </a>
                    @endforeach
                </div>
                @include('projects.worth._chart')
            @else
                <p class="alert alert--info">{{ $timeline->contains('status', 'incomplete')
                    ? 'No hay cierres completos para dibujar la gráfica. Consulta el detalle de los créditos pendientes de revisar.'
                    : 'Todavía no hay datos para este intervalo. Prueba otras fechas o incluye las cuentas archivadas.' }}</p>
            @endif

            @if($chart && $timeline->contains('status', '!=', 'complete'))
                <p class="worth-history__note">Los cierres sin datos o incompletos quedan en blanco y fuera del máximo y el mínimo.</p>
            @endif
            @if($chart || $timeline->contains('status', 'incomplete'))
                <details class="worth-history__table">
                    <summary>Ver todos los cierres ({{ $timeline->count() }})</summary>
                    <table>
                        <caption class="sr-only">Saldos, deudas y patrimonio al cierre de cada periodo</caption>
                        <thead><tr><th scope="col">Fecha</th><th scope="col">A favor</th><th scope="col">Deudas</th><th scope="col">Patrimonio neto</th></tr></thead>
                        <tbody>
                            @foreach($timeline->reverse() as $date => $row)
                                <tr @if($chart) data-worth-point data-x="{{ $chart['points'][$date]['x'] }}" data-y="{{ $chart['points'][$date]['y'] }}" @endif>
                                    <th scope="row"><a class="text-link" href="{{ $detailUrl($date) }}">{{ $dateLabel($date) }}</a></th>
                                    <td data-label="A favor">{{ $row['positive_cents'] === null ? '—' : $money($row['positive_cents']) }}</td>
                                    <td data-label="Deudas">{{ $row['negative_cents'] === null ? '—' : $money($row['negative_cents']) }}</td>
                                    <td data-label="Patrimonio neto">{{ $amount($row) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            @endif
        </section>

        @if($chart || $timeline->contains('status', 'incomplete'))
            <section class="worth-history__panel" id="desglose" tabindex="-1" aria-labelledby="closing-title">
                <div class="worth-history__heading">
                    <h2 id="closing-title">Desglose del {{ $dateLabel($selected) }}</h2>
                    <form class="worth-history__pick" method="get" action="{{ route('net-worth.history', $project) }}#desglose">
                        @foreach($query as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <label class="sr-only" for="closing-date">Fecha de cierre</label>
                        <select class="field__control" id="closing-date" name="date">
                            @foreach($timeline->reverse() as $date => $row)
                                <option value="{{ $date }}" @selected($selected === $date)>{{ $dateLabel($date) }}</option>
                            @endforeach
                        </select>
                        <button class="button button--secondary" type="submit">Ver desglose</button>
                    </form>
                </div>
                @if($detail['status'] === 'no_data')
                    <p class="alert alert--info">En este cierre todavía no había datos de patrimonio para la selección actual.</p>
                @else
                    @if($detail['status'] === 'incomplete')
                        <div class="alert alert--info">
                            <strong>Cierre incompleto</strong>
                            @foreach($detail['incompleteLoans'] as $loan)
                                <p><a class="text-link" href="{{ route('loans.show', [$project, $loan['loan_id']]) }}">{{ $loan['name'] }}</a> ·
                                    {{ $loan['reason'] === 'missing_history' ? 'Faltan recibos históricos por vincular.' : 'Los pagos y el capital pendiente no cuadran.' }}
                                    Saldo conocido desde el {{ $dateLabel($loan['known_from']) }}.</p>
                            @endforeach
                        </div>
                    @else
                        <div class="worth-history__stats">
                            <div>
                                <span>Patrimonio neto</span>
                                <strong>{{ $amount($detail) }}</strong>
                            </div>
                            @foreach($changes as $label => $change)
                                <div>
                                    <span>{{ $label }}</span>
                                    @if($change['amount'] === null)
                                        <strong>Sin referencia</strong>
                                        <span>{{ $statusLabel[$change['status']] }} · {{ $dateLabel($change['date']) }}</span>
                                    @else
                                        <strong @class(['worth-history__gain' => $change['amount'] > 0, 'text-danger' => $change['amount'] < 0])>{{ $change['amount'] > 0 ? '+' : '' }}{{ $money($change['amount']) }}</strong>
                                        <span>Desde el {{ $dateLabel($change['date']) }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @if(! $detail['includeAdvances'] && $detail['pending_cents'])
                        <p class="worth-history__note">Adelantos excluidos del cálculo en este cierre · {{ $money($detail['pending_cents']) }}</p>
                    @endif
                    @include('projects.worth._breakdown', ['worth' => $detail])
                    <p class="worth-history__note">Las inversiones se valoran por las aportaciones netas registradas. En los créditos solo se resta el capital pendiente.</p>
                @endif
                <a class="text-link" href="#history-heading">Volver a la evolución ↑</a>
            </section>
        @endif
    </div>
@endsection
