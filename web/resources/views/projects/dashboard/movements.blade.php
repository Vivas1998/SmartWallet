<section class="section-heading">
    <div><p class="eyebrow">Actividad del proyecto</p><h2 class="section-heading__title">Últimos movimientos</h2></div>
    <a class="text-link" href="{{ route('movements.index', $project) }}">Ver todos</a>
</section>

@if ($recentMovements->isEmpty())
    <div class="compact-empty"><p>Aún no hay gastos ni ingresos registrados.</p>@can('recordMovements', $project)<a class="text-link" href="{{ route('movements.create', $project) }}">Añadir el primero</a>@endcan</div>
@else
    <div class="recent-movements">
        @foreach ($recentMovements as $movement)
            <article class="recent-movement">
                @php($symbol = match($movement->type) { \App\Enums\MovementType::Expense => '↓', \App\Enums\MovementType::Income => '↑', \App\Enums\MovementType::Refund => '↩', default => '↔' })
                @php($prefix = match($movement->type) { \App\Enums\MovementType::Expense => '−', \App\Enums\MovementType::Income, \App\Enums\MovementType::Refund => '+', default => '' })
                <span class="recent-movement__icon recent-movement__icon--{{ $movement->type->value }}" aria-hidden="true">{{ $symbol }}</span>
                <div class="recent-movement__copy"><strong>{{ $movement->concept }}</strong><span>{{ $movement->loan_id || $movement->transfer_pair ? $movement->typeLabel() : ($movement->category?->name ?? $movement->type->label()) }}@if ($movement->subcategory) · {{ $movement->subcategory->name }}@endif · {{ $movement->occurred_on->format('d/m/Y') }}</span>
                    @php($link = $movement->budgetLink ?? $movement->originalMovement?->budgetLink)
                    @if($link)<span>{{ collect([$link->event?->name, $link->cycle?->fund->name])->filter()->join(' · ') }}</span>@endif
                </div>
                <strong class="recent-movement__amount recent-movement__amount--{{ $movement->type->value }}">{{ $movement->transfer_pair ? ($movement->transfer_side === 'sent' ? '−' : '+') : $prefix }}{{ $movement->formattedAmount() }}</strong>
            </article>
        @endforeach
    </div>
@endif
