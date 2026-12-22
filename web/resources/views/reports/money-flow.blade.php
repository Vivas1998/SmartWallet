@extends('layouts.app')

@section('title', '¿Dónde se ha ido mi dinero? · '.$project->name)

@section('content')
    @php
        $money = fn ($value) => number_format($value / 100, 2, ',', '.').' €';
        $signed = fn ($value) => ($value > 0 ? '+' : '').$money($value);
        $url = fn ($extra = []) => route('reports.money-flow', ['project' => $project, ...$query, ...$extra]);
        $archived = $accounts->filter(fn ($account) => $account->archived_at);
        $day = $query['day'] ?? '';
        $flowScale = new \App\Support\ReportScale(collect($rows)->flatMap(fn ($item) => [$item['cash'], $item['consumed']]));
    @endphp
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Informes · Saldo y presupuesto</p>
            <h1 class="page-heading__title">¿Dónde se ha ido mi dinero?</h1>
            <p class="page-heading__intro">Compara el dinero que entra y sale de tus cuentas con lo que consumes del presupuesto del proyecto.</p>
        </div>
    </header>
    @include('reports._tabs')
    <div class="money-flow">
        <form class="money-flow__filters" method="get" action="{{ route('reports.money-flow', $project) }}">
            <input type="hidden" name="selection" value="custom">
            <label class="field"><span class="field__label">Mes</span>
                <input class="field__control" type="month" name="month" min="1900-01" max="{{ $today->format('Y-m') }}" value="{{ $report['key'] }}" required>
            </label>
            <label class="field"><span class="field__label">Hasta el día (opcional)</span>
                <input class="field__control" type="number" min="1" max="31" name="day" value="{{ $day }}" placeholder="Fin de mes o hoy">
            </label>
            <details class="money-flow__selection" @if($errors->has('accounts')) open @endif>
                <summary>Cuentas seleccionadas (<span data-flow-count>{{ $balances->count() }}</span> de {{ $accounts->count() }})</summary>
                <div class="money-flow__choices">
                    @foreach($accounts->diffKeys($archived) as $account)
                        <label class="money-flow__choice">
                            <input type="checkbox" name="accounts[]" value="{{ $account->id }}" @checked($balances->has($account->id))>
                            {{ $account->name }} · {{ $account->type->label() }}
                        </label>
                    @endforeach
                </div>
                @if($archived->isNotEmpty())
                    <details>
                        <summary>Archivadas (<span data-flow-count>{{ $balances->intersectByKeys($archived)->count() }}</span> de {{ $archived->count() }})</summary>
                        @foreach($archived as $account)
                            <label class="money-flow__choice">
                                <input type="checkbox" name="accounts[]" value="{{ $account->id }}" @checked($balances->has($account->id))>
                                {{ $account->name }} · {{ $account->type->label() }}
                            </label>
                        @endforeach
                    </details>
                @endif
                <p class="money-flow__hint">Por defecto se incluyen las cuentas activas y archivadas salvo las inversiones externas. La deuda de las tarjetas resta del saldo.</p>
                <a class="text-link" href="{{ $url(['accounts' => null]) }}">Restablecer cuentas</a>
            </details>
            <button type="submit" class="button button--primary">Ver desglose</button>
        </form>

        <div class="breakdown__heading" id="resumen">
            <h2 class="section-heading__title">{{ $report['label'] }}</h2>
            <span class="money-flow__hint">Del {{ $report['start']->format('d/m/Y') }} al {{ $report['end']->format('d/m/Y') }}</span>
        </div>
        <div class="money-flow__summary">
            <section class="money-flow__panel" aria-labelledby="accounts-title">
                <h3 id="accounts-title">Saldo de las cuentas seleccionadas</h3>
                <dl>
                    <div><dt>Saldo inicial</dt><dd>{{ $money($opening) }}</dd></div>
                    @if($balances->contains(fn ($balance) => $balance['added'] !== 0))
                        <div><dt>Altas durante el mes</dt><dd>{{ $signed($added) }}</dd></div>
                    @endif
                    <div><dt>Entradas</dt><dd class="money-flow__positive">{{ $signed($incoming) }}</dd></div>
                    <div><dt>Salidas</dt><dd class="money-flow__negative">{{ $signed(-$outgoing) }}</dd></div>
                    <div class="money-flow__result"><dt>Saldo final</dt><dd>{{ $money($closing) }}</dd></div>
                </dl>
                <a class="text-link" href="#cuentas">Ver saldos por cuenta</a>
            </section>
            <section class="money-flow__panel" aria-labelledby="budget-title">
                <h3 id="budget-title">Presupuesto del proyecto</h3>
                <dl>
                    <div><dt>Límite mensual</dt><dd>{{ $money($report['budget_cents']) }}</dd></div>
                    <div><dt>Gasto propio neto</dt><dd>{{ $money($report['expense_cents']) }}</dd></div>
                    <div><dt>Efecto de los fondos</dt><dd>{{ $signed($report['funds']['impact_cents']) }}</dd></div>
                    <div class="money-flow__result"><dt>Disponible</dt><dd @class(['money-flow__negative' => $report['remaining_cents'] < 0])>{{ $money($report['remaining_cents']) }}</dd></div>
                </dl>
                <a class="text-link" href="{{ route('budgets.index', [$project, 'month' => $report['key']]) }}">Ver presupuesto mensual</a>
            </section>
        </div>
        @if(! $balanced)
            <p class="comparison-note comparison-note--warning" role="alert">El desglose no coincide con los saldos o el consumo registrados. Revisa los apuntes del periodo.</p>
        @endif
        <section class="money-flow__panel money-flow__detail" aria-labelledby="flows-title">
            <h2 class="section-heading__title" id="flows-title">Desglose de operaciones</h2>
            @if($outsideBudget)
                <p>De los <strong>{{ $money($outgoing) }}</strong> que salieron, <strong>{{ $money($outsideBudget) }}</strong> no consumieron presupuesto este mes.
                    @if($report['funds']['covered_cents']) Se tiene en cuenta la parte cubierta por fondos. @endif
                </p>
            @elseif($outgoing)
                <p>Los <strong>{{ $money($outgoing) }}</strong> que salieron se cargaron íntegramente al presupuesto antes de aplicar devoluciones.</p>
            @endif
            <p class="money-flow__hint">Los traspasos entre cuentas seleccionadas se compensan. El consumo incluye todo el proyecto. Las devoluciones y los ajustes de fondos aparecen por separado.</p>
            @if(count($rows))
                <table class="money-flow__table money-flow__table--chart">
                    <thead><tr><th scope="col">Operación</th><th scope="col">Variación del saldo</th><th scope="col">Consumo de presupuesto</th></tr></thead>
                    <tbody>
                        @foreach($rows as $id => $row)
                            <tr @class(['money-flow__selected' => $group === $id])>
                                <th scope="row">
                                    <a class="text-link" href="{{ $url(['group' => $id]) }}#operaciones" @if($group === $id) aria-current="true" @endif>{{ $row['label'] }} ({{ $row['count'] }})</a>
                                </th>
                                <td data-label="Variación del saldo" @class(['money-flow__positive' => $row['cash'] > 0, 'money-flow__negative' => $row['cash'] < 0])>
                                    {{ $signed($row['cash']) }}
                                    @include('reports._bar', ['scale' => $flowScale, 'value' => $row['cash'], 'tone' => $row['cash'] > 0 ? 'income' : 'expense'])
                                </td>
                                <td data-label="Consumo">
                                    {{ $money($row['consumed']) }}
                                    @include('reports._bar', ['scale' => $flowScale, 'value' => $row['consumed'], 'tone' => $row['consumed'] > 0 ? 'budget' : 'income'])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><th scope="row">Total del periodo</th><td data-label="Variación del saldo">{{ $signed($change) }}</td><td data-label="Consumo">{{ $money($report['consumed_cents']) }}</td></tr></tfoot>
                </table>
            @else
                <p class="compact-empty">No hay operaciones para estas cuentas y fechas.</p>
            @endif
        </section>

        @if($group)
            @include('reports._money-flow-entries')
        @endif
        <section class="money-flow__panel money-flow__detail" id="cuentas" aria-labelledby="balances-title">
            <h2 class="section-heading__title" id="balances-title">Saldos por cuenta</h2>
            <p class="money-flow__hint">El saldo inicial incluye los apuntes anteriores al mes. El saldo con el que se abre una cuenta después del día 1 se muestra como alta.</p>
            <table class="money-flow__table">
                <thead><tr><th scope="col">Cuenta</th><th scope="col">Inicial</th><th scope="col">Alta</th><th scope="col">Movimientos</th><th scope="col">Final</th></tr></thead>
                <tbody>
                    @foreach($balances as $item)
                        <tr>
                            <th scope="row">{{ $item['account']->name }}
                                @if($item['debt'])<small>Deuda de tarjeta con signo inverso</small>@endif
                                @if($item['account']->archived_at)<small>Archivada</small>@endif
                                @if($item['account']->initial_balance_date->gt($report['end']))<small>Sin abrir al cierre</small>@endif
                            </th>
                            <td data-label="Inicial">{{ $money($item['opening']) }}</td>
                            <td data-label="Alta">{{ $signed($item['added']) }}</td>
                            <td data-label="Movimientos">{{ $signed($item['change']) }}</td>
                            <td data-label="Final"><strong>{{ $money($item['closing']) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <a class="text-link" href="#resumen">Volver al resumen</a>
        </section>
    </div>
@endsection
