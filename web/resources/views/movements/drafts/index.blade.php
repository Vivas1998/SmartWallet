@extends('layouts.app')

@section('title', 'Borradores de '.$project->name)

@section('content')
    <header class="page-heading draft-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('movements.index', $project) }}">← Movimientos</a>
            <p class="eyebrow">{{ $project->name }} · Solo para ti</p>
            <h1 class="page-heading__title">Borradores</h1>
            <p class="page-heading__intro">Se conservan hasta que los confirmes o descartes. Mientras tanto, tus saldos y presupuestos siguen igual.</p>
        </div>
        <a class="button button--primary" href="{{ route('movements.create', $project) }}">+ Nuevo movimiento</a>
    </header>

    @if ($drafts->isEmpty())
        <section class="empty-state">
            <h2 class="empty-state__title">No tienes borradores pendientes</h2>
            <p class="empty-state__text">Si te falta algún dato al registrar un gasto o un ingreso, pulsa «Guardar borrador» y continúa aquí cuando quieras.</p>
        </section>
    @else
        <ul class="draft-list">
            @foreach ($drafts as $item)
                @php
                    $data = $item->payload;
                    $title = $data['concept'] ?? 'Sin concepto';
                    $income = $data['type'] === 'income';
                    $edited = $item->updatedAt->setTimezone('Europe/Madrid');
                    $review = $reviews[$item->id];
                @endphp
                <li class="draft-row">
                    <div class="draft-row__main">
                        <div class="draft-row__meta">
                            <span class="draft-row__kind {{ $income ? 'draft-row__kind--income' : '' }}">{{ $income ? 'Ingreso' : 'Gasto' }}</span>
                            <span>Editado <time datetime="{{ $edited->toAtomString() }}">{{ $edited->format('d/m/Y · H:i') }}</time></span>
                        </div>
                        <h2 class="draft-row__title">{{ $title }}</h2>
                        @if($review['links'])<p class="draft-row__notice">{{ $review['links'] }}</p>@endif
                        @if ($review['unavailable'])
                            <p class="draft-row__notice">Revisar {{ implode(', ', $review['unavailable']) }}.</p>
                        @endif
                        @if ($review['missing'])
                            <p class="draft-row__notice">{{ count($review['missing']) === 1 ? 'Falta' : 'Faltan' }} {{ \Illuminate\Support\Arr::join($review['missing'], ', ', ' y ') }}.</p>
                        @elseif (! $review['unavailable'])
                            <p class="draft-row__ready">Listo para revisar</p>
                        @endif
                    </div>
                    <div class="draft-row__summary">
                        @if (filled($data['amount'] ?? null))
                            <strong>{{ number_format(\App\Support\Money::toCents($data['amount']) / 100, 2, ',', '.') }} €</strong>
                        @endif
                        <span>{{ isset($data['occurred_on']) ? \Carbon\CarbonImmutable::parse($data['occurred_on'])->format('d/m/Y') : 'Sin fecha' }}</span>
                    </div>
                    <div class="draft-row__actions">
                        <a class="button button--primary button--small" href="{{ route('movements.drafts.edit', [$project, $item->id]) }}">Retomar<span class="sr-only"> {{ $title }}</span></a>
                        <form method="post" action="{{ route('movements.drafts.destroy', [$project, $item->id]) }}"
                              data-confirm="¿Descartar «{{ $title }}»?" data-confirm-label="Descartar borrador" data-confirm-tone="danger"
                              data-confirm-message="Esta acción elimina el borrador definitivamente. No se realizará ningún cargo ni abono.">
                            @csrf
                            @method('delete')
                            <input type="hidden" name="revision" value="{{ $item->revision }}">
                            <button class="link-button link-button--danger" type="submit">Descartar<span class="sr-only"> {{ $title }}</span></button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
