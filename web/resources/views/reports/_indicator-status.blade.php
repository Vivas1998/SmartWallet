<span @class(['indicator-status', 'indicator-status--met' => $met === true, 'indicator-status--missed' => $met === false])>
    {{ $met === null ? 'Sin evaluar' : ($met ? 'Objetivo alcanzado' : 'Fuera del objetivo') }}
</span>
