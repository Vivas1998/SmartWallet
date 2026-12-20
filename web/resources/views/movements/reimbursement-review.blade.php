@extends('layouts.app')

@section('title', 'Revisar reembolso · '.$project->name)

@section('content')
    @php
        $money = fn ($cents) => number_format($cents / 100, 2, ',', '.').' €';
        $amount = $money($transfer['amount_cents']);
        $back = route('project-transfers.index', [$project, 'from' => $transfer['start_on'], 'to' => $transfer['start_on']]);
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ $back }}">← Entre proyectos</a>
            <p class="eyebrow">Transferencia del {{ $date->format('d/m/Y') }}</p>
            <h1 class="page-heading__title">{{ $unlink ? 'Desvincular reembolso' : 'Revisar reembolso' }}</h1>
            <p class="page-heading__intro">{{ $sent ? 'Se mantienen los dos movimientos bancarios y sus saldos.' : 'Se registrará una sola transferencia en SmartWallet. El envío bancario lo haces tú.' }}</p>
        </div>
    </header>
    <section class="collection" aria-label="Efecto en los dos proyectos">
        <div class="collection__summary">
            <div><h2>{{ $transfer['concept'] }}</h2><span>{{ $from->project->name }} → {{ $to->project->name }}</span></div>
            <div class="collection__pending"><span>Transferencia</span><strong>{{ $amount }}</strong></div>
        </div>
        <dl class="expense-advance__preview">
            <div><dt>{{ $from->project->name }} · {{ $from->name }}</dt><dd>{{ $sent ? 'Sin cambios' : '−'.$amount }}</dd></div>
            <div><dt>{{ $to->project->name }} · {{ $to->name }}</dt><dd>{{ $sent ? 'Sin cambios' : '+'.$amount }}</dd></div>
            <div><dt>{{ $unlink ? 'Presupuesto liberado' : 'Consumo' }} · {{ $from->project->name }}</dt><dd>{{ $month ? $amount : '0,00 €' }}</dd></div>
        </dl>
        @if ($month)
            <p>{{ \Carbon\CarbonImmutable::parse($month)->format('m/Y') }} · {{ $category->name }}{{ $subcategory ? ' / '.$subcategory->name : '' }}</p>
        @endif
        <p class="collection__hint">El presupuesto y los ingresos ordinarios de {{ $to->project->name }} se mantienen. El detalle de la ficha solo se guarda en ese proyecto.</p>
        <h2 class="project-transfers__title">{{ $party->name }} · {{ count($rows) }} {{ count($rows) === 1 ? 'adelanto' : 'adelantos' }}</h2>
        <div class="settlement__rows">
            @foreach ($rows as $row)
                <div class="settlement__row">
                    <span><strong>{{ $row['concept'] }}</strong><small>{{ \Carbon\CarbonImmutable::parse($row['date'])->format('d/m/Y') }} · Quedará pendiente {{ $money($row['pending']) }}</small></span>
                    <span class="settlement__part"><small>{{ $unlink ? 'Reabrir' : 'Compensar' }}</small><strong>{{ $money($row['amount']) }}</strong></span>
                </div>
            @endforeach
        </div>
        <form class="collection__actions" method="post" action="{{ route('project-transfers.confirm', $project) }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <a class="button button--quiet" href="{{ $back }}">Cancelar</a>
            <button type="submit" class="button button--primary">{{ $unlink ? 'Desvincular y conservar transferencia' : 'Confirmar reembolso' }}</button>
        </form>
    </section>
@endsection
