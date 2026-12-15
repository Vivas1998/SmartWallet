@php($editing = isset($party))
<form id="advance-editor" class="advance-editor" method="post"
      action="{{ $editing ? route('advances.update', [$project, $party]) : route('advances.store', $project) }}"
      data-advance-editor @if ($errors->has('name') || (! $editing && $active->isEmpty())) data-expanded @endif>
    @csrf
    @if ($editing)
        @method('PATCH')
    @endif
    <div class="field advance-editor__field">
        <label class="field__label" for="party-name">{{ $editing ? 'Nuevo nombre' : 'Nombre de la persona o entidad' }}</label>
        <input id="party-name" class="field__control" type="text" name="name" required maxlength="120" autocomplete="off"
               aria-describedby="party-hint" value="{{ is_string(old('name')) ? old('name') : ($party->name ?? '') }}" placeholder="Ej. Juan o Cuenta común"
               @error('name') aria-invalid="true" @enderror>
        <small id="party-hint" class="field__hint">{{ $editing
            ? 'El cambio se aplicará a todos sus adelantos, también a los anteriores.'
            : 'Solo se guarda el nombre en este proyecto. No se crea una cuenta ni se concede acceso.' }}</small>
    </div>
    <div class="advance-editor__actions">
        <button type="submit" class="button button--primary">{{ $editing ? 'Guardar nombre' : 'Guardar' }}</button>
        <button type="button" class="button button--quiet" data-advance-cancel hidden>Cancelar</button>
    </div>
</form>
