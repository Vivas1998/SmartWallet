@extends('layouts.app')

@section('title', 'Análisis del gasto de '.$project->name)

@section('content')
    @inject('explainer', 'App\Actions\Reports\Statistics\ExplainSpending')
    @php
        $sharedFilters = array_filter($filters, fn ($value) => $value !== null);
        $money = fn (?int $cents) => $cents === null ? '—' : number_format($cents / 100, 2, ',', '.').' €';
        $signed = fn (int $cents) => ($cents > 0 ? '+' : '').$money($cents);
        $number = fn (?int $value) => $value === null ? '—' : number_format($value / 100, $value % 100 ? 2 : 0, ',', '.');
        $dates = fn ($item) => $item['start']->format('d/m/Y').' – '.$item['end']->format('d/m/Y');
        $summary = $analysis['summary'];
        $rows = $analysis['categories'];
        $a = $summary['current'];
        $b = $summary['baseline'];
        $detail = fn ($key, $side = 'current', $scope = []) => route('reports.detail', [
            'project' => $project, ...$detailQuery, 'source' => 'spending', 'focus' => $selectedIndex,
            'metric' => match ($key) {
                'count_hundredths', 'weekly_hundredths', 'ticket_cents' => $key,
                'ticket' => 'ticket_cents',
                'frequency' => 'count_hundredths',
                'purchase_cents', 'unpaired' => 'purchase_cents',
                'refunds', 'refund_cents' => 'refund_cents',
                'other', 'other_cents' => 'other_cents',
                default => 'expense_cents',
            },
            'item' => $side === 'current' ? $selectedIndex : $referenceIndex, ...$scope,
        ]);
        $drivers = $rows->filter(fn ($row) => $row['change']['difference_cents'] != 0)->take(3);
        $effects = [
            'frequency' => 'Número de compras',
            'ticket' => 'Importe medio',
            'unpaired' => 'Compras en un solo periodo',
            'refunds' => 'Devoluciones',
            'other' => 'Otros cargos',
            'rounding' => 'Redondeo de la media',
        ];
    @endphp
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Análisis financiero</p>
            <h1 class="page-heading__title">Informes</h1>
            <p class="page-heading__intro">Compara cuánto gastas, cuántas veces compras y cuánto pagas de media.</p>
        </div>
    </header>
    @include('reports._tabs')
    @include('reports._comparison-form')

    @if($choices->count() > 1)
        <nav class="spending__choices" aria-label="Periodo que se compara con {{ $reference['label'] }}">
            @foreach($choices as $index => $choice)
                <a class="button button--small {{ $choice['key'] === $selected['key'] ? 'button--primary' : 'button--secondary' }}"
                    @if($choice['key'] === $selected['key']) aria-current="true" @endif
                    href="{{ route('reports.spending', ['project' => $project, ...$periodQuery, 'focus' => $index]) }}">{{ $choice['label'] }}</a>
            @endforeach
        </nav>
    @endif
    <section class="spending" aria-label="Análisis del gasto">
        <div class="spending__periods">
            <div><small>Periodo elegido</small><strong>{{ $dates($selected) }}</strong></div>
            <div>
                <small>Referencia</small>
                @if($averageCount)
                    <details>
                        <summary class="text-link">{{ $reference['label'] }} · días 1 a {{ $selected['end']->day }}</summary>
                        @foreach($samples as $position => $sample)
                            <span>{{ $dates($sample) }} · @if($sample['known'])<a class="report-figure" href="{{ $detail('net_cents', 'baseline', ['sample' => $position]) }}">{{ $money($sample['expense_cents']) }}</a>@else Sin histórico @endif</span>
                        @endforeach
                    </details>
                @else
                    <strong>{{ $dates($reference) }}</strong>
                @endif
            </div>
        </div>
        @if($selected['planned'] || $reference['planned'])
            <p class="comparison-note comparison-note--warning">El periodo elegido o su referencia todavía no ha empezado. Elige periodos con movimientos reales.</p>
        @else
            @if(! $selected['known'] || ! $reference['known'] || $selected['incomplete'] || $reference['incomplete'])
                <p class="comparison-note comparison-note--warning">
                    @if($historyStart) Hay histórico desde el {{ $historyStart->format('d/m/Y') }}. @endif
                    @if($averageCount) Se incluyen {{ $analysis['periods'] }} de {{ $averageCount }} meses. @endif
                    Los periodos sin histórico se muestran con una raya y se excluyen de la comparación.
                </p>
            @endif
            @if(! $averageCount && $selected['start']->diffInDays($selected['end']->startOfDay()) !== $reference['start']->diffInDays($reference['end']->startOfDay()))
                <p class="comparison-note">Los intervalos tienen distinta duración. Consulta las compras por semana para comparar la frecuencia.</p>
            @endif

            <div class="spending__metrics">
                <article class="report-metric report-metric--expense">
                    <small>Gasto neto</small><strong>@include('reports._figure', ['key' => 'net_cents', 'side' => 'current', 'part' => $a])</strong>
                    <span>Referencia · @include('reports._figure', ['key' => 'net_cents', 'side' => 'baseline', 'part' => $b])</span>
                    <span>@include('reports._variation', ['change' => $summary['change'], 'detailUrl' => $detail('net_cents')])</span>
                </article>
                <article class="report-metric report-metric--budget">
                    <small>Compras</small><strong>@include('reports._figure', ['key' => 'count_hundredths', 'side' => 'current', 'part' => $a])</strong>
                    <span>Referencia · @include('reports._figure', ['key' => 'count_hundredths', 'side' => 'baseline', 'part' => $b])</span>
                    <span>Por semana · @include('reports._figure', ['key' => 'weekly_hundredths', 'side' => 'current', 'part' => $a]) frente a @include('reports._figure', ['key' => 'weekly_hundredths', 'side' => 'baseline', 'part' => $b])</span>
                </article>
                <article class="report-metric report-metric--remaining">
                    <small>Importe medio por compra</small><strong>@include('reports._figure', ['key' => 'ticket_cents', 'side' => 'current', 'part' => $a])</strong>
                    <span>Referencia · @include('reports._figure', ['key' => 'ticket_cents', 'side' => 'baseline', 'part' => $b])</span>
                    <span>Total en compras · @include('reports._figure', ['key' => 'purchase_cents', 'side' => 'current', 'part' => $a])</span>
                </article>
            </div>
            @if($rows->isNotEmpty() && $summary['change']['difference_cents'] !== null)
                <section class="spending-insight" aria-labelledby="insight-title">
                    <p class="eyebrow">Qué ha cambiado</p>
                    <h2 class="section-heading__title" id="insight-title">{{ $explainer->headline($summary) }}</h2>
                    @if($lead = $drivers->first())
                        <p>La mayor variación se produjo en <strong>{{ $lead['name'] }}</strong> ({{ $signed($lead['change']['difference_cents']) }}).
                            {{ $explainer->describe($lead) }}</p>
                    @elseif($rows->count() === 1 && ($explanation = $explainer->describe($summary)))
                        <p>{{ $explanation }}</p>
                    @else
                        <p>Las categorías mantienen el mismo gasto neto que en la referencia.</p>
                    @endif
                    @if($drivers->isNotEmpty())
                        @php($driverScale = new \App\Support\ReportScale($drivers->pluck('change.difference_cents')))
                        <table class="spending-deltas" aria-label="Mayores variaciones por categoría">
                            <thead><tr><th scope="col">Categoría</th><th scope="col">Cambio</th><th scope="col">Variación</th></tr></thead>
                            <tbody>
                                @foreach($drivers as $driver)
                                    @php($delta = $driver['change']['difference_cents'])
                                    <tr>
                                        <th scope="row">
                                            <a class="text-link" href="{{ $detail('net_cents', $driver['current']['net_cents'] == 0 ? 'baseline' : 'current', ['group' => (int) $driver['category_id']]) }}">{{ $driver['name'] }}</a>
                                        </th>
                                        <td>@include('reports._bar', ['scale' => $driverScale, 'value' => $delta, 'tone' => $delta > 0 ? 'expense' : 'income'])</td>
                                        <td>{{ $signed($delta) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            @endif
            <div class="section-heading">
                <div>
                    <p class="eyebrow">Por magnitud del cambio</p>
                    <h2 class="section-heading__title">Gasto por categoría</h2>
                </div>
            </div>
            @if($rows->isEmpty())
                <div class="compact-empty"><p>No hay gastos ni devoluciones en los periodos y filtros elegidos.</p></div>
            @else
                <p class="spending__hint">La segunda cifra es la referencia. Despliega una categoría y pulsa una cifra subrayada para ver las operaciones.</p>
                <div class="spending__rows">
                    @foreach($rows as $row)
                        @include('reports._spending-category')
                    @endforeach
                </div>
            @endif
            <details class="spending__guide">
                <summary class="text-link">Cómo se calculan estas cifras</summary>
                <p>Cada pago con una parte propia positiva cuenta una vez, incluidos los recurrentes. Solo cuenta la parte propia de un adelanto parcial. Las devoluciones reducen el gasto neto sin cambiar el número de compras ni su importe medio.</p>
                <p>Los cargos de adelantos y el importe imputable de los créditos aparecen en otros cargos. Las reservas de fondos, las inversiones y las transferencias ordinarias quedan fuera del gasto.</p>
                <p>Para separar los dos efectos se calcula cuánto habrían costado las compras del periodo elegido al importe medio de referencia. El resto de la diferencia en compras corresponde al cambio del importe medio. Si solo hubo compras en un periodo, se indica el cambio conjunto.</p>
                <p>Las compras por semana se calculan sobre los días naturales de cada periodo. En las medias de varios meses, el importe medio por compra se calcula con todas las compras de los meses disponibles. El número de compras se expresa como media mensual.</p>
            </details>
        @endif
    </section>
@endsection
