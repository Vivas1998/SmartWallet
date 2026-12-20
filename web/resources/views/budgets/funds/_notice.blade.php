@php
    $first = $notice->details[0];
    $reservations = collect($notice->details)->where('kind', 'reservation');
    $renewals = $notice->generated_count - $reservations->count();
    $euros = fn ($value) => number_format($value / 100, 2, ',', '.').' €';
@endphp
<section class="alert alert--warning recovery-notice fund-recovery" role="status">
    <div>
        <p class="alert__title">Actividad recuperada del fondo «{{ $first['concept'] }}»</p>
        <p>
            {{ $reservations->count() }} {{ $reservations->count() === 1 ? 'cuota' : 'cuotas' }}
            · {{ $euros($reservations->sum('amount_cents')) }} en reservas
            @if($renewals) · {{ $renewals }} {{ $renewals === 1 ? 'renovación' : 'renovaciones' }} @endif
        </p>
        <details class="fund-card__details">
            <summary>Ver meses e importes</summary>
            <ul class="alert__list">
                @foreach($notice->details as $item)
                    <li>{{ date('m/Y', strtotime($item['date'])) }} ·
                        @if($item['kind'] === 'renewal')
                            Nuevo ciclo hasta el {{ date('d/m/Y', strtotime($item['due_on'])) }}
                        @else
                            {{ $euros($item['amount_cents']) }} reservados
                        @endif
                    </li>
                @endforeach
            </ul>
        </details>
        <a class="text-link" href="{{ route('budgets.funds.history', [$project, $first['fund_id'], 'month' => $month->format('Y-m')]) }}">Consultar el fondo</a>
    </div>
    @can('manageBudgetFunds', $project)
        <form action="{{ route('recurrence-notices.dismiss', [$project, $notice]) }}" method="post">
            @csrf
            <button type="submit" class="button button--secondary button--small">Marcar como revisado</button>
        </form>
    @endcan
</section>
