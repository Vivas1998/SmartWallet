@extends('layouts.app')

@section('title', 'Movimientos de '.$project->name)

@section('content')
    @php($formatMoney = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €')
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Registro financiero</p>
            <h1 class="page-heading__title">Movimientos</h1>
            <p class="page-heading__intro">Consulta gastos, ingresos, transferencias y devoluciones sin mezclar proyectos.</p>
        </div>
        <div class="button-group"><a class="button button--quiet" href="{{ route('planned-movements.index', $project) }}">Planificaciones</a><a class="button button--secondary" href="{{ route('project-transfers.index', $project) }}">Entre proyectos</a>@can('recordMovements', $project)<a class="button button--secondary" href="{{ route('movements.transfer.create', $project) }}">↔ Transferir</a><a class="button button--primary" href="{{ route('movements.create', $project) }}">+ Añadir gasto o ingreso</a>@endcan @can('viewPrivateDetails', $project)<a class="button button--quiet" href="{{ route('movements.trash', $project) }}">Papelera</a>@endcan</div>
    </header>

    @if (request()->filled('movement'))
        <div class="range-heading">
            <strong>Movimiento de Adelantos</strong>
            <a class="button button--secondary button--small" href="{{ route('movements.index', [$project, 'month' => $month->format('Y-m')]) }}">Ver todo el mes</a>
        </div>
    @elseif($customRange)
        <div class="range-heading"><div><span class="eyebrow">Periodo personalizado</span><strong>{{ $rangeStart->format('d/m/Y') }} — {{ $rangeEnd->format('d/m/Y') }}</strong></div><a class="button button--secondary button--small" href="{{ route('movements.index', ['project' => $project, 'month' => $month->format('Y-m')]) }}">Volver al mes</a></div>
    @else
        <nav class="month-switcher" aria-label="Cambiar mes">
            <a class="button button--secondary button--small" href="{{ route('movements.index', array_merge(request()->except(['page', 'from', 'to']), ['project' => $project, 'month' => $month->subMonth()->format('Y-m')])) }}">← Anterior</a>
            <div class="month-switcher__current"><span class="eyebrow">Mes consultado</span><strong>{{ ucfirst($month->locale('es')->translatedFormat('F Y')) }}</strong></div>
            <a class="button button--secondary button--small" href="{{ route('movements.index', array_merge(request()->except(['page', 'from', 'to']), ['project' => $project, 'month' => $month->addMonth()->format('Y-m')])) }}">Siguiente →</a>
        </nav>
    @endif

    <form class="filter-panel" method="get" action="{{ route('movements.index', $project) }}">
        <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
        <div class="filter-panel__grid filter-panel__grid--movements">
            <div class="field"><label class="field__label" for="filter-type">Tipo</label><select class="field__control" id="filter-type" name="type"><option value="">Todos</option>@foreach (\App\Enums\MovementType::cases() as $type)<option value="{{ $type->value }}" @selected(request('type') === $type->value)>{{ $type->label() }}</option>@endforeach</select></div>
            <div class="field"><label class="field__label" for="filter-account">Cuenta</label><select class="field__control" id="filter-account" name="account"><option value="">Todas</option>@foreach ($accounts as $account)<option value="{{ $account->id }}" @selected((string) request('account') === (string) $account->id)>{{ $account->name }}</option>@endforeach</select></div>
            <div class="field"><label class="field__label" for="filter-category">Categoría</label><select class="field__control" id="filter-category" name="category"><option value="">Todas</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) request('category') === (string) $category->id)>{{ $category->name }}</option>@endforeach</select></div>
            <div class="field"><label class="field__label" for="filter-member">Miembro</label><select class="field__control" id="filter-member" name="member"><option value="">Todos</option>@foreach ($members as $member)<option value="{{ $member->id }}" @selected((string) request('member') === (string) $member->id)>{{ $member->name }}</option>@endforeach</select></div>
            <div class="field filter-panel__wide"><label class="field__label" for="filter-tag">Etiqueta</label><select class="field__control" id="filter-tag" name="tag"><option value="">Todas</option>@foreach ($tags as $tag)<option value="{{ $tag->id }}" @selected((string) request('tag') === (string) $tag->id)># {{ $tag->name }}{{ $tag->archived_at ? ' (archivada)' : '' }}</option>@endforeach</select></div>
            <div class="field filter-panel__wide">
                <label class="field__label" for="filter-advance-party">Persona o entidad</label>
                <select class="field__control" id="filter-advance-party" name="advance_party">
                    <option value="">Todas las fichas</option>
                    @foreach ($advanceParties as $party)
                        <option value="{{ $party->id }}" @selected(request()->integer('advance_party') === $party->id)>{{ $party->name }}{{ $party->archived_at ? ' (archivada)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field filter-panel__wide">
                <label class="field__label" for="filter-advance-state">Estado del gasto</label>
                <select class="field__control" id="filter-advance-state" name="advance_state">
                    <option value="">Todos los estados</option>
                    @foreach ($advanceStates as $state => $label)
                        <option value="{{ $state }}" @selected(request('advance_state') === $state)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field"><label class="field__label" for="filter-from">Desde <span class="field__optional">opcional</span></label><input class="field__control" id="filter-from" name="from" type="date" value="{{ request('from') }}"></div>
            <div class="field"><label class="field__label" for="filter-to">Hasta <span class="field__optional">opcional</span></label><input class="field__control" id="filter-to" name="to" type="date" value="{{ request('to') }}"></div>
            <div class="field filter-panel__search"><label class="field__label" for="filter-search">Buscar concepto</label><input class="field__control" id="filter-search" name="search" value="{{ request('search') }}"></div>
            <button class="button button--secondary filter-panel__button" type="submit">Aplicar filtros</button>
        </div>
        @if ($customFieldDefinitions->isNotEmpty())
            <details class="custom-filter-panel" @if($hasCustomFilters) open @endif>
                <summary><strong>Filtros de información adicional</strong><small>Texto contenido, intervalos y valores sí/no</small></summary>
                <div class="custom-filter-panel__grid">
                    @foreach ($customFieldDefinitions as $definition)
                        <fieldset class="custom-filter-field">
                            <legend>{{ $definition->name }}@if($definition->isArchived()) <span class="field__optional">archivado</span>@endif</legend>
                            @if ($definition->type === \App\Enums\CustomFieldType::Text)
                                <label class="field"><span class="field__label">Contiene</span><input class="field__control" name="custom_filters[{{ $definition->id }}][value]" value="{{ request('custom_filters.'.$definition->id.'.value') }}" maxlength="255"></label>
                            @elseif ($definition->type === \App\Enums\CustomFieldType::Number)
                                <div class="custom-filter-field__range"><label class="field"><span class="field__label">Mínimo</span><input class="field__control" name="custom_filters[{{ $definition->id }}][min]" value="{{ request('custom_filters.'.$definition->id.'.min') }}" inputmode="decimal"></label><label class="field"><span class="field__label">Máximo</span><input class="field__control" name="custom_filters[{{ $definition->id }}][max]" value="{{ request('custom_filters.'.$definition->id.'.max') }}" inputmode="decimal"></label></div>
                            @elseif ($definition->type === \App\Enums\CustomFieldType::Date)
                                <div class="custom-filter-field__range"><label class="field"><span class="field__label">Desde</span><input class="field__control" name="custom_filters[{{ $definition->id }}][from]" value="{{ request('custom_filters.'.$definition->id.'.from') }}" type="date"></label><label class="field"><span class="field__label">Hasta</span><input class="field__control" name="custom_filters[{{ $definition->id }}][to]" value="{{ request('custom_filters.'.$definition->id.'.to') }}" type="date"></label></div>
                            @else
                                <label class="field"><span class="field__label">Valor</span><select class="field__control" name="custom_filters[{{ $definition->id }}][value]"><option value="">Cualquiera</option><option value="1" @selected(request('custom_filters.'.$definition->id.'.value') === '1')>Sí</option><option value="0" @selected(request('custom_filters.'.$definition->id.'.value') === '0')>No</option></select></label>
                            @endif
                        </fieldset>
                    @endforeach
                </div>
            </details>
        @endif
        <div class="filter-panel__footer">
            <p>La vista exportada respeta el mes y todos los filtros aplicados.</p>
            @can('viewPrivateDetails', $project)
            <div class="button-group"><a class="button button--secondary button--small" href="{{ route('movements.export', array_merge(request()->query(), ['project' => $project, 'scope' => 'filtered', 'month' => $month->format('Y-m')])) }}">Exportar esta vista CSV</a><a class="button button--quiet button--small" href="{{ route('movements.export', ['project' => $project, 'scope' => 'all']) }}">Exportar todo el proyecto</a></div>
            @endcan
        </div>
    </form>

    @if ($advanceCharges && ($advanceCharges->isNotEmpty() || $advanceCharges->hasPages()))
        <details class="advance-report advance-report--charges" id="advance-charges" @if ($movements->isEmpty() || request()->filled('imputaciones')) open @endif>
            <summary>Presupuesto de adelantos sin apunte bancario</summary>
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
        <div class="movement-table-wrap">
            <table class="movement-table">
                <thead><tr><th>Fecha</th><th>Concepto</th><th>Categoría</th><th>Cuenta</th><th>Miembro</th><th class="movement-table__amount">Importe</th><th>Acciones</th></tr></thead>
                <tbody>
                    @foreach ($movements as $movement)
                        <tr id="movement-{{ $movement->id }}">
                            <td data-label="Fecha">{{ $movement->occurred_on->format('d/m/Y') }}</td>
                            <td data-label="Concepto"><strong>{{ $movement->concept }}</strong><span class="movement-type movement-type--{{ $movement->type->value }}">{{ $movement->typeLabel() }}</span>
                                @if ($movement->advance)
                                    <small>
                                        <a class="expense-advance__link" href="{{ route('advances.show', [$project, $movement->advance->party_id, 'focus' => $movement->advance->id]) }}#advance-{{ $movement->advance->id }}">
                                            Adelanto · {{ $movement->advance->party->name }}
                                        </a>
                                        <span class="advance-history__state">{{ $advanceStates[! $movement->advance->applied_cents ? 'pending' : ($movement->advance->applied_cents < $movement->advance->amount_cents ? 'partial' : 'settled')] }}</span>
                                        Presupuesto {{ number_format($movement->budget_amount_cents / 100, 2, ',', '.') }} € ·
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
                                @if($movement->tags->isNotEmpty())<span class="movement-tags">@foreach($movement->tags as $tag)<span class="tag-chip tag-chip--small"># {{ $tag->name }}</span>@endforeach</span>@endif @if($movement->generated_automatically_at)<small>Generado automáticamente · visible en el calendario</small>@elseif($movement->plannedMovement)<small>Realizado desde una planificación · visible en el calendario</small>@elseif($movement->show_in_calendar)<small>Seleccionado para el calendario</small>@endif @if(filled($movement->notes))<details class="movement-notes"><summary>Notas</summary><p>{{ $movement->notes }}</p></details>@endif @if($movement->customFieldValues->isNotEmpty())<details class="movement-custom-fields"><summary>Información adicional</summary><dl>@foreach($movement->customFieldValues->sortBy(fn($value) => $value->definition->position) as $customValue)<div><dt>{{ $customValue->definition->name }}</dt><dd>{{ $customValue->displayValue() }}</dd></div>@endforeach</dl></details>@endif</td>
                            <td data-label="Categoría">{{ $movement->category?->name ?? '—' }}@if ($movement->subcategory)<small>{{ $movement->subcategory->name }}</small>@elseif ($movement->originalMovement)<small>Vinculada a {{ $movement->originalMovement->concept }}</small>@endif</td>
                            <td data-label="Cuenta">{{ $movement->account?->name }}@if ($movement->destinationAccount)<small>→ {{ $movement->destinationAccount->name }}</small>@endif</td>
                            <td data-label="Miembro">{{ $movement->paidBy?->name ?? '—' }}</td>
                            @php($amountPrefix = match($movement->type) { \App\Enums\MovementType::Expense => '−', \App\Enums\MovementType::Income, \App\Enums\MovementType::Refund => '+', default => '' })
                            <td class="movement-table__amount movement-table__amount--{{ $movement->type->value }}" data-label="Importe">{{ $movement->transfer_pair ? ($movement->transfer_side === 'sent' ? '−' : '+') : $amountPrefix }}{{ $movement->formattedAmount() }}</td>
                            <td data-label="Acciones"><div class="table-actions">@if($movement->transfer_pair)<a class="text-link" href="{{ route('project-transfers.index', ['project' => $project, 'from' => $movement->occurred_on->toDateString(), 'to' => $movement->occurred_on->toDateString()]) }}">Ver transferencia</a>@elseif($movement->loan_id)<a class="text-link" href="{{ route('loans.show', [$project, $movement->loan_id]) }}">Ver crédito</a>@elseif($movement->advanceOperations->isNotEmpty())
                                @php($linkedParties = $movement->advanceOperations->unique('party_id'))
                                @foreach ($linkedParties as $operation)
                                    @if ($operation->contribution_id)
                                        <a class="text-link" href="{{ route('advances.show', [$project, $operation->party_id, 'contribution' => $operation->contribution_id]) }}#contributions">Ver aportación</a>
                                    @else
                                        <a class="text-link" href="{{ route('advances.show', [$project, $operation->party_id, 'focus' => $operation->allocations->first()?->advance_id]) }}">Ver adelanto{{ $linkedParties->count() > 1 ? ' · '.$operation->party->name : '' }}</a>
                                    @endif
                                @endforeach
                            @else @can('recordMovements', $project)<a class="text-link" href="{{ route('movements.edit', [$project, $movement]) }}">Editar</a>@if ($movement->type === \App\Enums\MovementType::Expense && (int) $movement->refunded_cents < ($movement->budget_amount_cents ?? $movement->amount_cents))<a class="text-link" href="{{ route('movements.refund.create', [$project, $movement]) }}">Devolver</a>@endif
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
        {{ $movements->links() }}
    @endif
@endsection
