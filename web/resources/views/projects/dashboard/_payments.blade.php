<ul class="summary-card__list">
    @foreach ($items as $payment)
        @php($day = $payment['scheduled_on'])
        <li>
            <a class="summary-card__line summary-card__payment"
               href="{{ route('calendar.index', [$project, 'month' => substr($day, 0, 7), 'day' => $day]) }}">
                <time class="summary-card__date" datetime="{{ $day }}">{{ $day === $today->toDateString() ? 'Hoy' : substr($day, 8, 2).'/'.substr($day, 5, 2) }}</time>
                <span class="summary-card__concept">{{ $payment['concept'] }}</span>
                <strong>{{ $formatMoney($payment['amount_cents']) }}</strong>
            </a>
        </li>
    @endforeach
</ul>
