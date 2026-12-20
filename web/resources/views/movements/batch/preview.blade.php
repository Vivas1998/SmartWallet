@php($money = fn ($cents) => number_format($cents / 100, 2, ',', '.').' €')
<section class="batch-panel" aria-labelledby="batch-review-title">
    <p class="eyebrow">Edición en lote · Vista previa</p>
    <h2 class="batch-panel__title" id="batch-review-title" tabindex="-1">Revisar cambios</h2>
    <p class="batch-panel__intro">{{ $changed ? 'Comprueba los valores antes de confirmar. Solo se guardarán las filas con cambios.' : 'La propuesta mantiene todos los valores actuales. Puedes modificarla o cancelar el lote.' }}</p>
    <dl class="batch-totals">
        <div><dt>Seleccionados</dt><dd>{{ $proposals->count() }}</dd></div>
        <div><dt>Con cambios</dt><dd>{{ $changed }}</dd></div>
        <div><dt>Sin cambios</dt><dd>{{ $proposals->count() - $changed }}</dd></div>
        <div><dt>Con coincidencias</dt><dd>{{ count($duplicates) }}</dd></div>
    </dl>
    @if ($duplicates)
        <p class="batch-panel__note">Hay posibles duplicados. Coinciden la fecha, el importe, la categoría y la subcategoría. Revisa las coincidencias que aparecen junto a cada movimiento.</p>
    @endif
    <h3 class="batch-panel__section">Saldos de las cuentas</h3>
    @forelse ($accounts as $account)
        <div class="batch-change">
            <strong>{{ $account['name'] }}{{ $account['debt'] ? ' · Deuda de tarjeta' : '' }}</strong>
            <span>Antes <b>{{ $money($account['before']) }}</b></span>
            <span>Después <b>{{ $money($account['after']) }}</b></span>
        </div>
    @empty
        <p class="batch__hint">Los saldos se mantienen.</p>
    @endforelse
    <h3 class="batch-panel__section">Presupuesto</h3>
    @forelse ($budgets as $budget)
        <div class="batch-change">
            <strong>{{ $budget['month'] }} · Gasto mensual
                <small>Límite {{ $money($budget['limit']) }}</small>
            </strong>
            <span>Antes <b>{{ $money($budget['total']) }}</b></span>
            <span>Después <b>{{ $money($budget['after']) }}</b></span>
        </div>
        <p class="batch__hint">Consumo de los gastos modificados · {{ $money($budget['selected']) }} antes y {{ $money($budget['selectedAfter']) }} después.</p>
        @foreach ($budget['categories'] as $category)
            <div class="batch-change">
                <strong>{{ $category['name'] }}
                    <small>{{ $category['limit'] > 0 ? 'Límite '.$money($category['limit']) : 'Sin límite' }}</small>
                </strong>
                <span>Antes <b>{{ $money($category['before']) }}</b></span>
                <span>Después <b>{{ $money($category['after']) }}</b>
                    @if ($category['limit'] > 0 && $category['after'] >= $category['limit'])
                        <small class="batch-change__warning">{{ $category['after'] > $category['limit'] ? 'Límite superado' : 'Límite alcanzado' }}</small>
                    @endif
                </span>
            </div>
        @endforeach
    @empty
        <p class="batch__hint">El consumo del presupuesto se mantiene.</p>
    @endforelse
    @if($destinations)
        <h3 class="batch-panel__section">Eventos y fondos</h3>
        @foreach($destinations as $item)
            <div class="batch-change">
                <strong>{{ $item['name'] }}
                    @if($item['limit'])<small>Límite {{ $money($item['limit']) }}</small>@endif
                </strong>
                <span>Antes <b>{{ $money($item['before']) }}</b></span>
                <span>Después <b>{{ $money($item['after']) }}</b>
                    @if($item['limit'] && $item['after'] >= .8 * $item['limit'])
                        <small class="batch-change__warning">{{ $item['after'] > $item['limit'] ? 'Límite superado' : ($item['after'] === $item['limit'] ? 'Límite alcanzado' : 'Consumo de al menos el 80 %') }}</small>
                    @endif
                </span>
            </div>
        @endforeach
    @endif
    <h3 class="batch-panel__section">Cambios por movimiento</h3>
    @foreach ($proposals as $row)
        @php($movement = $row['movement'])
        @php($matches = $duplicates[$movement->id] ?? null)
        <article class="batch-item">
            <h4 class="batch-item__title">{{ $movement->concept }} · {{ $movement->formattedAmount() }}</h4>
            <p class="batch__hint">{{ $movement->occurred_on->format('d/m/Y') }} · {{ $movement->type->label() }} · {{ $movement->account->name }}</p>
            @if($row['cycle'] && $row['covered'] < ($movement->budget_amount_cents ?? $movement->amount_cents))
                <p class="batch-panel__note">El fondo cubre {{ $money($row['covered']) }}. Se imputan {{ $money(($movement->budget_amount_cents ?? $movement->amount_cents) - $row['covered']) }} al presupuesto mensual.</p>
            @endif
            @forelse ($row['diff'] as [$label, $before, $after])
                <div class="batch-change">
                    <strong>{{ $label }}</strong>
                    <span>Antes <b>{{ $before ?? 'Sin valor' }}</b></span>
                    <span>Después <b>{{ $after ?? 'Sin valor' }}</b></span>
                </div>
            @empty
                <p class="batch__hint">Sin cambios</p>
            @endforelse
            @if ($matches)
                <div class="batch-panel__note">
                    @if ($matches['inside'])
                        <div>En el lote coincide con {{ implode(', ', $matches['inside']) }}.</div>
                    @endif
                    @if ($matches['outside'])
                        <div>Fuera del lote coincide con «{{ $matches['example'] }}»{{ $matches['outside'] > 1 ? ' y '.($matches['outside'] - 1).' más' : '' }}.</div>
                    @endif
                </div>
            @endif
        </article>
    @endforeach
    <form method="post" action="{{ route('movements.batch.confirm', $project) }}" data-batch-confirm>
        @if ($reviewToken)
            @csrf
            <input type="hidden" name="review" value="{{ $reviewToken }}">
            @if ($duplicates)
                <label class="batch-choice__label batch-panel__note">
                    <input type="checkbox" name="accept_duplicates" value="1" required>
                    He revisado las coincidencias y quiero conservar estos movimientos.
                </label>
            @endif
        @endif
        <div class="batch__buttons">
            <button type="button" class="button button--quiet" data-batch-cancel>Cancelar lote</button>
            <button type="button" class="button button--secondary" data-batch-adjust>Modificar propuesta</button>
            @if ($reviewToken)
                <button type="submit" class="button button--primary">Confirmar cambios ({{ $changed }})</button>
            @endif
        </div>
    </form>
</section>
