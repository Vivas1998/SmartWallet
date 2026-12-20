@if ($canCancel && $operation->kind->isTransfer())
    <a class="advance-history__review" href="{{ route('project-transfers.index', [$project, 'from' => $operation->occurred_on->toDateString(), 'to' => $operation->occurred_on->toDateString()]) }}#transfer-{{ $operation->movement_id }}">Ver transferencia</a>
@elseif ($canCancel)
    <a class="advance-history__review" href="{{ route('advances.review', [$project, $operation]) }}">
        {{ $operation->kind === \App\Enums\AdvanceOperationKind::LinkedIncome ? 'Desvincular ingreso' : 'Anular operación' }}
        <span class="sr-only"> · {{ $operation->concept }}</span>
    </a>
@endif
