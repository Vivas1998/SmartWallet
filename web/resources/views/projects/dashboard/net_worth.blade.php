<a class="net-worth-link" href="{{ route('net-worth.show', $project) }}">
    <span>Patrimonio financiero neto
        @if ($worth['pending_cents'])
            <small>{{ $worth['includeAdvances'] ? 'Incluye' : 'Excluye' }} {{ $formatMoney($worth['pending_cents']) }} por recuperar</small>
        @endif
        @if($worth['archivedCount'])<small>Sin las cuentas archivadas con saldo</small>@endif
    </span>
    <strong @class(['text-danger' => $worth['net_cents'] < 0])>{{ $formatMoney($worth['net_cents']) }}</strong>
    <span class="text-link">Ver desglose →</span>
</a>
