@extends('layouts.app')

@section('title', $project->name)

@section('content')
    @php
        $monthLabel = ucfirst($month->locale('es')->translatedFormat('F Y'));
        $formatMoney = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';
    @endphp
    <header class="project-heading">
        <div class="project-heading__identity">
            <a class="back-link" href="{{ route('dashboard') }}">← Mis proyectos</a>
            <div class="project-heading__title-row">
                <span
                    class="project-heading__icon"
                    style="--project-color: {{ $project->color }}"
                    aria-hidden="true"
                >{{ $project->iconSymbol() }}</span>
                <div>
                    <p class="eyebrow">Proyecto</p>
                    <h1 class="project-heading__title">{{ $project->name }}</h1>
                </div>
            </div>
            @if ($project->description)
                <p class="project-heading__description">{{ $project->description }}</p>
            @endif
        </div>
        <div class="project-heading__meta">
            <span>{{ $project->activeMembers->count() }} {{ $project->activeMembers->count() === 1 ? 'miembro' : 'miembros' }}</span>
            <span>{{ $project->currency }} · {{ $project->timezone }}</span>
            @can('managePersonalPlanning', $project)
                <a class="button button--secondary dashboard-layout__edit" href="{{ route('projects.show', [$project, 'personalizar' => 1]) }}#dashboard-editor"
                   data-dashboard-open aria-haspopup="dialog">
                    <x-nav-icon name="settings"/> Personalizar resumen
                </a>
            @endcan
            @if (! $showMonth)
                @can('recordMovements', $project)
                    <a class="button button--primary" href="{{ route('movements.create', $project) }}">+ Añadir movimiento</a>
                @endcan
            @endif
        </div>
    </header>

    @foreach($loansNeedingAttention as $loan)
        <p class="alert alert--warning" role="status">
            <a class="text-link" href="{{ route('loans.show', [$project, $loan]) }}">{{ $loan->name }}</a>
            · Registro automático pausado. {{ $loan->attention }}
        </p>
    @endforeach

    @foreach($recoveryNotices as $notice)
        @if($notice->isFundNotice())
            @include('budgets.funds._notice')
            @continue
        @endif
        <section class="alert alert--warning recovery-notice" role="status">
            <div><p class="alert__title">SmartWallet recuperó {{ $notice->generated_count }} movimiento(s) vencido(s).</p><ul class="alert__list">@foreach(array_slice($notice->details, 0, 5) as $detail)<li>{{ date('d/m/Y', strtotime($detail['date'])) }} · {{ $detail['concept'] }} · {{ $formatMoney((int) $detail['amount_cents']) }}</li>@endforeach</ul>@if($notice->generated_count > 5)<p>Y {{ $notice->generated_count - 5 }} más.</p>@endif</div>
            @can('recordMovements', $project)<form action="{{ route('recurrence-notices.dismiss', [$project, $notice]) }}" method="post">@csrf<button class="button button--secondary button--small" type="submit">Marcar como revisado</button></form>@endcan
        </section>
    @endforeach

    @if ($project->isArchived())
        <div class="alert alert--warning" role="status">
            Este proyecto está archivado y permanece en modo de solo lectura.
        </div>
    @endif

    @can('managePersonalPlanning', $project)
        @include('projects.dashboard.editor')
    @endcan

    <div class="dashboard-layout" data-dashboard-layout>
        @forelse ($visibleBlocks as $block)
            <div class="dashboard-layout__block dashboard-layout__block--{{ $block['width'] }}" data-dashboard-block="{{ $block['key'] }}">
                @include('projects.dashboard.'.$block['key'])
            </div>
        @empty
            <div class="compact-empty dashboard-layout__empty">
                <p>No tienes bloques visibles en este resumen.</p>
                @can('managePersonalPlanning', $project)
                    <a class="text-link" href="{{ route('projects.show', [$project, 'personalizar' => 1]) }}#dashboard-editor" data-dashboard-open aria-haspopup="dialog">Elegir bloques</a>
                @endcan
            </div>
        @endforelse
    </div>
@endsection
