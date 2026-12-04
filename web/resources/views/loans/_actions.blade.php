@if($loan->remaining_cents)
    @can('manageLoans', $project)
        <a class="button button--secondary" href="{{ route('loans.payment', [$project,$loan,'kind'=>'extra']) }}">Amortizar</a>
    @endcan
    @can('recordMovements', $project)
        <a class="button button--primary" href="{{ route('loans.payment', [$project,$loan]) }}">Registrar cuota</a>
    @endcan
@endif
