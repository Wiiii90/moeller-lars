@extends('layouts.app')

@section('title', $post->title)
@section('meta_description', \App\Domain\Content\RichTextDocument::plainText((string) (($post->excerpt_enabled ? $post->excerpt : null) ?: $post->title)))
@section('canonical', app(\App\Domain\Content\CanonicalUrl::class)->forPath(($section->isHome() ? '/journal-entries' : $siteNodeRoute->path($section)).'/'.$post->getKey()))

@section('content')
    @php
        $preview = app(\App\Domain\Content\SitePreviewContext::class);
        $cover = $post->mediaUsages->firstWhere('role', \App\Models\JournalEntryMedia::ROLE_COVER);
        $gallery = $post->mediaUsages->where('role', \App\Models\JournalEntryMedia::ROLE_GALLERY)->sortBy('position');
        $postDate = $post->publicationDate()?->copy()->setTimezone(\App\Domain\Content\RegionalFormats::publicTimeZone());
        $galleryPresentation = $post->galleryPresentation();
    @endphp
    <article class="blog-post" {!! \App\Domain\Content\VideoPlaybackPolicy::attributes(\App\Domain\Content\VideoPlaybackPolicy::forEntry($post)) !!} @if ($post->shouldEnableImageViewer()) data-artwork-viewer-sequence @endif data-matomo-event-category="Journal" data-matomo-event-on-load="blog_view" data-matomo-event-name="blog:{{ $post->getKey() }}">
        <header class="blog-post__header">
            @if ($postDate instanceof \DateTimeInterface)
                <time class="blog-post__date" datetime="{{ $postDate->format('Y-m-d') }}">{{ \App\Domain\Content\RegionalFormats::publicDate($postDate) }}</time>
            @endif
            <h2 class="blog-post__title">{{ $post->title }}</h2>
        </header>
        @if ($cover instanceof \App\Models\JournalEntryMedia)
            <x-blog-cover :post="$post" :cover="$cover" :journal-media="$journalMedia" :priority="true" />
        @endif
        @if ($post->text_enabled && trim((string) ($post->body ?? '')) !== '')
            <div class="rich-text journal-entry-content blog-post__body">{!! $post->shouldEnableImageViewer() ? $journalMedia->renderRichText((string) $post->body) : $richText->render((string) $post->body) !!}</div>
        @endif
        @if ($post->gallery_enabled && $gallery->isNotEmpty())
            <section class="blog-post__gallery" aria-label="Post images">
                <x-journal-gallery :gallery="$gallery" :presentation="$galleryPresentation" label="Post images" :journal-media="$journalMedia" :include-copyright-notice="false" :enable-viewer="(bool) $post->shouldEnableImageViewer()" />
            </section>
        @endif
        {{-- An unpublished Journal has no navigable index in the protected site.
             The private editor can still render its staged entry. --}}
        @if (! $preview->active() || $section->getAttribute('state') === 'published')
            <footer class="blog-post__footer">
                <a href="{{ $preview->url($siteNodeRoute->url($section)) }}"><x-public-icon name="arrow-left" /> Back to {{ $section->title }}</a>
            </footer>
        @endif
    </article>
@endsection
