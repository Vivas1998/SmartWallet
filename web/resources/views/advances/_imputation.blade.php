<span class="settlement__imputation">
    Presupuesto de {{ $operation->budget_month->format('m/Y') }} · {{ $operation->category?->name }}{{ $operation->subcategory ? ' / '.$operation->subcategory->name : '' }} · {{ $money($operation->amount_cents) }}
</span>
