@extends('layouts.app')

@section('title', 'Miembros de '.$project->name)

@section('content')
    <header class="page-heading page-heading--compact">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Personas con acceso</p>
            <h1 class="page-heading__title">Miembros</h1>
            <p class="page-heading__intro">
                El rol de cada persona determina qué puede consultar y modificar en este proyecto.
            </p>
        </div>
    </header>

    @if ($project->isArchived())
        <div class="alert alert--warning" role="status">
            El proyecto está archivado. Los miembros se conservan, pero no pueden modificarse.
        </div>
    @endif

    @if ($canManage)
        <section class="management-panel" aria-labelledby="add-member-title">
            <div class="management-panel__heading">
                <div>
                    <p class="eyebrow">Cuenta existente</p>
                    <h2 class="management-panel__title" id="add-member-title">Añadir miembro</h2>
                </div>
                <p class="management-panel__intro">
                    Introduce el correo de una persona que ya tenga cuenta en SmartWallet.
                </p>
            </div>

            <form class="inline-form" action="{{ route('project-members.store', $project) }}" method="post">
                @csrf
                <div class="field inline-form__field">
                    <label class="field__label" for="member-email">Correo electrónico</label>
                    <input
                        class="field__control {{ $errors->has('email') ? 'field__control--invalid' : '' }}"
                        id="member-email"
                        name="email"
                        type="email"
                        value="{{ old('email') }}"
                        autocomplete="off"
                        required
                    >
                </div>
                <div class="field inline-form__field">
                    <label class="field__label" for="new-role">Rol inicial</label>
                    <select class="field__control" id="new-role" name="role" required>
                        @foreach ($roles as $role)
                            <option value="{{ $role->value }}" @selected(old('role', 'member') === $role->value)>{{ $role->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="button button--primary inline-form__button" type="submit">Añadir al proyecto</button>
            </form>
        </section>
    @endif

    <details class="member-roles">
        <summary>¿Qué puede hacer cada rol?</summary>
        <dl>
            <dt>Propietario</dt><dd>Es quien creó el proyecto. Conserva el acceso y es la única persona que puede degradar o retirar a un administrador.</dd>
            <dt>Administrador</dt><dd>Gestiona las finanzas, la configuración y los participantes. Puede nombrar administradores.</dd>
            <dt>Miembro</dt><dd>Registra y corrige movimientos de todos, consulta el historial y puede exportar movimientos.</dd>
            <dt>Lector</dt><dd>Consulta las finanzas y los informes. Los correos, las exportaciones, el historial y la papelera quedan restringidos.</dd>
        </dl>
    </details>

    <section class="content-section" aria-labelledby="member-list-title">
        <div class="section-heading">
            <div>
                <p class="eyebrow">Acceso actual</p>
                <h2 class="section-heading__title" id="member-list-title">
                    {{ $memberships->count() }} {{ $memberships->count() === 1 ? 'persona' : 'personas' }}
                </h2>
            </div>
        </div>

        <div class="member-list">
            @foreach ($memberships as $membership)
                @php($isCreator = $membership->user_id === $project->creator_user_id)
                <article class="member-card {{ $isCreator ? 'member-card--creator' : '' }}">
                    <div class="member-card__identity">
                        <span class="avatar" aria-hidden="true">{{ $membership->user->initials() }}</span>
                        <div class="member-card__copy">
                            <div class="member-card__name-row">
                                <h3 class="member-card__name">{{ $membership->user->name }}</h3>
                                @if ($membership->user_id === auth()->id())
                                    <span class="badge badge--muted">Tú</span>
                                @endif
                                @if ($isCreator)
                                    <span class="badge badge--protected">Creador protegido</span>
                                @endif
                            </div>
                            @if ($showEmails)<p class="member-card__email">{{ $membership->user->email }}</p>@endif
                            <p class="member-card__joined">
                                Se incorporó el {{ $membership->joined_at->format('d/m/Y') }}
                            </p>
                        </div>
                    </div>

                    <div class="member-card__access">
                        <span class="badge {{ $membership->role->canAdminister() ? 'badge--owner' : 'badge--member' }}">
                            {{ $membership->role->label() }}
                        </span>

                        @php($canChange = auth()->user()->can('manageParticipant', [$project, $membership]))
                        @php($canLeave = $membership->user_id === auth()->id() && auth()->user()->can('leave', $project))
                        @if ($canChange || $canLeave)
                            <div class="member-card__actions">
                                @if ($canChange)
                                    <form class="member-card__role-form" action="{{ route('project-members.update', [$project, $membership]) }}" method="post"
                                        data-confirm="¿Cambiar el rol de «{{ $membership->user->name }}»?"
                                        data-confirm-message="El rol «:selection» se aplicará de inmediato en este proyecto."
                                        data-confirm-label="Cambiar rol"
                                        data-confirm-choice="role">
                                        @csrf
                                        @method('patch')
                                        <label class="sr-only" for="role-{{ $membership->id }}">Rol de {{ $membership->user->name }}</label>
                                        <select class="field__control" name="role" id="role-{{ $membership->id }}">
                                            @foreach ($roles as $role)
                                                <option value="{{ $role->value }}" @selected($membership->role === $role)>{{ $role->label() }}</option>
                                            @endforeach
                                        </select>
                                        <button class="button button--secondary button--small" type="submit">Guardar rol</button>
                                    </form>
                                @endif
                                <form action="{{ route('project-members.destroy', [$project, $membership]) }}" method="post"
                                      data-confirm="{{ $canLeave ? '¿Salir de «'.$project->name.'»?' : '¿Retirar el acceso de «'.$membership->user->name.'»?' }}"
                                      data-confirm-message="{{ $canLeave ? 'Perderás el acceso hasta que vuelvan a añadirte.' : 'Esta persona perderá el acceso al proyecto de inmediato.' }} Se conservará el historial."
                                      data-confirm-label="{{ $canLeave ? 'Salir del proyecto' : 'Retirar acceso' }}"
                                      data-confirm-tone="danger">
                                    @csrf
                                    @method('delete')
                                    <button class="button button--danger button--small" type="submit">
                                        {{ $canLeave ? 'Salir del proyecto' : 'Retirar acceso' }}
                                    </button>
                                </form>
                            </div>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@endsection
