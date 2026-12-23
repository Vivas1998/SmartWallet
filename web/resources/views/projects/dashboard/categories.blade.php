@php($groups = $cards['categories'])
<x-dashboard-card title="Categorías" icon="shapes" :subtitle="'Gasto neto · '.$monthLabel" :href="route('reports.monthly', $project)" link="Ver informe">
    @if ($groups->isNotEmpty())
        <ul class="summary-card__list">
            @foreach ($groups->take(4) as $group)
                <li class="summary-card__line">
                    <span class="summary-card__dot" style="background-color: {{ $group['color'] ?? 'var(--color-text-soft)' }}" aria-hidden="true"></span>
                    <span class="summary-card__concept">{{ $group['name'] ?? 'Sin categoría' }}</span>
                    <strong>{{ $formatMoney($group['expense_cents']) }}</strong>
                </li>
            @endforeach
            @if ($groups->count() > 4)
                <li class="summary-card__line"><span>Resto de categorías</span><strong>{{ $formatMoney($groups->slice(4)->sum('expense_cents')) }}</strong></li>
            @endif
        </ul>
        <p class="summary-card__total">Gasto neto <strong>{{ $formatMoney($groups->sum('expense_cents')) }}</strong></p>
    @else
        <p class="summary-card__empty">Este mes aún no hay gastos ni devoluciones.</p>
    @endif
</x-dashboard-card>
