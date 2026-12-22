@php
    $categoryMoney = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';
    $ranked = $report['categories']->sortByDesc(fn ($item) => abs($item['expense_cents']))->values();
    $topCategories = $ranked->take(5);
    $remaining = $ranked->skip(5);
    foreach ([true, false] as $positive) {
        $rest = $remaining->filter(fn ($row) => ($row['expense_cents'] > 0) === $positive)->sum('expense_cents');
        if ($rest !== 0) {
            $topCategories->push(['name' => $positive ? 'Otros gastos' : 'Otras devoluciones', 'expense_cents' => $rest]);
        }
    }
    $categoryScale = new \App\Support\ReportScale($topCategories->pluck('expense_cents'));
@endphp
<section class="content-section" aria-labelledby="category-report-title">
    <div class="section-heading"><div><p class="eyebrow">Destino del dinero</p><h2 class="section-heading__title" id="category-report-title">Gasto por categoría</h2></div></div>
    @if($report['categories']->isEmpty())
        <div class="compact-empty"><p>No hay gastos ni devoluciones con estos filtros.</p></div>
    @else
        <div class="category-chart" role="group" aria-label="Cinco categorías de mayor importe neto y resto">
            @foreach($topCategories as $item)
                @php($net = $item['expense_cents'])
                <div class="category-chart__row">
                    @if(isset($item['category_id']))
                        <a class="category-chart__label text-link" href="{{ route('movements.index', ['project' => $project, ...$detailBase, 'category' => $item['category_id']]) }}">
                            <span class="category-chart__dot" style="background-color: {{ $item['color'] }}" aria-hidden="true"></span>{{ $item['name'] }}
                        </a>
                    @else
                        <span class="category-chart__label">{{ $item['name'] }}</span>
                    @endif
                    @include('reports._bar', ['scale' => $categoryScale, 'tone' => $net < 0 ? 'income' : 'expense', 'value' => $net])
                    <strong>{{ $categoryMoney($net) }}</strong>
                </div>
            @endforeach
        </div>
        <div class="movement-table-wrap report-table-wrap" tabindex="0" role="region" aria-label="Tabla de gastos y devoluciones por categoría">
            <table class="movement-table report-table">
                <thead>
                    <tr>
                        <th scope="col">Categoría</th>
                        <th scope="col" class="movement-table__amount">Gasto bruto</th>
                        <th scope="col" class="movement-table__amount">Devoluciones</th>
                        <th scope="col" class="movement-table__amount">Gasto neto</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($report['categories'] as $item)
                        @php($detailQuery = array_filter([...$detailBase, 'category' => $item['category_id']], fn ($value) => $value !== null))
                        <tr>
                            <td data-label="Categoría"><a class="text-link" href="{{ route('movements.index', ['project' => $project, ...$detailQuery]) }}">{{ $item['name'] }}</a></td>
                            <td class="movement-table__amount" data-label="Gasto bruto">{{ $categoryMoney($item['gross_cents']) }}</td>
                            <td class="movement-table__amount" data-label="Devoluciones">{{ $categoryMoney($item['refund_cents']) }}</td>
                            <td class="movement-table__amount" data-label="Gasto neto"><strong>{{ $categoryMoney($item['expense_cents']) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
