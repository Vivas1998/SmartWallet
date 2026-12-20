@extends('layouts.app')

@section('title', 'Presupuesto de '.$project->name)

@section('content')
    @php
        $formatMoney = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';
        $formatInput = fn (int $cents) => number_format($cents / 100, 2, ',', '');
        $progress = $budget->total_limit_cents > 0
            ? max(0, min(100, (int) round(($spentCents / $budget->total_limit_cents) * 100)))
            : ($spentCents > 0 ? 100 : 0);
    @endphp

    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Plan mensual compartido</p>
            <h1 class="page-heading__title">Presupuesto</h1>
            <p class="page-heading__intro">Define cuánto queréis gastar y comprueba el margen disponible.</p>
        </div>
    </header>
    @include('budgets._tabs')

    <nav class="month-switcher" aria-label="Cambiar mes">
        <a class="button button--secondary button--small" href="{{ route('budgets.index', ['project' => $project, 'month' => $month->subMonth()->format('Y-m')]) }}">← Anterior</a>
        <div class="month-switcher__current">
            <span class="eyebrow">Mes consultado</span>
            <strong>{{ ucfirst($month->locale('es')->translatedFormat('F Y')) }}</strong>
        </div>
        <a class="button button--secondary button--small" href="{{ route('budgets.index', ['project' => $project, 'month' => $month->addMonth()->format('Y-m')]) }}">Siguiente →</a>
    </nav>

    @if ($project->isArchived())
        <div class="alert alert--warning" role="status">El presupuesto se conserva en modo de solo lectura.</div>
    @endif

    <section class="budget-summary" aria-label="Estado del presupuesto">
        <div class="budget-summary__ring {{ $remainingCents < 0 ? 'budget-summary__ring--danger' : '' }}" style="--ring-progress: {{ $progress }}%">
            <span class="budget-summary__ring-value">{{ $progress }}%</span>
            <span class="budget-summary__ring-label">consumido</span>
        </div>
        <dl class="budget-summary__values">
            <div><dt>Presupuesto</dt><dd>{{ $formatMoney($budget->total_limit_cents) }}</dd></div>
            <div><dt>{{ array_sum($funds) ? 'Consumo del mes' : 'Gasto neto' }}</dt><dd>{{ $formatMoney($spentCents) }}</dd></div>
            <div class="{{ $remainingCents < 0 ? 'budget-summary__negative' : '' }}"><dt>Disponible</dt><dd>{{ $formatMoney($remainingCents) }}</dd></div>
        </dl>
    </section>

    @if (array_sum($funds))
        <details class="fund-impact" open>
            <summary class="fund-impact__summary">Cómo influyen los fondos este mes</summary>
            <dl class="fund-impact__values">
                <div><dt>Gasto neto propio</dt><dd>{{ $formatMoney($baseCents) }}</dd></div>
                <div><dt>Reservas</dt><dd>+{{ $formatMoney($funds['reserved_cents']) }}</dd></div>
                @if($funds['released_cents'])
                    <div><dt>Saldo liberado</dt><dd>−{{ $formatMoney($funds['released_cents']) }}</dd></div>
                @endif
                <div><dt>Pagos cubiertos</dt><dd>−{{ $formatMoney($funds['covered_cents']) }}</dd></div>
                @if($funds['replenished_cents'])
                    <div><dt>Devuelto al fondo</dt><dd>+{{ $formatMoney($funds['replenished_cents']) }}</dd></div>
                @endif
                <div><dt>Consumo del mes</dt><dd>{{ $formatMoney($spentCents) }}</dd></div>
            </dl>
            <p class="fund-impact__note">Las cuotas apartan presupuesto. Al pagar, solo consumes la parte que queda sin cubrir.
                <a class="text-link" href="{{ route('budgets.funds.index', [$project, 'month' => $month->format('Y-m')]) }}">Consultar fondos</a>
            </p>
        </details>
    @endif

    @if ($advanceCharges)
        <p class="alert alert--info">El gasto incluye {{ $formatMoney($advanceCharges) }} de aportaciones, gastos asumidos o reembolsos entre proyectos este mes.
            <a class="text-link" href="{{ route('reports.monthly', [$project, 'month' => $month->format('Y-m')]) }}#advance-report-title">Ver el desglose de adelantos</a>
        </p>
    @endif

    @if ($canManage)
        <form class="form" action="{{ route('budgets.update', $project) }}" method="post">
            @csrf
            @method('PUT')
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">

            <section class="management-panel" aria-labelledby="budget-total-title">
                <div class="management-panel__heading">
                    <div>
                        <p class="eyebrow">Límite global</p>
                        <h2 class="management-panel__title" id="budget-total-title">Presupuesto del mes</h2>
                    </div>
                    <p class="management-panel__intro">Los ingresos no modifican este importe automáticamente.</p>
                </div>
                <div class="field budget-total-field">
                    <label class="field__label" for="total-limit">Importe total</label>
                    <div class="money-field">
                        <input class="field__control money-field__control" id="total-limit" name="total_limit" inputmode="decimal" value="{{ old('total_limit', $formatInput($budget->total_limit_cents)) }}" required>
                        <span class="money-field__suffix">€</span>
                    </div>
                </div>
            </section>

    @endif

    <section aria-labelledby="category-limits-title">
        <div class="section-heading">
            <div>
                <p class="eyebrow">Distribución opcional</p>
                <h2 class="section-heading__title" id="category-limits-title">Límites por categoría y subcategoría</h2>
                <p class="section-heading__intro">Las subcategorías reparten el límite principal sin aumentar el presupuesto del mes.</p>
            </div>
        </div>
        <div class="budget-category-list">
            @forelse ($categories as $category)
                @include('budgets._category')
            @empty
                <div class="empty-state">
                    <h3 class="empty-state__title">Todavía no hay categorías de gasto</h3>
                    <p class="empty-state__copy">Crea una categoría principal para poder distribuir el presupuesto.</p>
                </div>
            @endforelse
        </div>
    </section>

    @if ($canManage)
            <fieldset class="budget-scope">
                <legend class="budget-scope__legend">Aplicar el cambio</legend>
                <label class="choice-card">
                    <input type="radio" name="scope" value="month" @checked(old('scope') === 'month')>
                    <span><strong>Solo este mes</strong><small>Ideal para una excepción, como Navidad.</small></span>
                </label>
                <label class="choice-card">
                    <input type="radio" name="scope" value="future" @checked(old('scope', 'future') === 'future')>
                    <span><strong>Este mes y próximos</strong><small>Copiará también los límites de subcategorías al abrir meses nuevos.</small></span>
                </label>
            </fieldset>

            <div class="form-actions"><button class="button button--primary" type="submit">Guardar presupuesto</button></div>
        </form>
    @endif

    <section class="closure-callout" aria-labelledby="closure-callout-title">
        <div><p class="eyebrow">Fin de mes</p><h2 class="closure-callout__title" id="closure-callout-title">Cierre mensual sin bloquear el periodo</h2><p>{{ $month->endOfMonth()->isPast() ? 'Consulta cuánto sobró y, si quieres, destina una parte a ahorro, inversión o un fondo.' : 'El resumen definitivo y la opción de destinar sobrante estarán disponibles cuando termine el mes.' }}</p></div>
        <a class="button button--secondary" href="{{ route('budgets.closure', ['project' => $project, 'month' => $month->format('Y-m')]) }}">Ver cierre mensual</a>
    </section>
@endsection
