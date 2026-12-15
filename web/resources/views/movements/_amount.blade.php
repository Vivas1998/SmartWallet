@php
    $prefix = match (true) {
        $movement->transfer_pair !== null => $movement->transfer_side === 'sent' ? '−' : '+',
        $movement->type === \App\Enums\MovementType::Expense => '−',
        $movement->type === \App\Enums\MovementType::Income, $movement->type === \App\Enums\MovementType::Refund => '+',
        default => '',
    };
@endphp
<span class="movement-table__values">
    {{ $prefix }}{{ $movement->formattedAmount() }}
    @foreach ([$movement->account, $movement->destinationAccount] as $account)
        @continue(! $account || ! isset($balances[$account->id]))
        @php
            $balance = $balances[$account->id];
            $isCard = $account->type === \App\Enums\FinancialAccountType::CreditCard;
            $label = match (true) {
                $isCard => $balance < 0 ? 'A favor' : 'Deuda',
                $movement->destinationAccount !== null => $loop->first ? 'Origen' : 'Destino',
                default => 'Saldo',
            };
        @endphp
        <small class="movement-table__balance">{{ $label }} <span>{{ $formatMoney($isCard ? abs($balance) : $balance) }}</span><span class="sr-only"> en {{ $account->name }} después del movimiento</span></small>
    @endforeach
</span>
