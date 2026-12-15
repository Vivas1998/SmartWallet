<nav class="collection__methods" aria-label="Cómo compensar">
    <a href="{{ $formUrl }}" @if ($mode === 'receive') aria-current="page" @endif>Recibir dinero en una cuenta</a>
    <a href="{{ $formUrl }}?method=link" @if ($mode === 'link') aria-current="page" @endif>Vincular un ingreso existente</a>
    <a href="{{ route('advances.settle', [$project, $advance, 'aportacion']) }}" @if ($mode === 'aportacion') aria-current="page" @endif>Compensar una aportación pendiente</a>
    <a href="{{ route('advances.settle', [$project, $advance, 'asumir']) }}" @if ($mode === 'asumir') aria-current="page" @endif>Asumir como gasto propio</a>
</nav>
