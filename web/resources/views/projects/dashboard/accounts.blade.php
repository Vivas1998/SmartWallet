<section class="section-heading">
    <div>
        <p class="eyebrow">Punto de partida</p>
        <h2 class="section-heading__title">Cuentas</h2>
    </div>
    <a class="text-link" href="{{ route('financial-accounts.index', $project) }}">Ver cuentas</a>
</section>

<div class="account-grid">
    @forelse ($worth['activeAccounts'] as $account)
        <article class="account-card">
            <div class="account-card__heading">
                <span class="account-card__icon" aria-hidden="true">◫</span>
                <div>
                    <h3 class="account-card__name">{{ $account->name }}</h3>
                    <p class="account-card__type">{{ $account->type->label() }}</p>
                </div>
            </div>
            <p class="account-card__balance">{{ $account->formattedCurrentBalance() }}</p>
            <p class="account-card__date">
                {{ $account->initial_balance_date->toDateString() > $worth['today']->toDateString() ? 'Fuera del patrimonio hasta el' : 'Saldo actual · inicial a' }}
                {{ $account->initial_balance_date->format('d/m/Y') }}
            </p>
        </article>
    @empty
        <p>No hay cuentas activas en este proyecto.</p>
    @endforelse
</div>
