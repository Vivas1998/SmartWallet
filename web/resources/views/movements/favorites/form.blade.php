@extends('layouts.app')

@section('title', ($favorite ? 'Editar favorito' : 'Nuevo favorito').' en '.$project->name)

@section('content')
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('movements.favorites.index', $project) }}">← Favoritos</a>
            <p class="eyebrow">{{ $project->name }} · Solo para ti</p>
            <h1 class="page-heading__title">{{ $favorite ? 'Editar favorito' : 'Nuevo favorito' }}</h1>
            <p class="page-heading__intro">Guarda una plantilla sin registrar ningún movimiento. Elige qué importe, notas y campos quieres reutilizar.</p>
        </div>
    </header>

    <form class="form movement-form" action="{{ $favorite ? route('movements.favorites.update', [$project, $favorite->id]) : route('movements.favorites.store', $project) }}" method="post" data-movement-form>
        @csrf
        @if ($favorite)
            @method('patch')
            <input type="hidden" name="revision" value="{{ old('revision', $favorite->revision) }}">
        @endif
        @include('movements._standard-fields', ['template' => true])
        <div class="wizard__actions">
            <a class="button button--secondary" href="{{ route('movements.favorites.index', $project) }}">Cancelar</a>
            @if ($favorite && $errors->has('revision'))
                <a class="button button--primary" href="{{ route('movements.favorites.edit', [$project, $favorite->id]) }}">Ver versión actual</a>
            @else
                <button class="button button--primary" type="submit">{{ $favorite ? 'Guardar cambios' : 'Guardar favorito' }}</button>
            @endif
        </div>
    </form>
@endsection
