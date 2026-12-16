@extends('layouts.app')

@section('title', 'Filtro no disponible')

@section('content')
    <section class="empty-state">
        <h1 class="empty-state__title">No se ha aplicado «{{ $item->name }}»</h1>
        <p class="empty-state__text">Hay criterios que requieren revisión. Podrás corregirlos cuando se restaure el proyecto.</p>
        <a class="button button--secondary" href="{{ route('movements.index', $project) }}">Volver a Movimientos</a>
    </section>
@endsection
