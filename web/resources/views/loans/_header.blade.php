@php
    if (request()->routeIs('loans.index')) {
        $backUrl = route('projects.show', $project);
        $backLabel = $project->name;
    } elseif ($loan->exists && !request()->routeIs('loans.show')) {
        $backUrl = route('loans.show', [$project, $loan]);
        $backLabel = $loan->name;
    } else {
        $backUrl = route('loans.index', $project);
        $backLabel = 'Créditos';
    }
@endphp
<header class="page-heading">
    <div class="page-heading__copy">
        <a class="back-link" href="{{ $backUrl }}">← {{ $backLabel }}</a>
        <p class="eyebrow">{{ $project->name }} · Financiación</p>
        <h1 class="page-heading__title">{{ $pageTitle }}</h1>
    </div>
    @if(request()->routeIs('loans.index'))
        @can('manageLoans', $project)
            <a class="button button--primary" href="{{ route('loans.create', $project) }}">+ Nuevo crédito</a>
        @endcan
    @endif
</header>
@include('projects._navigation', ['project' => $project])
