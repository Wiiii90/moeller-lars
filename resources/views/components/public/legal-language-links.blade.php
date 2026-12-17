@props(['locales', 'locale'])

@if (count($locales) > 1)
    <nav class="public-legal-languages" data-legal-languages
        aria-label="{{ \App\Domain\Content\PublicLegalContent::label('legal_language', $locale) }}">
        @foreach ($locales as $code => $name)
            @if ($code === $locale)
                <span lang="{{ $code }}" aria-current="true" aria-label="{{ $name }}">{{ strtoupper($code) }}</span>
            @else
                <a data-legal-language-link lang="{{ $code }}" hreflang="{{ $code }}" aria-label="{{ $name }}"
                    href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}">{{ strtoupper($code) }}</a>
            @endif
        @endforeach
    </nav>
@endif
