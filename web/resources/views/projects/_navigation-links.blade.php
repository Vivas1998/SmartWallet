@foreach ($links as [$label, $icon, $destination])
    <a class="sidebar__link" href="{{ route($destination, $activeProject) }}"
       @if ($currentSection === $destination) aria-current="page" @endif>
        <x-nav-icon :name="$icon"/> {{ $label }}
    </a>
@endforeach
