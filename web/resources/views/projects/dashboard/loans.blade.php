@php($loans = $cards['loans'])
<x-dashboard-card title="Créditos" icon="bank" subtitle="Capital pendiente" :href="route('loans.index', $project)" link="Ver créditos">
    @if ($loans->isNotEmpty())
        <strong class="summary-card__amount">{{ $formatMoney($loans->sum('remaining_cents')) }}</strong>
        <ul class="summary-card__list">
            @foreach ($loans->take(3) as $loan)
                <li class="summary-card__line">
                    <span>{{ $loan->name }}
                        @if ($loan->next_on)
                            <small @class(['summary-card__caption', 'text-danger' => $loan->next_on->toDateString() < $today->toDateString()])>
                                {{ $loan->next_on->toDateString() < $today->toDateString() ? 'Cuota vencida' : 'Próxima cuota' }} · {{ $loan->next_on->format('d/m/Y') }}
                            </small>
                        @endif
                    </span>
                    <strong>{{ $formatMoney($loan->remaining_cents) }}</strong>
                </li>
            @endforeach
        </ul>
        @if ($loans->count() > 3)<p class="summary-card__caption">Se muestran 3 de {{ $loans->count() }} créditos activos.</p>@endif
    @else
        <p class="summary-card__empty">No hay créditos pendientes.</p>
    @endif
</x-dashboard-card>
