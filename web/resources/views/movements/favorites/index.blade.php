@extends('layouts.app')

@section('title', 'Favoritos de '.$project->name)

@section('content')
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('movements.index', $project) }}">← Movimientos</a>
            <p class="eyebrow">{{ $project->name }} · Solo para ti</p>
            <h1 class="page-heading__title">Favoritos</h1>
            <p class="page-heading__intro">Elige una plantilla y revisa el movimiento antes de registrarlo.</p>
        </div>
        <a class="button button--primary" href="{{ route('movements.favorites.create', $project) }}">+ Nuevo favorito</a>
    </header>

    @if ($favorites->isEmpty())
        <section class="empty-state">
            <h2 class="empty-state__title">Guarda aquí tus compras e ingresos habituales</h2>
            <p class="empty-state__text">Para empezar con una compra que ya registraste, pulsa «☆ Favorito» junto al movimiento.</p>
            <a class="button button--secondary" href="{{ route('movements.index', $project) }}">Ver movimientos</a>
        </section>
    @else
        <div class="favorite-list">
            @foreach ($favorites as $item)
                @php
                    $data = $reviews[$item->id]['defaults'];
                    $income = $data['type'] === 'income';
                    $account = $accounts->get($data['financial_account_id'] ?? null);
                    $category = $categories->get($data['category_id'] ?? null);
                    $subcategory = $category?->children->find($data['subcategory_id'] ?? null);
                    $amount = $data['amount'] ?? null;
                @endphp
                <article class="favorite-card" aria-labelledby="favorite-{{ $item->id }}">
                    <div class="favorite-card__heading">
                        <span class="favorite-card__kind {{ $income ? 'favorite-card__kind--income' : '' }}">{{ $income ? 'Ingreso' : 'Gasto' }}</span>
                        <span class="favorite-card__amount">{{ $amount ? number_format(\App\Support\Money::toCents($amount) / 100, 2, ',', '.').' €' : 'Importe variable' }}</span>
                    </div>
                    <h2 class="favorite-card__name" id="favorite-{{ $item->id }}">{{ $item->name }}</h2>
                    @if ($data['concept'] !== $item->name)<p class="favorite-card__concept">{{ $data['concept'] }}</p>@endif
                    <p class="favorite-card__details">{{ $account?->name ?? 'Sin cuenta' }} · {{ $category?->name ?? 'Sin categoría' }}@if ($subcategory) / {{ $subcategory->name }}@endif</p>
                    @if(isset($data['event_id']) || isset($data['fund_id']))
                        <p class="favorite-card__details">{{ collect([$events->get($data['event_id'] ?? null)?->name, $funds->get($data['fund_id'] ?? null)?->name])->filter()->join(' · ') }}</p>
                    @endif
                    @if ($reviews[$item->id]['unavailable'])
                        <p class="favorite-card__warning">Revisar {{ implode(', ', $reviews[$item->id]['unavailable']) }}</p>
                    @endif
                    <div class="favorite-card__actions">
                        <a class="button button--primary button--small" href="{{ route('movements.create', ['project' => $project, 'favorite' => $item->id]) }}">Usar<span class="sr-only"> {{ $item->name }}</span></a>
                        <a class="text-link" href="{{ route('movements.favorites.edit', [$project, $item->id]) }}">Editar<span class="sr-only"> {{ $item->name }}</span></a>
                        <form method="post" action="{{ route('movements.favorites.destroy', [$project, $item->id]) }}"
                              data-confirm="¿Eliminar «{{ $item->name }}»?" data-confirm-label="Eliminar favorito" data-confirm-tone="danger"
                              data-confirm-message="Solo se eliminará esta plantilla privada. Los movimientos que hayas registrado se conservarán.">
                            @csrf
                            @method('delete')
                            <input type="hidden" name="revision" value="{{ $item->revision }}">
                            <button class="link-button link-button--danger" type="submit">Eliminar<span class="sr-only"> {{ $item->name }}</span></button>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
@endsection
