@if ($canCancel)
    <a class="advance-history__review" href="{{ route('advances.review', [$project, $operation]) }}">
        {{ $operation->kind === \App\Enums\AdvanceOperationKind::LinkedIncome ? 'Desvincular ingreso' : 'Anular operación' }}
        <span class="sr-only"> · {{ $operation->concept }}</span>
    </a>
@endif
