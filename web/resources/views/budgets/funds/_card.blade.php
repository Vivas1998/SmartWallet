@php
    $params = [$project, $fund, 'month' => $month->format('Y-m')];
    $canDelete = ! $fund->first_used_at && ! $fund->used_cycles_exists && ! $fund->events_exists;
@endphp
<article class="fund-card" aria-labelledby="fund-{{ $fund->id }}" style="--fund-color: {{ $fund->color }}">
    <header class="fund-card__heading">
        <span class="fund-card__icon"><x-nav-icon :name="$fund->icon"/></span>
        <div>
            <h3 class="fund-card__title" id="fund-{{ $fund->id }}">{{ $fund->name }}</h3>
            <p>{{ $fund->frequencyLabel() }}{{ $fund->auto_renew ? ' · Renovación automática' : '' }}</p>
        </div>
        @if($archived)
            <span class="badge badge--muted">Archivado</span>
        @elseif($cycle?->closed_at)
            <span class="badge badge--muted">Cerrado</span>
        @elseif($cycle && ! $balance['pending_cents'])
            <span class="badge badge--success">Cubierto</span>
        @elseif($cycle && $cycle->due_on->lt($today))
            <span class="badge badge--warning">Vencido</span>
        @elseif($cycle && $cycle->start_month->gt($today))
            <span class="badge badge--muted">Próximo</span>
        @endif
    </header>
    @if($cycle)
        @php
            $pending = $balance['pending_cents'];
            $progress = $pending === 0 ? 100 : max(0, min(99, (int) floor(($cycle->target_cents - $pending) * 100 / $cycle->target_cents)));
        @endphp
        <div class="fund-card__progress">
            <div class="fund-card__amount">
                <strong>{{ $money($balance['available_cents']) }}</strong> disponibles
                <b>{{ $progress }} %</b>
            </div>
            <div class="progress-bar" role="progressbar" aria-label="Objetivo cubierto de {{ $fund->name }}"
                 aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress }}">
                <span class="progress-bar__value" style="width: {{ $progress }}%"></span>
            </div>
        </div>
        <dl class="fund-card__values">
            <div><dt>Objetivo</dt><dd>{{ $money($cycle->target_cents) }}</dd></div>
            <div><dt>Por reservar</dt><dd>{{ $money($pending) }}</dd></div>
            <div><dt>Vencimiento</dt><dd>{{ $cycle->due_on->format('d/m/Y') }}</dd></div>
            <div><dt>{{ $quota ? 'Cuota · '.$next->locale('es')->translatedFormat('M Y') : 'Cuota prevista' }}</dt>
                <dd>{{ $quota ? $money($quota) : 'Sin cuota' }}</dd></div>
        </dl>
        <details class="fund-card__details">
            <summary>Detalles del ciclo</summary>
            <dl class="fund-card__values">
                <div><dt>Inicio</dt><dd>{{ ucfirst($cycle->start_month->locale('es')->translatedFormat('F Y')) }}</dd></div>
                <div><dt>Saldo inicial</dt><dd>{{ $money($balance['opening_cents']) }}</dd></div>
                <div><dt>Cuota mensual</dt><dd>{{ $cycle->monthly_cents ? $money($cycle->monthly_cents).' fija' : 'Calculada' }}</dd></div>
                <div><dt>Pagado</dt><dd>{{ $money($balance['paid_cents']) }}</dd></div>
                <div><dt>Categoría</dt><dd>{{ $fund->category?->name ?? 'Sin categoría' }}{{ $fund->subcategory ? ' / '.$fund->subcategory->name : '' }}</dd></div>
            </dl>
        </details>
        <a class="text-link" href="{{ route('budgets.funds.history', $params) }}">Ciclos y reservas</a>
    @else
        <p>Sin ciclo registrado.</p>
    @endif
    @if($canManage)
        <footer class="fund-card__actions">
            @if($archived)
                <form action="{{ route('budgets.funds.restore', $params) }}" method="post">
                    @csrf
                    <button class="button button--secondary button--small" type="submit">Restaurar</button>
                </form>
            @else
                @if($cycle && ! $cycle->closed_at)
                    <a class="button button--secondary button--small" href="{{ route('budgets.funds.edit', $params) }}">Editar</a>
                @endif
                <form action="{{ route('budgets.funds.archive', $params) }}" method="post"
                      data-confirm="¿Archivar «{{ $fund->name }}»?" data-confirm-label="Archivar fondo"
                      data-confirm-message="Se conservarán el saldo y el historial. Al restaurar se retomarán las cuotas desde ese mes, sin reservar los meses archivados.">
                    @csrf
                    <button class="button button--quiet button--small" type="submit">Archivar</button>
                </form>
            @endif
            @if($canDelete)
                <form action="{{ route('budgets.funds.destroy', $params) }}" method="post"
                      data-confirm="¿Eliminar «{{ $fund->name }}»?" data-confirm-label="Eliminar fondo"
                      data-confirm-message="Este fondo sin uso se eliminará definitivamente. Esta acción es irreversible.">
                    @csrf
                    @method('DELETE')
                    <button class="button button--danger-quiet button--small" type="submit">Eliminar</button>
                </form>
            @endif
        </footer>
    @endif
</article>
