@extends('layouts.app')

@php
    $pageTitle = 'Simular amortización';
@endphp
@section('title', $pageTitle)

@section('content')
    @php
        $money = fn ($cents) => number_format($cents / 100, 2, ',', '.').' €';
        $decimal = fn ($cents) => number_format($cents / 100, 2, ',', '');
        $today = now('Europe/Madrid')->toDateString();
    @endphp
    @include('loans._header')
    <div class="loans">
        <p>{{ $loan->name }} · {{ $money($loan->remaining_cents) }} pendientes. Puedes probar distintos importes sin modificar tus cuentas ni programar cargos.</p>
        <form method="get" class="form loan-card" action="{{ route('loans.simulate',[$project,$loan]) }}">
            <div class="loan-form__grid">
                <label class="field">Capital por aportación (€)<input class="field__control" name="extra" inputmode="decimal" required value="{{ request('extra') }}" placeholder="Ej. 100,00"></label>
                <label class="field">Frecuencia<select class="field__control" name="every">
                    @foreach([0=>'Una sola vez',1=>'Cada mes',3=>'Cada trimestre',6=>'Cada semestre',12=>'Cada año'] as $n=>$label)
                        <option value="{{ $n }}" @selected(request()->integer('every')===$n)>{{ $label }}</option>
                    @endforeach
                </select></label>
                <label class="field">Primera aportación<select class="field__control" name="offset">
                    <option value="0">Ahora, antes de la próxima cuota</option>
                    @foreach($base['rows'] as $i=>$row)
                        @unless($loop->last)<option value="{{ $i+1 }}" @selected($offset===$i+1)>Después del {{ $row['date']->format('d/m/Y') }}</option>@endunless
                    @endforeach
                </select></label>
            </div>
            <small>Se mantiene el TIN actual y se aplica la comisión de {{ $loan->fixed_fee_cents ? $money($loan->fixed_fee_cents) : str_replace('.',',',(string)($loan->fee_milli/1000)).' %' }} en cada aportación. Las fechas se calculan por meses completos. El banco puede ajustar los importes.</small>
            <button class="button button--primary">Comparar opciones</button>
        </form>
        @if($scenarios)
            <div class="loans__grid">
                @foreach(['base'=>$base]+$scenarios as $key=>$plan)
                    @php($saving=$base['interest']-$plan['interest']-$plan['fees'])
                    <article class="loan-card">
                        <h2>{{ ['base'=>'Sin amortizar','payment'=>'Reducir cuota','term'=>'Reducir plazo'][$key] }}</h2>
                        <p class="eyebrow">Ahorro neto estimado</p>
                        <strong class="loan-card__amount {{ $saving<0?'text-danger':'' }}">{{ $money($saving) }}</strong>
                        <dl class="loans__facts">
                            <div><dt>Próxima cuota</dt><dd>{{ $money($plan['first']) }}</dd></div>
                            <div><dt>Cuotas pendientes</dt><dd>{{ $plan['months'] }}</dd></div>
                            <div><dt>Meses ahorrados</dt><dd>{{ $base['months']-$plan['months'] }}</dd></div>
                            <div><dt>Final estimado</dt><dd>{{ $plan['end']?->format('d/m/Y') ?? 'Ahora' }}</dd></div>
                            <div><dt>Capital adelantado</dt><dd>{{ $money($plan['advanced']) }}</dd></div>
                            <div><dt>Intereses</dt><dd>{{ $money($plan['interest']) }}</dd></div>
                            <div><dt>Comisiones</dt><dd>{{ $money($plan['fees']) }}</dd></div>
                        </dl>
                        @if($key!=='base')
                            @can('manageLoans',$project)
                                @if($offset===0)<a class="button button--secondary" href="{{ route('loans.payment',[$project,$loan,'kind'=>'extra','capital'=>$extra,'strategy'=>$key]) }}">Preparar solo la primera aportación</a>@endif
                            @endcan
                            @if($plan['rows'])
                                <details>
                                    <summary class="text-link">Evolución por cuotas</summary>
                                    <div class="loans__scroll" tabindex="0" role="region" aria-label="Cuotas simuladas">
                                        <table class="loans__table">
                                            <thead><tr><th>Fecha</th><th>Cuota</th><th>Extra</th><th>Comisión</th><th>Pendiente</th></tr></thead>
                                            <tbody>@foreach($plan['rows'] as $row)
                                                <tr><td>{{ $row['date']->format('m/Y') }}</td><td>{{ $money($row['amount']) }}</td><td>{{ $money($row['extra']) }}</td><td>{{ $money($row['fee']) }}</td><td>{{ $money($row['balance']) }}</td></tr>
                                            @endforeach</tbody>
                                        </table>
                                    </div>
                                </details>
                            @endif
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </div>
@endsection
