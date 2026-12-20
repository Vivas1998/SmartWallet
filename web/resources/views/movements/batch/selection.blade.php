<section class="batch" id="movement-batch" aria-label="Edición en lote" hidden>
    <form class="batch__bar" id="batch-selection" method="post" action="{{ route('movements.batch.edit', $project) }}"
          data-preview="{{ route('movements.batch.preview', $project) }}">
        @csrf
        <input type="hidden" name="page_token" value="{{ $bulk['token'] }}">
        @if ($bulk['count'])
            <label class="batch-choice__label">
                <input type="checkbox" data-batch-all>
                Todas las compatibles
            </label>
            <strong class="batch__counter" aria-live="polite" data-batch-count>0 de {{ $bulk['count'] }}</strong>
        @else
            <strong>Esta página no tiene movimientos editables en lote.</strong>
        @endif
        <div class="batch__buttons">
            <button type="button" class="button button--quiet button--small" data-batch-cancel>Cancelar</button>
            <button type="submit" class="button button--primary button--small" disabled>Editar selección</button>
        </div>
    </form>
    <p class="batch__hint" data-batch-info>Solo se incluyen gastos e ingresos manuales de esta página. Puedes cambiar su evento o fondo al seleccionar solo gastos compatibles.</p>
    <div class="alert alert--error" data-batch-error role="alert" tabindex="-1" hidden></div>
    <div data-batch-editor hidden></div>
    <div data-batch-review hidden></div>
</section>
