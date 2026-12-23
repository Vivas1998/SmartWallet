@php
    $defaults = \App\Actions\Planning\DashboardLayout::defaults();
    $defaultBlocks = collect($defaults['blocks'])->keyBy('key');
    $indicatorKeys = array_unique([...$defaults['indicators'], ...array_column(\App\Enums\FinancialIndicator::cases(), 'value')]);
    $icons = [
        'month' => 'summary', 'net_worth' => 'wealth', 'accounts' => 'wallet', 'movements' => 'movements',
        'budget' => 'wallet', 'upcoming' => 'calendar', 'categories' => 'shapes', 'indicators' => 'reports',
        'loans' => 'bank', 'savings' => 'target', 'advances' => 'advances', 'funds' => 'folder',
    ];
@endphp
<dialog class="summary-editor" id="dashboard-editor" aria-labelledby="summary-editor-title"
        aria-describedby="summary-editor-description" @if (request()->boolean('personalizar')) open @endif>
    <form method="post" action="{{ route('projects.dashboard.update', $project) }}" autocomplete="off">
        @csrf
        @method('PUT')
        <input type="hidden" name="revision" value="{{ $layoutRevision }}">
        <header class="summary-editor__header">
            <div>
                <h2 class="summary-editor__title" id="summary-editor-title">Personalizar resumen</h2>
                <p id="summary-editor-description">Solo tú verás estos cambios en <strong>{{ $project->name }}</strong>.</p>
            </div>
            <a class="summary-editor__close" data-editor-cancel href="{{ route('projects.show', $project) }}" aria-label="Cerrar sin guardar">
                <x-nav-icon name="close"/>
            </a>
        </header>

        <div class="summary-editor__body">
            <div>
                <div class="summary-editor__help" data-editor-enhanced hidden>
                    <p>Activa los bloques que quieras ver. Arrástralos o usa las flechas para ordenarlos.</p>
                    <button class="text-link summary-editor__jump" type="button" data-editor-jump="preview">Ir a la vista previa ↓</button>
                </div>
                <noscript><p>Elige una posición distinta para cada bloque y guarda los cambios.</p></noscript>
                <ol class="summary-editor__list" data-editor-list aria-label="Orden y visibilidad de los bloques">
                    @foreach ($dashboardBlocks as $block)
                        @php
                            $key = $block['key'];
                            $label = \App\Actions\Planning\DashboardLayout::BLOCKS[$key];
                            $field = 'blocks['.$key.']';
                        @endphp
                        <li class="summary-editor__row" data-key="{{ $key }}" data-title="{{ $label }}"
                            data-default-position="{{ array_search($key, $defaultBlocks->keys()->all(), true) }}"
                            data-default-visible="{{ (int) $defaultBlocks[$key]['visible'] }}"
                            data-default-width="{{ $defaultBlocks[$key]['width'] }}">
                            <span class="summary-editor__grip" data-editor-handle data-editor-enhanced hidden aria-hidden="true">
                                <svg viewBox="0 0 16 24" width="16" height="24" fill="currentColor">
                                    @foreach ([5, 12, 19] as $y)
                                        <circle cx="5" cy="{{ $y }}" r="1.7"/><circle cx="11" cy="{{ $y }}" r="1.7"/>
                                    @endforeach
                                </svg>
                            </span>
                            <select class="summary-editor__position" name="{{ $field }}[position]" data-editor-position aria-label="Posición de {{ $label }}">
                                @for ($position = 1; $position <= count($dashboardBlocks); $position++)
                                    <option value="{{ $position }}" @selected($loop->iteration === $position)>{{ $position }}</option>
                                @endfor
                            </select>
                            <span class="summary-editor__label">{{ $label }}</span>
                            @if ($key === 'month')
                                <input type="hidden" name="{{ $field }}[width]" value="full" data-editor-width>
                                <span class="summary-editor__fixed">Completo</span>
                            @else
                                <select class="summary-editor__width" name="{{ $field }}[width]" data-editor-width aria-label="Ancho de {{ $label }}">
                                    <option value="full" @selected($block['width'] === 'full')>Completo</option>
                                    <option value="half" @selected($block['width'] === 'half')>Mitad</option>
                                </select>
                            @endif
                            <div class="summary-editor__arrows" data-editor-enhanced hidden>
                                <button type="button" class="summary-editor__arrow summary-editor__arrow--up" data-editor-move="-1" aria-label="Subir {{ $label }}">
                                    <x-nav-icon name="down"/>
                                </button>
                                <button type="button" class="summary-editor__arrow" data-editor-move="1" aria-label="Bajar {{ $label }}">
                                    <x-nav-icon name="down"/>
                                </button>
                            </div>
                            <label class="summary-editor__switch">
                                <input type="hidden" name="{{ $field }}[visible]" value="0">
                                <input type="checkbox" class="sr-only" role="switch" aria-label="Mostrar {{ $label }}" name="{{ $field }}[visible]"
                                       data-editor-visible value="1" @checked($block['visible'])>
                                <span aria-hidden="true"></span>
                            </label>
                            @if ($key === 'indicators')
                                <details class="summary-editor__options" data-editor-options>
                                    <summary>Elegir indicadores <span data-editor-selected></span></summary>
                                    <fieldset>
                                        <legend class="sr-only">Indicadores del resumen</legend>
                                        @foreach ($indicatorKeys as $metric)
                                            <label>
                                                <input type="checkbox" name="indicators[]" value="{{ $metric }}"
                                                       data-editor-indicator data-default-selected="{{ (int) in_array($metric, $defaults['indicators'], true) }}"
                                                       @checked(in_array($metric, $selectedIndicators, true))>
                                                {{ \App\Enums\FinancialIndicator::from($metric)->label() }}
                                            </label>
                                        @endforeach
                                    </fieldset>
                                </details>
                                <p class="summary-editor__error" role="alert" data-editor-error hidden>Elige al menos un indicador o desactiva el bloque.</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
                <p class="sr-only" aria-live="polite" aria-atomic="true" data-editor-announcement></p>
            </div>

            <aside class="summary-editor__preview" aria-label="Vista previa del resumen" data-editor-enhanced hidden>
                <div class="summary-editor__preview-heading">
                    <h3 tabindex="-1" data-editor-preview>Vista previa</h3>
                    <span data-editor-count></span>
                </div>
                <div class="summary-editor__tiles" data-editor-tiles>
                    @foreach ($dashboardBlocks as $block)
                        <div class="summary-editor__tile" data-preview="{{ $block['key'] }}">
                            <x-nav-icon :name="$icons[$block['key']]"/>
                            {{ \App\Actions\Planning\DashboardLayout::BLOCKS[$block['key']] }}
                        </div>
                    @endforeach
                </div>
                <p data-editor-empty hidden>Has ocultado todos los bloques. Podrás volver a mostrarlos aquí.</p>
                <p>En móvil, los bloques se muestran en una columna.</p>
                <button class="text-link summary-editor__jump" type="button" data-editor-jump="list">Volver a los bloques ↑</button>
            </aside>
        </div>

        <footer class="summary-editor__footer">
            <button type="button" class="summary-editor__restore" data-editor-restore data-editor-enhanced hidden>
                <x-nav-icon name="history"/> Restablecer
            </button>
            <a class="button button--secondary" href="{{ route('projects.show', $project) }}" data-editor-cancel>Cancelar</a>
            <button type="submit" class="button button--primary" data-editor-save>Guardar cambios</button>
            <noscript><button type="submit" name="reset" value="1" class="button button--secondary">Restablecer y guardar</button></noscript>
        </footer>
    </form>
</dialog>
