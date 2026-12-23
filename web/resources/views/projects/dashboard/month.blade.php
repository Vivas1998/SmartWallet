@php
    $expenseProgress = $budget->total_limit_cents > 0 ? max(0, min(100, (int) round(($expenseCents / $budget->total_limit_cents) * 100))) : ($expenseCents > 0 ? 100 : 0);
    $incomeProgress = max($budget->total_limit_cents, $incomeCents) > 0 ? min(100, (int) round(($incomeCents / max($budget->total_limit_cents, $incomeCents)) * 100)) : 0;
    $remainingProgress = $budget->total_limit_cents > 0 ? max(0, min(100, (int) round(($remainingCents / $budget->total_limit_cents) * 100))) : 0;
@endphp
<section class="dashboard-heading">
    <div>
        <p class="eyebrow">{{ ucfirst($month->locale('es')->translatedFormat('F Y')) }}</p>
        <h2 class="section-heading__title">Así va el mes</h2>
    </div>
    @can('recordMovements', $project)
        <a class="button button--primary" href="{{ route('movements.create', $project) }}">+ Añadir movimiento</a>
    @endcan
</section>

<div class="metric-rings">
    <a class="metric-ring-card metric-ring-card--income" href="{{ route('movements.index', ['project' => $project, 'type' => 'income']) }}">
        <span class="metric-ring-card__ring" style="--ring-progress: {{ $incomeProgress }}%"><span aria-hidden="true">↑</span></span>
        <span class="metric-ring-card__copy"><small>Ingresos</small><strong>{{ $formatMoney($incomeCents) }}</strong><span>registrados este mes</span></span>
    </a>
    <a class="metric-ring-card metric-ring-card--expense" href="{{ route('movements.index', ['project' => $project, 'type' => 'expense']) }}">
        <span class="metric-ring-card__ring" style="--ring-progress: {{ $expenseProgress }}%"><span aria-hidden="true">↓</span></span>
        <span class="metric-ring-card__copy"><small>Gasto neto</small><strong>{{ $formatMoney($expenseCents) }}</strong><span>{{ $formatMoney($refundCents) }} devuelto</span></span>
    </a>
    <a class="metric-ring-card {{ $remainingCents < 0 ? 'metric-ring-card--danger' : 'metric-ring-card--budget' }}" href="{{ route('budgets.index', $project) }}">
        <span class="metric-ring-card__ring" style="--ring-progress: {{ $remainingCents < 0 ? 100 : $remainingProgress }}%"><span aria-hidden="true">€</span></span>
        <span class="metric-ring-card__copy"><small>Presupuesto disponible</small><strong>{{ $formatMoney($remainingCents) }}</strong><span>{{ $formatMoney($consumedCents) }} consumidos de {{ $formatMoney((int) $budget->total_limit_cents) }}</span></span>
    </a>
</div>
