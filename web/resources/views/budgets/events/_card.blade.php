@php
    $state = $event->state($today);
    $params = [$project, $event, 'month' => $month->format('Y-m'), 'group' => $group];
    $limits = $event->limits->keyBy('category_id');
    $ids = $limits->keys()->merge($balance['by_category']->keys())->unique()
        ->sortByDesc(fn ($id) => $balance['by_category']->get($id, 0));
    $warn = $limits->contains(fn ($item) => $balance['by_category']->get($item->category_id, 0) >= .8 * $item->limit_cents);
    $operations = $event->archived_at ? ['restore' => 'Restaurar'] : [
        ...($event->finished_at ? ['reopen' => 'Reabrir'] : []),
        ...($state === 'ongoing' ? ['finish' => 'Finalizar'] : []),
        'archive' => 'Archivar',
    ];
    $explanations = [
        'archive' => 'Se conservarán los límites y los pagos. Podrás restaurar el evento y su etiqueta.',
        'restore' => 'El evento y su etiqueta volverán a estar disponibles. Se conservará su estado de finalización.',
        'finish' => 'Se conservarán las fechas y los importes. Podrás reabrir el evento para corregirlo.',
        'reopen' => 'Podrás editar el evento. Su estado volverá a depender de sus fechas.',
    ];
@endphp
<article class="fund-card event-card" id="evento-{{ $event->id }}" aria-labelledby="event-name-{{ $event->id }}" style="--fund-color: {{ $event->color }}">
    <header class="fund-card__heading">
        <span class="fund-card__icon"><x-nav-icon :name="$event->icon"/></span>
        <div>
            <h3 class="fund-card__title" id="event-name-{{ $event->id }}">{{ $event->name }}</h3>
            <p>{{ $event->starts_on->format('d/m/Y') }}@unless($event->starts_on->equalTo($event->ends_on)) – {{ $event->ends_on->format('d/m/Y') }}@endunless</p>
        </div>
        <span class="badge {{ $state === 'ongoing' ? 'badge--success' : 'badge--muted' }}">{{ $event::STATES[$state] }}</span>
    </header>
    <div>
        <div class="fund-card__amount">
            <strong @class(['event-card__negative' => $balance['remaining_cents'] < 0])>{{ $money($balance['remaining_cents']) }}</strong>
            disponibles
        </div>
        @include('budgets.events._meter', ['label' => $event->name, 'spent' => $balance['spent_cents'], 'limit' => $event->limit_cents])
    </div>
    <dl class="fund-card__values event-card__values">
        <div><dt>Presupuesto total</dt><dd>{{ $money($event->limit_cents) }}</dd></div>
        <div><dt>Gasto neto</dt><dd>{{ $money($balance['spent_cents']) }}</dd></div>
    </dl>
    @if($ids->isNotEmpty())
        <details class="fund-card__details" @if($warn) open @endif>
            <summary>Gasto por categoría ({{ $ids->count() }})</summary>
            <ul class="event-card__categories">
                @foreach($ids as $id)
                    @php
                        $item = $limits->get($id);
                        $value = $balance['by_category']->get($id, 0);
                        $name = $item?->category->name ?? $categories->get($id, 'Sin categoría');
                    @endphp
                    <li>
                        <div class="event-card__row">
                            <strong>{{ $name }}{{ $item?->category->archived_at ? ' · Archivada' : '' }}</strong>
                            <span>{{ $money($value) }} {{ $item ? 'de '.$money($item->limit_cents) : '· Sin límite' }}</span>
                        </div>
                        @if($item)
                            @include('budgets.events._meter', ['label' => $name, 'spent' => $value, 'limit' => $item->limit_cents])
                        @endif
                    </li>
                @endforeach
            </ul>
        </details>
    @else
        <small class="field__hint">Sin límites por categoría.</small>
    @endif
    <div class="event-card__meta">
        <a class="text-link" href="{{ route('budgets.events.payments', [$project, $event, 'month' => $month->format('Y-m')]) }}">Ver gastos</a>
        <span class="tag-chip"># {{ $event->tag->name }}</span>
        @if($event->fund)
            <a class="text-link" href="{{ route('budgets.funds.history', [$project, $event->fund, 'month' => $month->format('Y-m')]) }}">Fondo · {{ $event->fund->name }}{{ $event->fund->archived_at ? ' · Archivado' : '' }}</a>
        @endif
        @if($event->finished_at)<small>Finalizado manualmente el {{ $event->finished_at->setTimezone($project->timezone)->format('d/m/Y') }}</small>@endif
    </div>
    @if($canManage)
        <footer class="fund-card__actions">
            @if(!$event->archived_at && ! $event->finished_at)
                <a class="button button--secondary button--small" href="{{ route('budgets.events.edit', $params) }}">Editar</a>
            @endif
            @foreach($operations as $operation => $action)
                <form action="{{ route('budgets.events.state', $params) }}" method="post" data-confirm="¿{{ $action }} «{{ $event->name }}»?"
                      data-confirm-label="{{ $action }}" data-confirm-message="{{ $explanations[$operation] }}">
                    @csrf
                    <input type="hidden" name="operation" value="{{ $operation }}">
                    <button class="button button--quiet button--small" type="submit">{{ $action }}</button>
                </form>
            @endforeach
            @if(! $event->first_used_at && ! $event->finished_at && ! $event->links_exists)
                <form action="{{ route('budgets.events.destroy', $params) }}" method="post" data-confirm="¿Eliminar «{{ $event->name }}»?"
                      data-confirm-label="Eliminar evento" data-confirm-tone="danger"
                      data-confirm-message="Se eliminarán el evento sin uso y sus límites. Esta acción es irreversible.">
                    @csrf
                    @method('DELETE')
                    <button class="button button--danger-quiet button--small" type="submit">Eliminar</button>
                </form>
            @endif
        </footer>
    @endif
</article>
