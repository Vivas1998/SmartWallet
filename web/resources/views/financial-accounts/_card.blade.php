<article class="account-management-card {{ $account->archived_at ? 'account-management-card--archived' : '' }}">
    <span class="account-management-card__mark" style="--account-color: {{ $account->color ?? '#147d68' }}" aria-hidden="true">{{ $account->type === \App\Enums\FinancialAccountType::CreditCard ? '▭' : ($account->type === \App\Enums\FinancialAccountType::ExternalInvestment ? '◆' : '◫') }}</span>
    <div class="account-management-card__copy">
        <div class="account-management-card__title"><h3>{{ $account->name }}</h3>@if ($account->archived_at)<span class="badge badge--muted">Archivada</span>@endif</div>
        <p>{{ $account->type->label() }} · inicial a {{ $account->initial_balance_date->format('d/m/Y') }}</p>
    </div>
    <div class="account-management-card__balance"><small>{{ $account->type === \App\Enums\FinancialAccountType::CreditCard ? 'Deuda' : 'Saldo' }}</small><strong class="{{ $account->currentBalanceCents() < 0 ? 'text-danger' : '' }}">{{ $account->formattedCurrentBalance() }}</strong></div>
    @if ($canManage)
        <div class="account-management-card__actions">
            <a class="button button--secondary button--small" href="{{ route('financial-accounts.edit', [$project, $account]) }}">Editar</a>
            @if ($account->archived_at)
                <form action="{{ route('financial-accounts.restore', [$project, $account]) }}" method="post">@csrf<button class="button button--secondary button--small" type="submit">Reactivar</button></form>
            @else
                <form action="{{ route('financial-accounts.archive', [$project, $account]) }}" method="post"
                    data-confirm="¿Archivar «{{ $account->name }}»?"
                    data-confirm-message="La cuenta dejará de estar disponible para nuevos movimientos. Podrás reactivarla con todo su historial."
                    data-confirm-label="Archivar cuenta">
                    @csrf<button class="button button--danger-quiet button--small" type="submit">Archivar</button>
                </form>
            @endif
        </div>
    @endif
</article>
