<nav class="report-tabs worth-tabs" data-report-tabs aria-label="Vistas de patrimonio">
    @foreach(['net-worth.show' => 'Situación actual', 'net-worth.history' => 'Evolución'] as $route => $label)
        <a @class(['report-tabs__link', 'report-tabs__link--active' => request()->routeIs($route)])
            href="{{ route($route, $includeArchived ? [$project, 'archived' => 1] : [$project]) }}"
            @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
