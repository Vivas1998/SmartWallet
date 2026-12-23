@props(['name'])
@php
    $path = match ($name) {
        'menu' => 'M3 6h18M3 12h18M3 18h18',
        'car' => 'M4 10l2-6h12l2 6M3 10h18v8H3ZM5 18v2m14-2v2M6 14h2m8 0h2',
        'home' => 'M2 11 12 3l10 8M5 9v12h5v-7h4v7h5V9',
        'gift' => 'M3 8h18v4H3zM5 12v9h14v-9M12 8v13M12 8C8 8 5 7 5 4.8a2 2 0 0 1 4-1Q11 5 12 8Zm0 0c4 0 7-1 7-3.2a2 2 0 0 0-4-1Q13 5 12 8Z',
        'travel' => 'M3 11l8-3V4a1.5 1.5 0 0 1 3 0v4l7 3v3l-7-2v5l2 2v2l-4-1-4 1v-2l3-2v-5l-8 2Z',
        'shield' => 'M12 2 4 5v6q0 7 8 11 8-4 8-11V5Zm-4 9 3 3 5-5',
        'close' => 'm6 6 12 12M18 6 6 18',
        'folder' => 'M2 6q0-2 2-2h5l3 3h8q2 0 2 2v9q0 2-2 2H4q-2 0-2-2Z',
        'down' => 'm6 9 6 6 6-6',
        'switch' => 'm8 9 4-4 4 4m-8 6 4 4 4-4',
        'check' => 'm4 12 5 5L20 6',
        'plus' => 'M12 4v16M4 12h16',
        'calculator' => 'M5 2h14v20H5zM8 6h8v3H8zm0 7h.1m3.9 0h.1m3.9 0h.1M8 17h.1m3.9 0h.1m3.9 0h.1',
        'summary' => 'M3 3h7v10H3zM14 3h7v6h-7zM3 17h7v4H3zM14 13h7v8h-7z',
        'movements' => 'M3 7h18l-4-4M21 17H3l4 4',
        'calendar' => 'M5 5h14q2 0 2 2v12q0 2-2 2H5q-2 0-2-2V7q0-2 2-2ZM8 3v4m8-4v4M3 10h18M8 14h.1m3.9 0h.1m3.9 0h.1M8 17h.1m3.9 0h.1',
        'wallet' => 'M20 8H5a2 2 0 0 1 0-4h12v4M3 6v12q0 2 2 2h15V8m0 4h-5a2 2 0 0 0 0 4h5',
        'reports' => 'M5 20V9m7 11V4m7 16v-7',
        'bank' => 'm2 9 10-6 10 6H2Zm4 3v6m6-6v6m6-6v6M3 21h18',
        'card' => 'M4 5h16q2 0 2 2v10q0 2-2 2H4q-2 0-2-2V7q0-2 2-2ZM2 10h20M6 15h4',
        'advances' => 'M15 10a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM2 12h4v8H2zM6 13h5l2 2h3a2 2 0 0 1 0 4h-5m6-4 3-2a1.6 1.6 0 0 1 2 2.5L16 21H9l-3-2',
        'wealth' => 'M3 20v-5m6 5v-8m6 8v-5m6 5V9M3 11l6-6 6 5 6-7m-5 0h5v5',
        'target' => 'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0Zm-5 0a5 5 0 1 1-10 0 5 5 0 1 1 10 0ZM12 12h.01',
        'repeat' => 'm16 2 4 4-4 4M20 6H7a4 4 0 0 0-4 4v2m5 10-4-4 4-4m-4 4h13a4 4 0 0 0 4-4v-2',
        'shapes' => 'm12 2 5 8H7zM3 14h7v7H3zM21 17.5a3.5 3.5 0 1 1-7 0 3.5 3.5 0 1 1 7 0Z',
        'tag' => 'M3 3h9l10 10-9 9L3 12ZM8 8h.01',
        'fields' => 'M4 6h16M4 12h9M4 18h6m4-1h8m-4-4v8',
        'users' => 'M15 21v-2a5 5 0 0 0-5-5H7a5 5 0 0 0-5 5v2M12 7a3.5 3.5 0 1 1-7 0 3.5 3.5 0 1 1 7 0Zm4-3a3.5 3.5 0 0 1 0 7m1 3a5 5 0 0 1 5 5v2',
        'history' => 'M3 11a9 9 0 1 1 2 7M3 4v7h7m2-4v5l3 2',
        'trash' => 'M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7',
        'settings' => 'M3 7h4m4 0h10M3 17h10m4 0h4M11 7a2 2 0 1 1-4 0 2 2 0 1 1 4 0Zm6 10a2 2 0 1 1-4 0 2 2 0 1 1 4 0Z',
    };
@endphp
<svg class="sidebar__icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor"
     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    <path d="{{ $path }}"/>
</svg>
