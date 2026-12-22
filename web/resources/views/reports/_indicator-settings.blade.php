@php
    $retry = session()->hasOldInput('liquidity');
    $automatic = $retry ? old('liquidity') === 'automatic' : $settings['automatic_liquidity'];
    $chosen = fn ($key, $id) => in_array($id, $retry ? (array) old($key, []) : $settings[$key]);
@endphp
<details class="indicator-settings" id="preferencias" @if($retry) open @endif>
    <summary>Mis objetivos y preferencias</summary>
    <p class="indicators__muted">Solo tú ves estas preferencias en este proyecto. Los cambios recalculan también tu histórico.</p>
    @if($project->isArchived())
        <p class="comparison-note">Proyecto archivado. Tus preferencias están disponibles en modo de lectura.</p>
    @endif
    <form method="post" action="{{ route('reports.indicators.update', ['project' => $project, ...$query]) }}">
        @csrf
        @method('PUT')
        <fieldset class="indicator-settings__group" @disabled($project->isArchived())>
            <legend>Objetivos mensuales</legend>
            <p class="indicators__muted">Deja el valor vacío para quitar el objetivo. Puedes usar coma decimal y fijar valores negativos en el ahorro.</p>
            <div class="indicator-settings__goals">
                @foreach($indicators as $metric)
                    @php($name = $metric->value)
                    @php($target = $settings['targets'][$name] ?? null)
                    @php($raw = old("targets.$name.value", $target ? $metric->targetInput($target['value']) : ''))
                    <div class="indicator-settings__goal">
                        <label class="field__label" for="goal-{{ $name }}">{{ $metric->label() }} ({{ $metric->symbol() }})</label>
                        <select class="field__control" aria-label="Tipo de objetivo de {{ $metric->label() }}" name="targets[{{ $name }}][direction]">
                            <option value="min">Mínimo</option>
                            <option value="max" @selected(old("targets.$name.direction", $target['direction'] ?? 'min') === 'max')>Máximo</option>
                        </select>
                        <input class="field__control" id="goal-{{ $name }}" type="text" inputmode="{{ $name === 'days_without_spending' ? 'numeric' : 'decimal' }}"
                               name="targets[{{ $name }}][value]" maxlength="22" value="{{ is_scalar($raw) ? $raw : '' }}"
                               placeholder="Sin objetivo" @if($errors->has("targets.$name.value")) aria-invalid="true" @endif>
                    </div>
                @endforeach
            </div>
        </fieldset>
        <fieldset class="indicator-settings__group" @disabled($project->isArchived())>
            <legend>Gastos fijos</legend>
            <p class="indicators__muted">Una categoría incluye todas sus subcategorías. También puedes marcar subcategorías o series de gasto por separado.</p>
            <div class="indicator-settings__grid">
                @foreach($fixedCategories as $category)
                    <div class="indicator-settings__category">
                        <label class="indicator-settings__option">
                            <input type="checkbox" name="fixed_category_ids[]" value="{{ $category->id }}" @checked($chosen('fixed_category_ids', $category->id))>
                            <strong>{{ $category->name }}{{ $category->archived_at ? ' · Archivada' : '' }}</strong>
                        </label>
                        @if($category->children->isNotEmpty())
                            <details>
                                <summary>Subcategorías de {{ $category->name }} ({{ $category->children->filter(fn ($child) => $chosen('fixed_category_ids', $child->id))->count() }})</summary>
                                @foreach($category->children as $child)
                                    <label class="indicator-settings__option">
                                        <input type="checkbox" name="fixed_category_ids[]" value="{{ $child->id }}" @checked($chosen('fixed_category_ids', $child->id))>
                                        {{ $child->name }}{{ $child->archived_at ? ' · Archivada' : '' }}
                                    </label>
                                @endforeach
                            </details>
                        @endif
                    </div>
                @endforeach
            </div>
        </fieldset>
        <fieldset class="indicator-settings__group" @disabled($project->isArchived())>
            <legend>Series recurrentes de gasto</legend>
            <div class="indicator-settings__grid">
                @forelse($series as $template)
                    <label class="indicator-settings__option">
                        <input type="checkbox" name="fixed_recurrence_ids[]" value="{{ $template->id }}" @checked($chosen('fixed_recurrence_ids', $template->id))>
                        {{ $template->concept }} · {{ $template->frequency->label() }} · {{ $money($template->amount_cents) }}{{ $template->paused_at ? ' · Pausada' : '' }}
                    </label>
                @empty
                    <span class="indicators__muted">Aún no hay series de gasto.</span>
                @endforelse
            </div>
        </fieldset>
        <fieldset class="indicator-settings__group" @disabled($project->isArchived())>
            <legend>Cuentas para calcular la liquidez</legend>
            <label class="indicator-settings__option"><input type="radio" name="liquidity" value="automatic" @checked($automatic)>Automática · cuentas corrientes, ahorro y efectivo activos, incluidas las altas futuras</label>
            <label class="indicator-settings__option"><input type="radio" name="liquidity" value="manual" @checked(! $automatic)>Elegir las cuentas manualmente</label>
            <div class="indicator-settings__grid" data-liquid-options>
                @forelse($accounts as $account)
                    <label class="indicator-settings__option">
                        <input type="checkbox" name="liquid_account_ids[]" value="{{ $account->id }}" @checked($chosen('liquid_account_ids', $account->id))>
                        {{ $account->name }} · {{ $account->type->label() }}
                    </label>
                @empty
                    <span class="indicators__muted">No hay cuentas líquidas activas.</span>
                @endforelse
            </div>
            <p class="indicators__muted">En modo manual, si no marcas ninguna cuenta, los meses cubiertos quedarán sin evaluar.</p>
        </fieldset>
        @unless($project->isArchived())
            <button type="submit" class="button button--primary">Guardar mis preferencias</button>
        @endunless
    </form>
</details>
