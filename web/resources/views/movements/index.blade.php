@extends('layouts.app')

@section('title', 'Movimientos de '.$project->name)

@section('content')
    @if(session('fund_warning'))
        <p class="alert alert--warning" role="status">{{ session('fund_warning') }}</p>
    @endif
    @php($formatMoney = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €')
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Registro financiero</p>
            <h1 class="page-heading__title">Movimientos</h1>
            <p class="page-heading__intro">Consulta gastos, ingresos, transferencias y devoluciones sin mezclar proyectos.</p>
        </div>
        <div class="button-group movement-tools">
            <a class="button button--quiet" href="{{ route('planned-movements.index', $project) }}">Planificaciones</a>
            <a class="button button--secondary" href="{{ route('project-transfers.index', $project) }}">Entre proyectos</a>
            @can('viewPrivateDetails', $project)<a class="button button--quiet" href="{{ route('movements.trash', $project) }}">Papelera</a>@endcan
            @can('recordMovements', $project)
                <a class="button button--secondary" href="{{ route('movements.transfer.create', $project) }}">↔ Transferir</a>
                <a class="button button--secondary" href="{{ route('movements.favorites.index', $project) }}">
                    <span aria-hidden="true">★</span> Favoritos <span class="movement-tools__count">{{ $favoriteCount }}</span>
                </a>
                @if ($draftCount !== null)
                    <a class="button button--secondary" href="{{ route('movements.drafts.index', $project) }}">
                        Borradores <span class="movement-tools__count">{{ $draftCount }}</span>
                    </a>
                @endif
                @if ($bulk)
                    <button class="button button--secondary movement-tools__select" type="button" data-batch-start
                            aria-controls="movement-batch" aria-expanded="false" hidden>Seleccionar</button>
                @endif
                <a class="button button--primary movement-tools__create" href="{{ route('movements.create', $project) }}">+ Añadir gasto o ingreso</a>
            @endcan
        </div>
    </header>

    @if (session('movement_batch.project') === $project->id)
        @can('viewPrivateDetails', $project)
            @php($receipt = session('movement_batch'))
            <p class="alert alert--success" role="status">
                {{ $receipt['replayed'] ? 'Este lote ya se había aplicado.' : 'Lote aplicado.' }}
                {{ $receipt['count'] === 1 ? '1 movimiento actualizado.' : $receipt['count'].' movimientos actualizados.' }}
                <a class="text-link" href="{{ route('audit-logs.index', [$project, 'batch' => $receipt['batch']]) }}">Ver lote en Auditoría</a>
            </p>
        @endcan
    @endif

    @if (request()->filled('movement'))
        <div class="range-heading">
            <strong>Movimiento de Adelantos</strong>
            <a class="button button--secondary button--small" href="{{ route('movements.index', [$project, 'month' => $month->format('Y-m')]) }}">Ver todo el mes</a>
        </div>
    @elseif($customRange)
        <div class="range-heading"><div><span class="eyebrow">Periodo personalizado</span><strong>{{ $rangeStart->format('d/m/Y') }} — {{ $rangeEnd->format('d/m/Y') }}</strong></div><a class="button button--secondary button--small" href="{{ route('movements.index', ['project' => $project, 'month' => $month->format('Y-m')]) }}">Volver al mes</a></div>
    @else
        <nav class="month-switcher" aria-label="Cambiar mes">
            <a class="button button--secondary button--small" href="{{ route('movements.index', array_merge($values, ['project' => $project, 'month' => $month->subMonth()->format('Y-m')])) }}">← Anterior</a>
            <div class="month-switcher__current"><span class="eyebrow">Mes consultado</span><strong>{{ ucfirst($month->locale('es')->translatedFormat('F Y')) }}</strong><small>{{ $rangeStart->format('d/m/Y') }} — {{ $rangeEnd->format('d/m/Y') }}</small></div>
            <a class="button button--secondary button--small" href="{{ route('movements.index', array_merge($values, ['project' => $project, 'month' => $month->addMonth()->format('Y-m')])) }}">Siguiente →</a>
        </nav>
    @endif

    <section class="filter-panel" aria-label="Filtros de movimientos">
        @include('movements.filters.saved')
        <form method="get" action="{{ route('movements.index', $project) }}">
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            @include('movements.filters.fields', ['editing' => false])
            <div class="filter-panel__footer">
                <div class="button-group">
                    @can('manageMovementFilters', $project)
                        <button class="button button--secondary button--small" type="submit"
                                formaction="{{ route('movements.filters.create', $project) }}">Guardar filtro</button>
                    @endcan
                    <a class="text-link" href="{{ route('movements.index', $project) }}">Limpiar filtros</a>
                </div>
                @can('viewPrivateDetails', $project)
                    <div class="button-group">
                        <a download class="button button--secondary button--small" href="{{ route('movements.export', ['project' => $project, 'scope' => 'filtered'] + $values) }}">Exportar esta vista CSV</a>
                        <a download class="button button--quiet button--small" href="{{ route('movements.export', ['project' => $project, 'scope' => 'all']) }}">Exportar todo el proyecto</a>
                    </div>
                @endcan
            </div>
        </form>
    </section>

    @if ($advanceCharges && ($advanceCharges->isNotEmpty() || $advanceCharges->hasPages()))
        <details class="advance-report advance-report--charges" id="advance-charges" @if ($movements->isEmpty() || request()->filled('imputaciones')) open @endif>
            <summary>Imputaciones de adelantos al presupuesto</summary>
            <p class="advance-report__note">Estas imputaciones forman parte del gasto del periodo. El CSV solo exporta movimientos.</p>
            @include('reports._advance-list', ['events' => $advanceCharges, 'anchor' => 'advance-charges'])
        </details>
    @endif

    @if ($movements->isEmpty() && $advanceCharges?->isNotEmpty())
        <p class="advance-note">No hay movimientos bancarios con estos filtros.</p>
    @elseif ($movements->isEmpty())
        <section class="empty-state">
            <span class="empty-state__icon" aria-hidden="true">↕</span>
            <h2 class="empty-state__title">No hay movimientos en este periodo</h2>
            <p class="empty-state__text">Añade el primer gasto o ingreso, o cambia el periodo para consultar el historial.</p>
            @can('recordMovements', $project)<a class="button button--primary" href="{{ route('movements.create', $project) }}">Añadir movimiento</a>@endcan
        </section>
    @else
        @if ($bulk)
            @include('movements.batch.selection')
        @endif
        <div class="movement-table-wrap" data-batch-table>
            <table class="movement-table">
                <thead><tr><th>Fecha</th><th>Concepto</th><th>Categoría</th><th>Cuenta</th><th>Miembro</th><th class="movement-table__amount">Importe</th><th data-batch-heading>Acciones</th></tr></thead>
                <tbody>
                    @foreach ($movements as $movement)
                        <tr id="movement-{{ $movement->id }}">
                            <td data-label="Fecha">{{ $movement->occurred_on->format('d/m/Y') }}</td>
                            <td data-label="Concepto"><div class="movement-table__detail"><strong>{{ $movement->concept }}</strong><span class="movement-type movement-type--{{ $movement->type->value }}">{{ $movement->typeLabel() }}</span>
                                @php($fundLink = $movement->budgetLink ?? $movement->originalMovement?->budgetLink)
                                @if ($fundLink?->event)
                                    <small><a class="text-link" href="{{ route('budgets.events.index', [$project, 'month' => $month->format('Y-m'), 'group' => $fundLink->event->group(now($project->timezone)->toImmutable())]) }}#evento-{{ $fundLink->event_id }}">Evento · {{ $fundLink->event->name }}</a></small>
                                @endif
                                @if ($fundLink?->cycle)
                                    <small>
                                        <a class="text-link" href="{{ route('budgets.funds.history', [$project, $fundLink->cycle->fund, 'cycle' => $fundLink->cycle_id, 'month' => $month->format('Y-m')]) }}">Fondo · {{ $fundLink->cycle->fund->name }}</a>
                                        @if($movement->budgetLink)
                                            · {{ $formatMoney($fundLink->covered_cents) }} cubiertos
                                            · {{ $formatMoney(($movement->budget_amount_cents ?? $movement->amount_cents) - $fundLink->covered_cents) }} de presupuesto
                                        @endif
                                    </small>
                                @endif
                                @if ($movement->advance)
                                    <small>
                                        <a class="expense-advance__link" href="{{ route('advances.show', [$project, $movement->advance->party_id, 'focus' => $movement->advance->id]) }}#advance-{{ $movement->advance->id }}">
                                            Adelanto · {{ $movement->advance->party->name }}
                                        </a>
                                        <span class="advance-history__state">{{ $advanceStates[! $movement->advance->applied_cents ? 'pending' : ($movement->advance->applied_cents < $movement->advance->amount_cents ? 'partial' : 'settled')] }}</span>
                                        {{ $movement->budgetLink?->cycle_id ? 'Parte propia' : 'Presupuesto' }} {{ number_format($movement->budget_amount_cents / 100, 2, ',', '.') }} € ·
                                        @if ($movement->advance->applied_cents < $movement->advance->amount_cents)
                                            Por recuperar {{ number_format(($movement->advance->amount_cents - $movement->advance->applied_cents) / 100, 2, ',', '.') }} €
                                        @else
                                            Resuelto
                                        @endif
                                        @foreach ($movement->advance->activeAllocations as $part)
                                            @if ($receipt = $part->operation->movement)
                                                <a class="expense-advance__link" href="{{ route('movements.index', [$project, 'month' => $receipt->occurred_on->format('Y-m'), 'movement' => $receipt->id]) }}#movement-{{ $receipt->id }}">
                                                    {{ $part->operation->kind->label() }} · {{ $formatMoney($part->amount_cents) }} · {{ $receipt->concept }}
                                                </a>
                                            @elseif ($part->operation->kind === \App\Enums\AdvanceOperationKind::Contribution)
                                                <a class="expense-advance__link" href="{{ route('advances.show', [$project, $movement->advance->party_id, 'contribution' => $part->operation_id]) }}#contributions">
                                                    Aportación · {{ $formatMoney($part->amount_cents) }} · {{ $part->operation->concept }}
                                                </a>
                                            @else
                                                <span class="settlement__imputation">Asumido como gasto · {{ $formatMoney($part->amount_cents) }} · {{ $part->operation->budget_month?->format('m/Y') }}</span>
                                            @endif
                                        @endforeach
                                    </small>
                                @elseif ($movement->transfer_pair && $movement->advanceOperations->isNotEmpty())
                                    <small>
                                        @foreach ($movement->advanceOperations as $operation)
                                            {{ $operation->kind->label() }}
                                            @if ($operation->budget_month)
                                                <span class="settlement__imputation">Presupuesto de {{ $operation->budget_month->format('m/Y') }} · {{ $formatMoney($operation->amount_cents) }}</span>
                                            @endif
                                            @foreach ($operation->allocations as $part)
                                                <a class="expense-advance__link" href="{{ route('advances.show', [$project, $operation->party_id, 'focus' => $part->advance_id]) }}#advance-{{ $part->advance_id }}">{{ $part->advance->movement->concept }} · {{ $formatMoney($part->amount_cents) }}</a>
                                            @endforeach
                                        @endforeach
                                    </small>
                                @elseif ($movement->type === \App\Enums\MovementType::Income && $movement->advanceOperations->isNotEmpty())
                                    <small>
                                        @foreach ($movement->advanceOperations as $operation)
                                            @foreach ($operation->allocations as $part)
                                                @php($expense = $part->advance->movement)
                                                <a class="expense-advance__link" href="{{ route('movements.index', [$project, 'month' => $expense->occurred_on->format('Y-m'), 'movement' => $expense->id]) }}#movement-{{ $expense->id }}">
                                                    {{ $operation->kind->label() }} · {{ $operation->party->name }} · {{ $formatMoney($part->amount_cents) }} · {{ $expense->concept }}
                                                </a>
                                            @endforeach
                                        @endforeach
                                        Ingreso ordinario {{ $formatMoney($movement->budget_amount_cents) }}
                                    </small>
                                @elseif ($movement->advanceOperations->first()?->contribution_id)
                                    <small>Pago de diferencia · {{ $movement->advanceOperations->first()->party->name }} · Sin consumo adicional de presupuesto</small>
                                @elseif ($movement->type === \App\Enums\MovementType::Expense && ! $movement->loan_id)
                                    <small>{{ $advanceStates['ordinary'] }}</small>
                                @endif
                                @if($movement->tags->isNotEmpty())<span class="movement-tags">@foreach($movement->tags as $tag)<span class="tag-chip tag-chip--small"># {{ $tag->name }}</span>@endforeach</span>@endif @if($movement->generated_automatically_at)<small>Generado automáticamente · visible en el calendario</small>@elseif($movement->plannedMovement)<small>Realizado desde una planificación · visible en el calendario</small>@elseif($movement->show_in_calendar)<small>Seleccionado para el calendario</small>@endif @if(filled($movement->notes))<details class="movement-notes"><summary>Notas</summary><p>{{ $movement->notes }}</p></details>@endif @if($movement->customFieldValues->isNotEmpty())<details class="movement-custom-fields"><summary>Información adicional</summary><dl>@foreach($movement->customFieldValues->sortBy(fn($value) => $value->definition->position) as $customValue)<div><dt>{{ $customValue->definition->name }}</dt><dd>{{ $customValue->displayValue() }}</dd></div>@endforeach</dl></details>@endif</div></td>
                            <td data-label="Categoría"><span class="movement-table__detail">{{ $movement->category?->name ?? '—' }}@if ($movement->subcategory)<small>{{ $movement->subcategory->name }}</small>@elseif ($movement->originalMovement)<small>Vinculada a {{ $movement->originalMovement->concept }}</small>@endif</span></td>
                            <td data-label="Cuenta"><span class="movement-table__detail">{{ $movement->account?->name }}@if ($movement->destinationAccount)<small>→ {{ $movement->destinationAccount->name }}</small>@endif</span></td>
                            <td data-label="Miembro">{{ $movement->paidBy?->name ?? '—' }}</td>
                            <td class="movement-table__amount movement-table__amount--{{ $movement->type->value }}" data-label="Importe">
                                @include('movements._amount', ['balances' => $movementBalances[$movement->id] ?? []])
                            </td>
                            <td data-label="Acciones" data-batch-cell>
                                @if ($bulk)
                                    <div class="batch-choice" hidden>
                                        @if (isset($bulk['blocked'][$movement->id]))
                                            <span class="batch-choice__reason">{{ $bulk['blocked'][$movement->id] }}</span>
                                        @else
                                            <label class="batch-choice__label">
                                                <input type="checkbox" name="ids[]" value="{{ $movement->id }}" form="batch-selection" disabled>
                                                <span>Elegir<span class="sr-only"> {{ $movement->concept }} del {{ $movement->occurred_on->format('d/m/Y') }} por {{ $movement->formattedAmount() }}</span></span>
                                            </label>
                                        @endif
                                    </div>
                                @endif
                                <div class="table-actions">@if($movement->transfer_pair)<a class="text-link" href="{{ route('project-transfers.index', ['project' => $project, 'from' => $movement->occurred_on->toDateString(), 'to' => $movement->occurred_on->toDateString()]) }}">Ver transferencia</a>@elseif($movement->loan_id)<a class="text-link" href="{{ route('loans.show', [$project, $movement->loan_id]) }}">Ver crédito</a>@elseif($movement->advanceOperations->isNotEmpty())
                                @php($linkedParties = $movement->advanceOperations->unique('party_id'))
                                @foreach ($linkedParties as $operation)
                                    @if ($operation->contribution_id)
                                        <a class="text-link" href="{{ route('advances.show', [$project, $operation->party_id, 'contribution' => $operation->contribution_id]) }}#contributions">Ver aportación</a>
                                    @else
                                        <a class="text-link" href="{{ route('advances.show', [$project, $operation->party_id, 'focus' => $operation->allocations->first()?->advance_id]) }}">Ver adelanto{{ $linkedParties->count() > 1 ? ' · '.$operation->party->name : '' }}</a>
                                    @endif
                                @endforeach
                            @else @can('recordMovements', $project)<a class="text-link" href="{{ route('movements.edit', [$project, $movement]) }}">Editar</a>@if ($movement->type === \App\Enums\MovementType::Expense && (int) $movement->refunded_cents < ($movement->budget_amount_cents ?? $movement->amount_cents))<a class="text-link" href="{{ route('movements.refund.create', [$project, $movement]) }}">Devolver</a>@endif
                            @if (in_array($movement->id, $favoriteSources, true))
                                <a class="text-link" href="{{ route('movements.favorites.create', ['project' => $project, 'movement' => $movement->id]) }}" aria-label="Guardar {{ $movement->concept }} como favorito">☆ Favorito</a>
                            @endif
                            @if ($movement->advance && ! $movement->advance->party->archived_at && $movement->advance->applied_cents < $movement->advance->amount_cents)
                                <a class="text-link" href="{{ route('advances.collect', [$project, $movement->advance]) }}">Compensar</a>
                            @endif
                            @if (! $movement->advance?->applied_cents)
                            <form action="{{ route('movements.destroy', [$project, $movement]) }}" method="post"
                                data-confirm="¿Enviar «{{ $movement->concept }}» a la papelera?"
                                data-confirm-message="{{ $movement->formattedAmount() }} · {{ $movement->occurred_on->format('d/m/Y') }}. Se recalcularán los saldos y el presupuesto. Podrás recuperar el movimiento durante 30 días."
                                data-confirm-label="Enviar a la papelera"
                                data-confirm-tone="danger">
                                @csrf @method('delete')<button class="link-button link-button--danger" type="submit">Retirar</button>
                            </form>@endif @endcan @endif</div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div data-batch-pagination>{{ $movements->links() }}</div>
    @endif
@endsection
