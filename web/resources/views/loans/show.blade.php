@extends('layouts.app')

@php
    $pageTitle = $loan->name;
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
        <div class="loans__actions">
            @include('loans._actions')
            @if($loan->remaining_cents)
                <a class="button button--secondary" href="{{ route('loans.simulate',[$project,$loan]) }}">Simular amortización</a>
                @can('manageLoans',$project)<a class="button button--secondary" href="{{ route('loans.edit',[$project,$loan]) }}">Configuración</a>@endcan
            @endif
            <a class="text-link" href="#historial">Historial de pagos</a>
        </div>
        @if($loan->attention)<p class="alert alert--warning">{{ $loan->attention }}</p>@endif
        <div class="loans__grid">
            <section class="loan-card" style="--loan-color: {{ $loan->color }}">
                <p class="eyebrow">{{ \App\Models\Loan::KINDS[$loan->kind] }} @if($loan->lender) · {{ $loan->lender }} @endif · {{ $loan->started_on->format('d/m/Y') }}</p>
                <h2>{{ $loan->remaining_cents ? 'Capital pendiente' : 'Crédito finalizado' }}</h2>
                <div class="loan-card__heading">
                    <div class="loan-card__ring" style="--paid: {{ $loan->progress() }}%"><strong>{{ number_format($loan->progress(),1,',','.') }} %</strong></div>
                    <div><strong class="loan-card__amount">{{ $money($loan->remaining_cents) }}</strong><p>de {{ $money($loan->original_cents) }}</p></div>
                </div>
                <dl class="loans__facts">
                    <div><dt>Capital amortizado</dt><dd>{{ $money($loan->original_cents-$loan->remaining_cents) }}</dd></div>
                    <div><dt>Intereses registrados</dt><dd>{{ $money($payments->sum('interest_cents')) }}</dd></div>
                    <div><dt>Comisiones registradas</dt><dd>{{ $money($payments->sum('fee_cents')) }}</dd></div>
                    <div><dt>Intereses previstos</dt><dd>{{ $money($plan['interest']) }}</dd></div>
                    <div><dt>Total pendiente estimado</dt><dd>{{ $money($loan->remaining_cents+$plan['interest']) }}</dd></div>
                </dl>
                @if($loan->notes)<p>{{ $loan->notes }}</p>@endif
            </section>
            @if($loan->remaining_cents)
                <section class="loan-card">
                    <p class="eyebrow">Próxima cuota · {{ $loan->next_on->format('d/m/Y') }}</p>
                    <h2>{{ $money($plan['first']) }} · {{ $loan->automatic ? 'Automática' : 'Confirmación manual' }}</h2>
                    <p>{{ $plan['months'] }} cuotas hasta {{ $plan['end']->format('d/m/Y') }} · TIN {{ $loan->rate_type==='fixed'?'fijo':'variable' }} del {{ str_replace('.',',',(string)($loan->rate_milli/1000)) }} %</p>
                    <p>Presupuesto · {{ \App\Models\Loan::MODES[$loan->budget_mode] }}</p>
                    @php
                        $points=['0,100'];
                        foreach ($plan['rows'] as $i=>$row) {
                            $points[]=round(400*($i+1)/$plan['months'],2).','.round(100*$row['balance']/$loan->remaining_cents,2);
                        }
                    @endphp
                    <h3>Evolución prevista de la deuda</h3>
                    <svg class="loan-card__chart" viewBox="0 -3 400 106" role="img" aria-label="La deuda baja de {{ $money($loan->remaining_cents) }} a cero en {{ $plan['months'] }} cuotas. Consulta el desglose en el cuadro de amortización.">
                        <polygon points="0,0 {{ implode(' ',$points) }} 400,0" fill="var(--color-primary-soft)"/>
                        <polyline points="{{ implode(' ',$points) }}" fill="none" stroke="currentColor" stroke-width="3"/>
                    </svg>
                    <div class="loan-card__axis"><span>Hoy · {{ $money($loan->remaining_cents) }}</span><span>{{ $plan['end']->format('m/Y') }} · 0 €</span></div>
                    <a class="text-link" href="#cuadro">Ver cuadro de amortización</a>
                </section>
            @endif
        </div>
        @if($loan->remaining_cents)
            <section class="loan-card" id="cuadro">
                <h2>Cuadro de amortización</h2>
                <p>Estimación mensual con el TIN actual y ajuste en la última cuota. Confirma el desglose de tu banco antes de registrar el pago.</p>
                <div class="loans__scroll" tabindex="0" role="region" aria-label="Cuotas pendientes">
                    <table class="loans__table">
                        <thead><tr><th>Vencimiento</th><th>Cuota</th><th>Capital</th><th>Intereses</th><th>Deuda restante</th><th>Estado</th></tr></thead>
                        <tbody>@foreach($plan['rows'] as $row)
                            <tr>
                                <th scope="row">{{ $row['date']->format('d/m/Y') }}</th>
                                <td>{{ $money($row['amount']) }}</td><td>{{ $money($row['capital']) }}</td><td>{{ $money($row['interest']) }}</td><td>{{ $money($row['balance']) }}</td>
                                <td>@if($row['date']->toDateString() < $today)<span class="text-danger">Vencida</span>@elseif($row['date']->toDateString() <= now('Europe/Madrid')->addDays(7)->toDateString())<strong>Próxima</strong>@else Pendiente @endif</td>
                            </tr>
                        @endforeach</tbody>
                    </table>
                </div>
            </section>
        @endif
        <section class="loan-card" id="historial">
            <h2>Historial de pagos</h2>
            @if($loan->original_cents>$loan->opening_cents)
                <p>Al incorporar el crédito ya habías amortizado {{ $money($loan->original_cents-$loan->opening_cents) }}. Puedes vincular recibos anteriores sin volver a restar capital ni cargar la cuenta.</p>
                @can('manageLoans',$project)<a class="text-link" href="{{ route('loans.payment',[$project,$loan,'kind'=>'history']) }}">Vincular recibo histórico</a>@endcan
            @endif
            @if($payments->isEmpty())
                <p>Todavía no hay movimientos registrados para este crédito.</p>
            @else
                <div class="loans__scroll" tabindex="0" role="region" aria-label="Pagos registrados">
                    <table class="loans__table">
                        <thead><tr><th>Fecha</th><th>Operación</th><th>Cuenta</th><th>Importe</th><th>Capital devuelto</th><th>Intereses</th><th>Comisión</th><th>Presupuesto</th></tr></thead>
                        <tbody>@foreach($payments as $payment)
                            <tr>
                                <th scope="row">{{ $payment->occurred_on->format('d/m/Y') }}</th>
                                <td>{{ \App\Models\Loan::PAYMENT_TYPES[$payment->loan_kind] }} @if($payment->loan_due_on) · Pagada (vencía el {{ $payment->loan_due_on->format('d/m/Y') }}) @endif @if($payment->loan_context['linked'] ?? false) · Vinculada @endif</td>
                                <td>{{ $payment->account?->name }}</td><td>{{ $money($payment->amount_cents) }}</td><td>{{ $money($payment->principal_cents) }}</td>
                                <td>{{ $money($payment->interest_cents) }}</td><td>{{ $money($payment->fee_cents) }}</td><td>{{ $money($payment->budget_amount_cents) }}</td>
                            </tr>
                        @endforeach</tbody>
                    </table>
                </div>
            @endif
            @can('manageLoans',$project)
                @if($last)
                    <details><summary class="text-link">Corregir el último pago registrado</summary>
                        <form class="form" method="post" action="{{ route('loans.undo',[$project,$loan]) }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $loan->revision }}">
                            <p>{{ $last->concept }} · {{ $last->occurred_on->format('d/m/Y') }} · {{ $money($last->amount_cents) }}</p>
                            <p>{{ $last->loan_context['linked'] ? 'El gasto original seguirá en la cuenta y dejará de estar vinculado.' : 'El movimiento pasará a la papelera. Si lo restauras será un gasto independiente.' }}
                                Se recuperarán las condiciones de amortización anteriores al pago y se desactivará el registro automático. Las series pausadas seguirán en pausa.</p>
                            <label><input type="checkbox" name="confirm" value="1" required> Confirmo que quiero deshacer este registro.</label>
                            <button class="button button--danger-quiet">Deshacer último pago</button>
                        </form>
                    </details>
                @endif
            @endcan
        </section>
    </div>
@endsection
