@if($budgetEvents->isNotEmpty())
    @php
        $original = isset($movement) ? $movement->budgetLink?->event_id : null;
        $eventChoice = old('event_id', $defaults['event_id'] ?? $original);
    @endphp
    <div class="field field--wide event-payment" data-event-payment>
        @if(isset($movement))
            <input type="hidden" name="event_original" value="{{ $original ?? 'none' }}">
        @endif
        <label class="field__label" for="movement-event">Evento o viaje <span class="field__optional">opcional</span></label>
        <select class="field__control" id="movement-event" name="event_id" aria-describedby="event-help">
            <option value="">Sin evento</option>
            @foreach($budgetEvents as $event)
                <option value="{{ $event->id }}" @selected(is_scalar($eventChoice) && (string) $eventChoice === (string) $event->id)
                        data-tag="{{ $event->tag_id }}" data-label="{{ $event->tag->name }}" data-start="{{ $event->starts_on->toDateString() }}" data-end="{{ $event->ends_on->toDateString() }}"
                        data-fund="{{ $event->fund?->archived_at ? '' : $event->fund_id }}" data-name="{{ $event->fund?->name }}">
                    {{ $event->name }} · {{ $event->starts_on->format('m/Y') }}{{ $event->name !== $event->tag->name ? ' · #'.$event->tag->name : '' }}{{ $event->archived_at ? ' · Archivado' : ($event->finished_at ? ' · Finalizado' : '') }}
                </option>
            @endforeach
        </select>
        <small class="field__hint" id="event-help">El evento suma tu parte del gasto. Si lo cambias o lo quitas, se retira su etiqueta.</small>
        <small class="event-payment__info" data-event-info aria-live="polite"></small>
        <button type="button" class="button button--secondary button--small event-payment__suggest" data-event-suggest hidden></button>
    </div>
@endif
