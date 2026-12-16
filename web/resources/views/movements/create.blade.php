@extends('layouts.app')

@section('title', ($draft ? 'Retomar borrador' : 'Nuevo movimiento').' en '.$project->name)

@section('content')
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route($draft ? 'movements.drafts.index' : 'movements.index', $project) }}">← {{ $draft ? 'Borradores' : 'Movimientos' }}</a>
            <p class="eyebrow">{{ $project->name }}</p>
            <h1 class="page-heading__title">{{ $draft ? 'Retomar borrador' : 'Nuevo movimiento' }}</h1>
            @if ($draft)
                <p class="page-heading__intro">Solo tú ves este borrador. Al confirmar, el movimiento se registrará en el proyecto y saldrá de esta lista.</p>
            @elseif ($favorite)
                <p class="page-heading__intro">Desde <strong>{{ $favorite->name }}</strong>. Puedes ajustar los datos sin cambiar tu favorito.</p>
            @else
                <p class="page-heading__intro">Registra un gasto o un ingreso manualmente.</p>
            @endif
        </div>
        @unless ($draft)
            <a class="button button--secondary" href="{{ route('movements.transfer.create', $project) }}">↔ Hacer transferencia</a>
        @endunless
    </header>

    @if ($possibleDuplicate)
        <div class="alert alert--warning" role="alert">
            <p class="alert__title">Puede que este movimiento ya esté registrado.</p>
            <p class="duplicate-warning__text">Coincide en categoría, subcategoría, fecha e importe con “{{ $possibleDuplicate['concept'] }}” del {{ $possibleDuplicate['date'] }} ({{ $possibleDuplicate['amount'] }}). Revisa los datos o pulsa «Guardar igualmente».</p>
        </div>
    @endif

    <form class="form movement-form" action="{{ $draft ? route('movements.drafts.confirm', [$project, $draft->id]) : route('movements.store', $project) }}" method="post" data-movement-form>
        @csrf
        @if ($draft)<input type="hidden" name="revision" value="{{ old('revision', $draft->revision) }}">@endif
        @if ($possibleDuplicate)<input type="hidden" name="allow_duplicate" value="1">@endif

        @include('movements._standard-fields', ['template' => false])

        <div class="wizard__actions favorite-actions">
            <a class="button button--quiet" href="{{ route($draft ? 'movements.drafts.index' : 'movements.index', $project) }}">Cancelar</a>
            @if ($draft && $errors->has('revision') && session()->hasOldInput('revision'))
                <a class="button button--primary" href="{{ route('movements.drafts.edit', [$project, $draft->id]) }}">Ver borrador actualizado</a>
            @else
                <button class="button button--primary" type="submit">{{ $possibleDuplicate ? 'Guardar igualmente' : ($draft ? 'Confirmar movimiento' : 'Guardar movimiento') }}</button>
                <button class="button button--secondary" type="submit" formnovalidate
                        formaction="{{ $draft ? route('movements.drafts.update', [$project, $draft->id]) : route('movements.drafts.store', $project) }}">Guardar borrador</button>
                @unless ($draft)
                    <button class="button button--secondary" type="submit" formnovalidate formaction="{{ route('movements.favorites.create', $project) }}">☆ Guardar como favorito…</button>
                @endunless
            @endif
        </div>
    </form>
@endsection
