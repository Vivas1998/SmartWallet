<x-dashboard-card title="Indicadores" icon="reports" :subtitle="$monthLabel" :href="route('reports.indicators', $project)" link="Ver indicadores">
    <dl class="summary-card__metrics">
        @foreach ($cards['indicators'] as $item)
            <div class="summary-card__metric">
                <dt>{{ $item['indicator']->label() }}</dt>
                <dd>
                    <strong>{{ $item['value'] === null ? 'Sin datos' : $item['indicator']->format($item['value']) }}</strong>
                    @if ($item['meets'] !== null)
                        <span class="summary-card__target">{{ $item['meets'] ? 'Objetivo cumplido' : 'Fuera del objetivo' }}</span>
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
</x-dashboard-card>
