@props(['locale'])

<svg width="16" height="10" viewBox="0 0 16 10" data-language-flag="{{ $locale }}" aria-hidden="true" focusable="false">
    @switch($locale)
        @case('en')
            <path fill="#18336a" d="M0 0h16v10H0z"/>
            <path stroke="#fff" stroke-width="2.1" d="m0 0 16 10M16 0 0 10"/>
            <path stroke="#c8243b" stroke-width=".75" d="m0 0 16 10M16 0 0 10"/>
            <path stroke="#fff" stroke-width="3.2" d="M0 5h16M8 0v10"/>
            <path stroke="#c8243b" stroke-width="1.8" d="M0 5h16M8 0v10"/>
            @break
        @case('de')
            <path fill="#191919" d="M0 0h16v10H0z"/>
            <path fill="#d12732" d="M0 3.33h16V10H0z"/>
            <path fill="#f3c346" d="M0 6.67h16V10H0z"/>
            @break
        @case('es')
            <path fill="#bd1932" d="M0 0h16v10H0z"/>
            <path fill="#fac748" d="M0 2.5h16v5H0z"/>
            @break
        @case('fr')
            <path fill="#204b91" d="M0 0h16v10H0z"/>
            <path fill="#f7f7f5" d="M5.33 0H16v10H5.33z"/>
            <path fill="#d73349" d="M10.67 0H16v10h-5.33z"/>
            @break
    @endswitch
</svg>
