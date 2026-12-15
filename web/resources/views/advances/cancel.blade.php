@extends('layouts.app')

@section('title', 'Revisar anulación')

@section('content')
    @php
        $money = fn ($cents) => number_format($cents / 100, 2, ',', '.').' €';
        $back = route('advances.show', [$project, $operation->party_id]);
        $unlink = $operation->kind === \App\Enums\AdvanceOperationKind::LinkedIncome;
        $payment = $operation->kind === \App\Enums\AdvanceOperationKind::DifferencePayment;
    @endphp
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ $back }}">← {{ $operation->party->name }}</a>
            <p class="eyebrow">{{ $project->name }} · Adelantos</p>
            <h1 class="page-heading__title">{{ $unlink ? 'Desvincular ingreso' : 'Revisar anulación' }}</h1>
        </div>
    </header>
    <section class="advance-review" aria-labelledby="review-title">
        <div class="advance-review__header">
            <div>
                <p class="eyebrow">{{ $operation->kind->label() }} · {{ $operation->occurred_on->format('d/m/Y') }}</p>
                <h2 class="section-heading__title" id="review-title">{{ $operation->concept }}</h2>
                <p>{{ $operation->party->name }}</p>
            </div>
            <strong>{{ $money($operation->amount_cents) }}</strong>
        </div>
        <h3>Qué cambiará al confirmar</h3>
        <dl class="advance-review__effects">
            <div>
                <dt>{{ $operation->movement?->account?->name ?? 'Cuentas' }}</dt>
                <dd>{{ $bank ? ($bank > 0 ? '+' : '−').$money(abs($bank)) : 'Sin cambios' }}</dd>
            </div>
            <div>
                <dt>Presupuesto disponible{{ $released ? ' · '.$operation->budget_month->format('m/Y') : '' }}</dt>
                <dd>{{ $released ? '+'.$money($released) : 'Sin cambios' }}</dd>
            </div>
            <div>
                <dt>Por recuperar de {{ $operation->party->name }}</dt>
                <dd>{{ $money($summary['pending']) }} @if ($reopened) → <strong>{{ $money($summary['pending'] + $reopened) }}</strong>@endif</dd>
            </div>
            @if ($dueChange || $payment || $preserved)
                <div>
                    <dt>Por pagar a {{ $operation->party->name }}</dt>
                    <dd>{{ $money($summary['due']) }} @if ($dueChange) → <strong>{{ $money($summary['due'] + $dueChange) }}</strong>@endif</dd>
                </div>
            @endif
            @if ($unlink)
                <div><dt>Ingreso ordinario · {{ $operation->occurred_on->format('m/Y') }}</dt><dd>+{{ $money($income) }}</dd></div>
            @endif
        </dl>
        @if ($unlink)
            <p>El ingreso de {{ $money($operation->movement->amount_cents) }} seguirá en la cuenta.
                @if ($otherLinks)Otros {{ $money($otherLinks) }} seguirán vinculados a adelantos.@endif
            </p>
        @elseif ($operation->movement)
            <p>El {{ $payment ? 'pago' : 'abono' }} generado pasará a la papelera durante 30 días. Si necesitas volver a registrarlo, hazlo desde Adelantos para que se actualice también el pendiente.</p>
            @if ($payment && $operation->contribution->voided_at)
                <p>La aportación ya se anuló. Este cambio solo revierte la salida de dinero.</p>
            @endif
        @endif
        @if ($preserved)
            <p class="alert alert--info">Se conservan {{ $money($preserved) }} en pagos reales de esta aportación. Podrás revisarlos y anularlos por separado en la ficha.</p>
        @endif
        @if ($released)
            <p>Se retirará el gasto de {{ $operation->category->name }}{{ $operation->subcategory ? ' / '.$operation->subcategory->name : '' }} y se recalculará el cierre de {{ $operation->budget_month->format('m/Y') }}.</p>
        @endif
        @if ($reopened)
            <div>
                <h3>Importes que volverán a estar pendientes</h3>
                <ul class="advance-review__parts">
                    @foreach ($operation->allocations as $part)
                        <li><span>{{ $part->advance->movement->occurred_on->format('d/m/Y') }} · {{ $part->advance->movement->concept }}</span><strong>+{{ $money($part->amount_cents) }}</strong></li>
                    @endforeach
                </ul>
            </div>
        @endif
        <form class="advance-review__actions" method="post" action="{{ route('advances.cancel', [$project, $operation]) }}">
            @csrf
            <input type="hidden" name="snapshot" value="{{ $snapshot }}">
            <p>La corrección quedará registrada en el historial.</p>
            <div class="button-group">
                <a class="button button--secondary" href="{{ $back }}">Volver sin cambios</a>
                <button class="button button--danger" type="submit">{{ $unlink ? 'Confirmar desvinculación' : 'Confirmar anulación' }}</button>
            </div>
        </form>
    </section>
@endsection
