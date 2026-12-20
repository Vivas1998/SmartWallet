@extends('layouts.app')

@section('title', 'Transferencias entre proyectos · '.$project->name)

@section('content')
    @php($money = fn ($cents) => number_format($cents / 100, 2, ',', '.').' €')
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('movements.index', $project) }}">← Movimientos</a>
            <p class="eyebrow">{{ $project->name }}</p>
            <h1 class="page-heading__title">Transferencias entre proyectos</h1>
            <p class="page-heading__intro">Una transferencia ordinaria solo mueve saldo. Al reembolsar adelantos puedes aplicar el gasto al presupuesto de origen.</p>
        </div>
        @can('recordMovements', $project)
            <a class="button button--secondary" href="{{ route('movements.transfer.create', $project) }}">Transferir dentro de este proyecto</a>
        @endcan
    </header>

    <div class="project-transfers">
        @can('recordMovements', $project)
            <details class="project-transfers__panel" @if($errors->any() || ($movements->isEmpty() && $series->isEmpty())) open @endif>
                <summary class="project-transfers__title">Nueva transferencia a otro proyecto</summary>
                @if($sources->isEmpty() || $targets->isEmpty())
                    <p>Necesitas una cuenta de origen activa que no sea una tarjeta de crédito y acceso para registrar movimientos en otro proyecto con una cuenta activa de la misma moneda.</p>
                @else
                    <form method="post" action="{{ route('project-transfers.store', $project) }}" class="project-transfers__form" data-project-transfer>
                        @csrf
                        <label class="field project-transfers__wide"><span class="field__label">Finalidad de la transferencia</span>
                            <select class="field__control" name="purpose">
                                <option value="ordinary">Transferencia ordinaria</option>
                                <option value="reimbursement" @selected(old('purpose') === 'reimbursement')>Reembolsar adelantos</option>
                            </select>
                        </label>
                        <label class="field"><span class="field__label">Desde {{ $project->name }}</span>
                            <select class="field__control" name="source_id" required>
                                @foreach($sources as $account)
                                    <option value="{{ $account->id }}" @selected(old('source_id') == $account->id)>{{ $account->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field"><span class="field__label">Proyecto y cuenta de destino</span>
                            <select class="field__control" name="target_id" required>
                                <option value="">Elige dónde recibir el dinero</option>
                                @foreach($targets as $target)
                                    <optgroup label="{{ $target->name }}">
                                        @foreach($target->financialAccounts as $account)
                                            <option value="{{ $account->id }}" @selected(old('target_id') == $account->id)>{{ $target->name }} · {{ $account->name }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                        </label>
                        @include('movements._transfer-details', ['item' => null])
                        <label class="field"><span class="field__label">Fecha o inicio de la serie</span>
                            <input class="field__control" type="date" name="start_on" data-today="{{ $today->toDateString() }}" value="{{ old('start_on', $today->toDateString()) }}" required>
                        </label>
                        @can('manageRecurrences', $project)
                            <label class="field"><span class="field__label">Frecuencia</span>
                                <select class="field__control" name="frequency">
                                    <option value="">Una sola vez</option>
                                    @foreach(\App\Enums\RecurrenceFrequency::cases() as $frequency)
                                        <option value="{{ $frequency->value }}" @selected(old('frequency') === $frequency->value)>{{ $frequency->label() }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <div data-transfer-repeating>
                                <label class="field"><span class="field__label">Última fecha incluida (opcional)</span>
                                    <input class="field__control" type="date" name="ends_on" value="{{ old('ends_on') }}">
                                </label>
                                <p>Las series se muestran en ambos calendarios. Si eliges una fecha pasada, se registrarán todas las transferencias vencidas hasta hoy.</p>
                            </div>
                        @endcan
                        <div data-transfer-once>
                            <label><input type="checkbox" name="show_in_calendar" value="1" @checked(old('show_in_calendar'))> Mostrar esta transferencia puntual en ambos calendarios</label>
                        </div>
                        <div class="project-transfers__wide">
                            <p>Ambos proyectos verán el concepto, la fecha y el importe. Solo quienes tengan acceso a ambos podrán consultar las dos cuentas. SmartWallet registra la operación en tu contabilidad. El envío bancario lo haces tú.</p>
                            <button class="button button--primary" type="submit">Guardar en ambos proyectos</button>
                        </div>
                    </form>
                @endif
            </details>
        @endcan

        <section class="project-transfers__panel">
            <h2 class="project-transfers__title">Transferencias del periodo</h2>
            <form class="project-transfers__range" method="get">
                <label class="field"><span class="field__label">Desde</span><input class="field__control" type="date" name="from" value="{{ $from }}" required></label>
                <label class="field"><span class="field__label">Hasta</span><input class="field__control" type="date" name="to" value="{{ $to }}" required></label>
                <button class="button button--secondary">Consultar</button>
                <a class="text-link" href="{{ route('project-transfers.index', $project) }}">Este mes</a>
            </form>
            <dl class="project-transfers__totals">
                <div><dt>↗ Enviado</dt><dd>{{ $money($totals['sent'] ?? 0) }}</dd></div>
                <div><dt>↙ Recibido</dt><dd>{{ $money($totals['received'] ?? 0) }}</dd></div>
                <div><dt>Recibido menos enviado</dt><dd>{{ $money(($totals['received'] ?? 0) - ($totals['sent'] ?? 0)) }}</dd></div>
            </dl>
            @forelse($movements as $item)
                @php($peer = $peers->get($item->transfer_pair))
                @php($reimbursement = $item->advanceOperations->first())
                <article class="project-transfers__row" id="transfer-{{ $item->id }}">
                    <div>
                        <strong>{{ $item->concept }}</strong>
                        @if ($reimbursement)
                            <p>{{ $reimbursement->kind->label() }}</p>
                            @if ($reimbursement->budget_month)
                                @include('advances._imputation', ['operation' => $reimbursement])
                            @endif
                        @endif
                        <p>{{ $item->occurred_on->format('d/m/Y') }} · {{ $item->account->name }}{{ $item->transfer_series_id ? ' · Recurrente' : '' }}</p>
                        @if($peer)
                            <a class="text-link" href="{{ route('project-transfers.index', ['project' => $peer->project_id, 'from' => $from, 'to' => $to]) }}">
                                {{ $item->transfer_side === 'sent' ? 'Hacia' : 'Desde' }} {{ $projects[$peer->project_id]->name }} · {{ $peer->account->name }}
                            </a>
                        @endif
                    </div>
                    <strong>{{ $item->transfer_side === 'sent' ? 'Enviado' : 'Recibido' }} · {{ $item->formattedAmount() }}</strong>
                    @if($peer && auth()->user()->can('recordMovements', $project) && $writable->has($peer->project_id))
                        <a class="text-link project-transfers__wide" href="{{ route('project-transfers.reimbursement', [$project, $item]) }}">
                            {{ $reimbursement ? 'Revisar o desvincular reembolso' : 'Vincular a adelantos' }}
                        </a>
                        @unless ($reimbursement)
                        <details class="project-transfers__wide">
                            <summary>Corregir esta transferencia</summary>
                            <form class="project-transfers__form" method="post" action="{{ route('project-transfers.change', [$project, $item]) }}">
                                @csrf @method('patch')
                                @include('movements._transfer-details', ['item' => $item])
                                <button class="button button--secondary" name="action" value="updated">Actualizar ambos movimientos</button>
                                <button class="link-button link-button--danger" name="action" value="trashed" formnovalidate
                                    data-confirm="¿Retirar «{{ $item->concept }}» de ambos proyectos?"
                                    data-confirm-message="{{ $item->formattedAmount() }} · {{ $item->occurred_on->format('d/m/Y') }}. Los dos movimientos pasarán a la papelera durante 30 días y se actualizarán ambos saldos."
                                    data-confirm-label="Retirar de ambos proyectos"
                                    data-confirm-tone="danger">Retirar de ambos proyectos</button>
                            </form>
                        </details>
                        @endunless
                    @endif
                </article>
            @empty
                <p>No hay transferencias entre proyectos en este periodo.</p>
            @endforelse
            {{ $movements->links() }}
        </section>

        <section class="project-transfers__panel">
            <h2 class="project-transfers__title">Series de transferencias</h2>
            @forelse($series as $item)
                @php($other = $item->otherAccount($project))
                @php($canManage = $projects->has($other->project_id) && auth()->user()->can('manageRecurrences', $item->source->project) && auth()->user()->can('recordMovements', $item->target->project))
                <article class="project-transfers__row">
                    <div>
                        <strong>{{ $item->concept }} · {{ $money($item->amount_cents) }}</strong>
                        <p>{{ $item->source->project_id === $project->id ? 'Envío' : 'Recepción' }} · {{ $item->localAccount($project)->name }} · {{ $item->frequency->label() }}</p>
                        @if($projects->has($other->project_id))<p>Otra cuenta · {{ $other->project->name }} · {{ $other->name }}</p>@endif
                        <p>{{ $item->paused_at ? 'En pausa' : 'Próxima el '.$item->next_occurrence_on->format('d/m/Y') }}{{ $item->ends_on ? ' · Hasta el '.$item->ends_on->format('d/m/Y') : '' }}</p>
                    </div>
                    @if($canManage || (! $item->paused_at && auth()->user()->can('manageRecurrences', $project)))
                        <form method="post" action="{{ route('project-transfers.series', [$project, $item]) }}">
                            @csrf @method('patch')
                            <button class="button button--secondary" name="action" value="{{ $item->paused_at ? 'resume' : 'pause' }}">{{ $item->paused_at ? 'Reanudar desde hoy' : 'Pausar' }}</button>
                            @if($item->paused_at)<p>Al reanudar se omiten las fechas anteriores a hoy.</p>@endif
                        </form>
                    @endif
                    @if($canManage)
                        <details class="project-transfers__wide">
                            <summary>Modificar las próximas transferencias</summary>
                            <form class="project-transfers__form" method="post" action="{{ route('project-transfers.series', [$project, $item]) }}">
                                @csrf @method('patch')
                                @include('movements._transfer-details', ['item' => $item])
                                <button class="button button--secondary" name="action" value="update">Guardar para las próximas fechas</button>
                            </form>
                        </details>
                    @endif
                </article>
            @empty
                <p>No hay series activas ni pausadas.</p>
            @endforelse
        </section>
    </div>
@endsection
