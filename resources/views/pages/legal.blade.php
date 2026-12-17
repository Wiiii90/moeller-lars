@extends('layouts.app')

@section('title', $legalHeading)

@section('content')
    <x-public.page-heading :title="$legalHeading" />
    <article class="custom-page legal-disclaimer public-legal-page" lang="{{ $legalLocale }}" aria-label="{{ $legalHeading }}">
        <div class="public-legal-page__layout">
            <x-public.legal-language-links :locales="$legalLocales" :locale="$legalLocale" />
            <div class="public-legal-page__copy">
                @php
                    $addressSection = collect($legalSections)->firstWhere('slug', 'imprint')
                        ?? collect($legalSections)->firstWhere('slug', 'privacy');
                @endphp
                @foreach ($legalSections as $section)
                    <section id="legal-{{ $section['slug'] }}" class="custom-page__legal"
                        aria-labelledby="legal-{{ $section['slug'] }}-heading" data-legal-section>
                        <h2 id="legal-{{ $section['slug'] }}-heading">{{ $section['label'] }}</h2>
                        <x-public.legal-copy :text="$section['text']" />
                        @if (filled($legalEmail) && $section === $addressSection && stripos($section['text'], $legalEmail) === false)
                            <p>{{ \App\Domain\Content\PublicLegalContent::label('email', $legalLocale) }}:
                                <a href="mailto:{{ $legalEmail }}">{{ $legalEmail }}</a>
                            </p>
                        @endif
                    </section>
                @endforeach
            </div>
        </div>
    </article>
@endsection
