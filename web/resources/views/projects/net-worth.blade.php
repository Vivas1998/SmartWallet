@extends('layouts.app')

@section('title', 'Patrimonio de '.$project->name)

@section('content')
    @php
        $money = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';
        $scale = max(1, $worth['positive_cents'], $worth['negative_cents']);
        $labels = ['positive' => 'Saldos a favor', 'negative' => 'Deudas y saldos negativos'];
    @endphp
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Situación financiera · {{ $worth['today']->format('d/m/Y') }}</p>
            <h1 class="page-heading__title">Patrimonio</h1>
            <p class="page-heading__intro">Este cálculo reúne las cuentas, las inversiones y las deudas de {{ $project->name }}.</p>
        </div>
    </header>

    @include('projects.worth._tabs', ['includeArchived' => $worth['includeArchived']])
    <div class="net-worth">
        <section class="net-worth__summary" aria-labelledby="net-total">
            <div>
                <h2 id="net-total" class="net-worth__label">Patrimonio financiero neto</h2>
                <strong @class(['net-worth__amount', 'text-danger' => $worth['net_cents'] < 0])>{{ $money($worth['net_cents']) }}</strong>
                <p>{{ $money($worth['positive_cents']) }} menos {{ $money($worth['negative_cents']) }}</p>
            </div>
            <div class="net-worth__comparison">
                @foreach($labels as $key => $label)
                    <div class="net-worth__metric net-worth__metric--{{ $key }}">
                        <div class="net-worth__line">
                            <span>{{ $label }}</span>
                            <strong>{{ $money($worth[$key.'_cents']) }}</strong>
                        </div>
                        <div class="net-worth__track" aria-hidden="true">
                            <span style="width: {{ round(100 * $worth[$key.'_cents'] / $scale, 2) }}%"></span>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="worth-advances" aria-labelledby="worth-advances">
            <div class="worth-advances__copy">
                <h2 id="worth-advances">Adelantos por recuperar</h2>
                <p>Este dinero aún no está disponible en tus cuentas. <a class="text-link" href="{{ route('advances.index', $project) }}">Ver adelantos</a></p>
            </div>
            <div class="worth-advances__pending">
                <strong>{{ $money($worth['pending_cents']) }}</strong>
                <span class="badge {{ $worth['includeAdvances'] ? 'badge--success' : 'badge--muted' }}">{{ $worth['includeAdvances'] ? 'Incluidos' : 'Excluidos' }}</span>
            </div>
            <dl class="worth-advances__totals">
                <div><dt>Patrimonio sin adelantos</dt><dd>{{ $money($worth['without_advances_cents']) }}</dd></div>
                <div><dt>Patrimonio con adelantos</dt><dd>{{ $money($worth['without_advances_cents'] + $worth['pending_cents']) }}</dd></div>
            </dl>
            @if (! $project->isArchived())
                <form class="worth-advances__form" method="post" action="{{ route('net-worth.advances', $project) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="archived" value="{{ (int) $worth['includeArchived'] }}">
                    <input type="hidden" name="include_advances" value="{{ (int) ! $worth['includeAdvances'] }}">
                    <small>Solo cambia tu vista de este proyecto y su resumen.</small>
                    <button class="button button--secondary" type="submit">{{ $worth['includeAdvances'] ? 'Excluir de mi patrimonio' : 'Incluir en mi patrimonio' }}</button>
                </form>
            @endif
        </section>

        @if($worth['archivedCount'])
            <div class="net-worth__scope">
                <p>Hay {{ $worth['archivedCount'] }} {{ $worth['archivedCount'] === 1 ? 'cuenta archivada con saldo' : 'cuentas archivadas con saldo' }}.
                    {{ $worth['includeArchived'] ? 'Esta consulta incluye ese saldo. El resumen del proyecto sigue usando solo las activas.' : 'El cálculo actual solo incluye cuentas activas.' }}
                </p>
                <a class="button button--secondary" href="{{ route('net-worth.show', $worth['includeArchived'] ? [$project] : [$project, 'archived' => 1]) }}">
                    {{ $worth['includeArchived'] ? 'Excluir archivadas' : 'Incluir archivadas en el cálculo' }}
                </a>
            </div>
        @endif
        @if($worth['futureCount'])
            <p class="alert alert--info">Las cuentas con fecha de saldo inicial futura se incorporarán al patrimonio cuando llegue esa fecha.</p>
        @endif

        @include('projects.worth._breakdown')

        <section class="net-worth__notes">
            <h2>Cómo se calcula</h2>
            <ul>
                <li>Cada cuenta aporta su saldo hasta hoy. Las transferencias entre cuentas incluidas y los objetivos de ahorro mantienen el mismo total.</li>
                <li>Las inversiones se valoran por el saldo inicial más las aportaciones menos las retiradas. El valor de mercado puede ser distinto.</li>
                <li>En las tarjetas se resta la deuda actual. Si tienes saldo a favor, se suma.</li>
                <li>En los créditos se resta el capital pendiente. Lo amortizado ya reduce la deuda. Los intereses futuros quedan fuera.</li>
            </ul>
            <div class="net-worth__links">
                <a class="text-link" href="{{ route('financial-accounts.index', $project) }}">Consultar cuentas</a>
                <a class="text-link" href="{{ route('loans.index', $project) }}">Consultar créditos</a>
            </div>
        </section>
    </div>
@endsection
