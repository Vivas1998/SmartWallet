<header class="mobile-bar">
    <button class="sidebar__button" type="button" data-open-navigation aria-controls="navigation-dialog"
            aria-haspopup="dialog" aria-expanded="false" aria-label="Abrir menú"><x-nav-icon name="menu"/></button>
    <a class="brand" href="{{ route('dashboard') }}">
        <img class="brand__mark" src="{{ asset('favicon.svg') }}" width="30" height="30" alt="">
        <span class="brand__name">{{ config('app.name') }}</span>
    </a>
    <button class="sidebar__button" type="button" data-open-navigation="projects" aria-controls="navigation-dialog"
            aria-haspopup="dialog" aria-expanded="false" aria-label="Cambiar de proyecto"><x-nav-icon name="folder"/></button>
</header>
<dialog class="navigation-dialog" id="navigation-dialog" aria-label="Menú de navegación"></dialog>

<aside class="sidebar" aria-label="Navegación principal" data-navigation="{{ auth()->id() }}">
    <div class="sidebar__header">
        <a class="brand" href="{{ route('dashboard') }}" aria-label="{{ config('app.name') }}, mis proyectos">
            <img class="brand__mark" src="{{ asset('favicon.svg') }}" width="34" height="34" alt="">
            <span class="brand__name">{{ config('app.name') }}</span>
        </a>
        <button class="sidebar__button sidebar__close" type="button" data-close-navigation aria-label="Cerrar menú">
            <x-nav-icon name="close"/>
        </button>
    </div>

    <details class="sidebar__picker" data-project-switcher data-popover>
        <summary class="sidebar__selection">
            @if ($activeProject)
                <span class="sidebar__badge" style="--project-color: {{ $activeProject->color }}" aria-hidden="true">{{ $activeProject->iconSymbol() }}</span>
            @else
                <x-nav-icon name="folder"/>
            @endif
            <span class="sidebar__identity">
                <small>{{ $activeProject ? 'Proyecto actual' : 'Proyectos' }}</small>
                <strong>{{ $activeProject?->name ?? 'Elegir proyecto' }}</strong>
                @if ($activeProject?->isArchived())<small>Archivado</small>@endif
            </span>
            <x-nav-icon name="switch"/>
        </summary>
        <div class="sidebar__panel">
            @foreach ($projectSwitcherItems as $item)
                <a class="sidebar__link" href="{{ route('projects.show', $item) }}">
                    <span class="sidebar__badge" style="--project-color: {{ $item->color }}" aria-hidden="true">{{ $item->iconSymbol() }}</span>
                    <span>{{ $item->name }}{{ $item->isArchived() ? ' (archivado)' : '' }}</span>
                    @if ($item->is($activeProject))<x-nav-icon name="check"/><span class="sr-only">Proyecto actual</span>@endif
                </a>
            @endforeach
            <a class="sidebar__link sidebar__all" href="{{ route('dashboard') }}">Ver mis proyectos</a>
        </div>
    </details>

    <nav class="sidebar__nav" aria-label="{{ $activeProject ? 'Secciones del proyecto' : 'Proyectos' }}">
        @if ($activeProject)
            @include('projects._navigation-sections')
        @else
            <a class="sidebar__link" href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                <x-nav-icon name="folder"/> Mis proyectos
            </a>
            <a class="sidebar__link" href="{{ route('projects.create') }}" @if(request()->routeIs('projects.create')) aria-current="page" @endif>
                <x-nav-icon name="plus"/> Crear proyecto
            </a>
        @endif
    </nav>

    <div class="sidebar__footer">
        <a class="sidebar__profile" href="{{ route('profile.show') }}" @if(request()->routeIs('profile.*')) aria-current="page" @endif>
            <span class="sidebar__avatar" aria-hidden="true">{{ auth()->user()->initials() }}</span>
            <span class="sidebar__identity"><strong>{{ auth()->user()->name }}</strong><small>Mi perfil</small></span>
        </a>
        <details class="sidebar__account" data-popover>
            <summary class="sidebar__button" aria-label="Apariencia y sesión" title="Apariencia y sesión"><x-nav-icon name="down"/></summary>
            <div class="sidebar__panel">
                <form class="theme-switcher" action="{{ route('profile.theme.update') }}" method="post" data-theme-form>
                    @csrf
                    @method('patch')
                    <label for="header-theme-preference">Apariencia</label>
                    <select class="theme-switcher__select" id="header-theme-preference" name="theme_preference" data-theme-select>
                        @foreach (\App\Enums\ThemePreference::cases() as $theme)
                            <option value="{{ $theme->value }}" @selected(auth()->user()->theme_preference === $theme)>{{ $theme->label() }}</option>
                        @endforeach
                    </select>
                    <button class="button button--secondary button--small theme-switcher__submit" type="submit">Aplicar</button>
                </form>
                <form action="{{ route('logout') }}" method="post">
                    @csrf
                    <button class="button button--quiet" type="submit">Cerrar sesión</button>
                </form>
            </div>
        </details>
    </div>
</aside>
