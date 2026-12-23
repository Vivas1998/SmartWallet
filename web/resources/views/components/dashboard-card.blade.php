@props(['title', 'icon', 'subtitle', 'href', 'link'])

<section class="summary-card">
    <header class="summary-card__header">
        <span class="summary-card__icon"><x-nav-icon :name="$icon"/></span>
        <div>
            <h2 class="summary-card__title">{{ $title }}</h2>
            <p class="summary-card__subtitle">{{ $subtitle }}</p>
        </div>
        <a class="text-link summary-card__link" href="{{ $href }}">{{ $link }} <span aria-hidden="true">→</span></a>
    </header>
    {{ $slot }}
</section>
