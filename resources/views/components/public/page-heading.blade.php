@props(['section'])

@php
    $heading = $section instanceof \App\Models\SiteSection
        ? \App\Domain\Content\SitePageHeading::resolved($section)
        : null;
@endphp
@if ($heading !== null && $heading['enabled'])
    <header class="public-page-heading public-page-heading--{{ $heading['alignment'] }}">
        <h2 class="public-page-heading__title">{{ $heading['text'] }}</h2>
        @if ($heading['divider'] !== 'none')
            <div class="custom-page__divider custom-page__divider--{{ $heading['divider'] }} public-page-heading__divider" aria-hidden="true"></div>
        @endif
    </header>
@endif
