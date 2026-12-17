@props(['post', 'cover', 'journalMedia', 'postUrl' => null, 'priority' => false])

@php
    $listing = $postUrl !== null;
    $alignment = $post->coverAlignment();
    $scale = $post->coverScalePercent();
@endphp

{{-- Scale-keyed rules remain correct when Livewire retains previous head styles. --}}
@if ($scale !== \App\Models\BlogPost::DEFAULT_COVER_SCALE_PERCENT)
    @pushOnce('public-component-styles', 'blog-cover-scale-'.$scale)
        <style nonce="{{ request()->attributes->get(\App\Http\Middleware\SecurityHeaders::STYLE_NONCE_ATTRIBUTE) }}">
            .blog-cover--scale-{{ $scale }} { --blog-cover-scale: {{ $scale / 100 }}; }
        </style>
    @endPushOnce
@endif

<div class="blog-cover blog-cover--{{ $alignment }} blog-cover--scale-{{ $scale }} {{ $listing ? 'blog-entry__mount' : 'blog-post__cover-mount' }}">
    @if ($listing)
        <a href="{{ $postUrl }}" class="blog-entry__cover" aria-label="Read {{ $post->title }}">
            {!! $journalMedia->render($cover, 'journal-entry-media journal-entry-media--listing-cover', $priority, includeInheritedCopyright: false, includeCopyrightNotice: false, showCaption: false) !!}
        </a>
    @else
        {!! $journalMedia->render($cover, 'journal-entry-media journal-entry-media--cover blog-post__cover-media', $priority, includeInheritedCopyright: false, includeCopyrightNotice: false, showCaption: false, enableViewer: $post->shouldEnableImageViewer()) !!}
    @endif
</div>
