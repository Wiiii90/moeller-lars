@extends('layouts.app')

@php
    $kind = $media->kind($artwork);
    $mime = $media->mimeType($artwork);
    $isVideo = $kind === 'video';
    $thumbnail = $isVideo ? null : $media->thumbnailVariant($artwork);
    $imageUrl = $thumbnail ? $media->variantUrl($thumbnail) : null;
    $posterVariant = $isVideo
        ? \App\Domain\Media\MediaPreviewVariant::videoPoster($media->primaryAsset($artwork))
        : null;
    $posterUrl = $posterVariant ? $media->variantUrl($posterVariant) : null;
    $originalUrl = $media->originalUrl($artwork);
    $thumbnailWidth = (int) ($thumbnail?->getAttribute('width') ?? 0);
    $thumbnailHeight = (int) ($thumbnail?->getAttribute('height') ?? 0);
    $primaryMedia = $media->primaryMedia($artwork);
    $primaryAsset = $primaryMedia->getRelationValue('mediaAsset');
    $category = $artwork->getRelationValue('category');
    $presentation = \App\Domain\Artwork\GalleryPresentation::class;
    $edgeMode = $presentation::edgeMode($category);
    $navigationEnabled = $edgeMode !== $presentation::EDGE_DISABLED;
    $sequence = $viewerArtworks->values();
    $currentIndex = $sequence->search(fn ($candidate) => $candidate->getKey() === $artwork->getKey());
    $previousArtwork = is_int($currentIndex) && $currentIndex > 0 ? $sequence->get($currentIndex - 1) : null;
    $nextArtwork = is_int($currentIndex) && $currentIndex < $sequence->count() - 1 ? $sequence->get($currentIndex + 1) : null;
    if (! $navigationEnabled) {
        $previousArtwork = null;
        $nextArtwork = null;
    }
    if ($edgeMode === $presentation::EDGE_CYCLIC && $sequence->count() > 1 && is_int($currentIndex)) {
        $previousArtwork ??= $sequence->last();
        $nextArtwork ??= $sequence->first();
    }
    $preview = app(\App\Domain\Content\SitePreviewContext::class);
    // Individual Artwork pages always use the accepted Expanded composition.
    // The Home Hero is a separate surface and remains independently owned.
    $viewerEnabled = $presentation::viewerEnabled($category);
    $informationRows = \App\Domain\Artwork\ArtworkInformation::rows($artwork, $primaryAsset);

    // A saved Rich Text fragment such as <p></p> is not visible editorial
    // content. Render only enabled and nonempty editorial Rich Text; leaving
    // the panel disabled never removes the author's saved description.
    $descriptionEnabled = (bool) $artwork->getAttribute('description_enabled');
    $renderedDescription = $descriptionEnabled
        ? (string) $richText->render((string) ($artwork->description ?? ''))
        : '';
    $plainDescription = html_entity_decode(strip_tags($renderedDescription), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $hasDescription = $descriptionEnabled && (
        preg_match('/[^\\p{Z}\\s]/u', $plainDescription) === 1
        || preg_match('/<(?:img|figure|video|audio|table|hr)\\b/i', $renderedDescription) === 1
    );
    // Hidden editorial text must not leak via the public meta description.
    $metaDescription = $descriptionEnabled ? trim(strip_tags((string) $artwork->description)) : '';
@endphp

{{-- Individual images and videos use one shared fitted-media composition.
     General still owns Menu and Page geometry. --}}
@section('content_class', 'site-content--fitted-artwork site-content--fitted-media')
@section('title', $artwork->title)
@section('meta_description', $metaDescription ?: $artwork->title.' — Lars Möller')
@section('canonical', ($stagedPreview ?? false) ? route('preview.home') : app(\App\Domain\Content\CanonicalUrl::class)->forPath('/artworks/'.$artwork->slug))

@section('content')
    <article class="artwork-detail" data-artwork-viewer-sequence
        {!! \App\Domain\Content\VideoPlaybackPolicy::attributes(\App\Domain\Content\VideoPlaybackPolicy::values($category)) !!}
        data-matomo-event-on-load="artwork_detail_view"
        data-matomo-event-category="Artwork"
        data-matomo-event-name="{{ $artwork->analytics_key }}"
    >
        <x-artwork-navigation
            :category="$category"
            :show-gallery-link="true"
            :previous-artwork="$previousArtwork"
            :next-artwork="$nextArtwork"
            :empty-step-mode="$navigationEnabled ? $presentation::EDGE_DISABLED : $presentation::EDGE_HIDDEN"
        />
        {{-- The media and information share one viewport-aware composition. --}}
        <div class="artwork-detail__fitted-group">
        <div class="artwork-detail__media">
            <div class="artwork-detail__media-stage">
            @if ($isVideo)
                <video
                    class="artwork-detail__video"
                    data-matomo-artwork-visibility="{{ $artwork->analytics_key }}"
                    src="{{ $originalUrl }}"
                    @if ($posterUrl) poster="{{ $posterUrl }}" @endif
                    @if ($posterVariant)
                        width="{{ $posterVariant->getAttribute('width') }}"
                        height="{{ $posterVariant->getAttribute('height') }}"
                    @endif
                    aria-label="{{ $media->altText($artwork) }}"
                    controls
                    muted
                    loop
                    playsinline
                    data-public-loop-video
                    preload="metadata"
                ></video>
            @endif
            @if ($viewerEnabled)
            <a
                class="artwork-detail__viewer-trigger{{ $isVideo ? ' artwork-detail__viewer-trigger--video-action' : '' }}"
                href="{{ $originalUrl }}"
                data-artwork-viewer-trigger
                data-viewer-key="{{ $artwork->slug }}"
                data-viewer-analytics-key="{{ $artwork->analytics_key }}"
                data-viewer-kind="{{ $kind }}"
                data-viewer-mime="{{ $mime }}"
                data-viewer-src="{{ $originalUrl }}"
                data-viewer-alt="{{ $media->altText($artwork) }}"
                data-viewer-title="{{ $artwork->title }}"
                data-viewer-page="{{ $presentation::artworkPagesEnabled($category) && ! ($stagedPreview ?? false) ? $preview->url(route('artworks.show', $artwork->slug)) : '' }}"
                data-viewer-navigation="{{ $presentation::viewerNavigationEnabled($category) ? '1' : '0' }}"
                data-viewer-cyclic="{{ $presentation::viewerNavigationCyclic($category) ? '1' : '0' }}"
                aria-label="Open {{ $artwork->title }} in media viewer"
            >
            @elseif (! $isVideo)
            <div class="artwork-detail__viewer-trigger artwork-detail__viewer-trigger--static">
            @endif
                @if ($isVideo)
                    @if ($viewerEnabled)
                        Open in viewer
                    @endif
                @else
                    <img
                        class="artwork-image artwork-detail__image"
                        data-matomo-artwork-visibility="{{ $artwork->analytics_key }}"
                        data-artwork-image-state="pending"
                        src="{{ $imageUrl }}"
                        alt="{{ $media->altText($artwork) }}"
                        @if ($thumbnailWidth > 0 && $thumbnailHeight > 0)
                            width="{{ $thumbnailWidth }}"
                            height="{{ $thumbnailHeight }}"
                        @endif
                        loading="eager"
                        decoding="async"
                        fetchpriority="high"
                    >
                @endif
            @if ($viewerEnabled)
            </a>
            @elseif (! $isVideo)
            </div>
            @endif
            </div>
        </div>

        @if ($informationRows !== [])
            <div class="artwork-detail__footer">
                <x-artwork-caption :artwork="$artwork" :rows="$informationRows" />
            </div>
        @endif
        </div>

        @if ($hasDescription)
            <div class="artwork-detail__narrative rich-text">{!! $renderedDescription !!}</div>
        @endif

        @if ($viewerEnabled)
        <div class="artwork-viewer-sequence-data" hidden aria-hidden="true">
            @foreach ($sequence as $viewerArtwork)
                @php
                    $viewerMediaUrl = $media->originalUrl($viewerArtwork);
                    $viewerKind = $media->kind($viewerArtwork);
                    $viewerMime = $media->mimeType($viewerArtwork);
                @endphp
                <span
                    data-artwork-viewer-item
                    data-viewer-key="{{ $viewerArtwork->slug }}"
                    data-viewer-analytics-key="{{ $viewerArtwork->analytics_key }}"
                    data-viewer-kind="{{ $viewerKind }}"
                    data-viewer-mime="{{ $viewerMime }}"
                    data-viewer-src="{{ $viewerMediaUrl }}"
                    data-viewer-alt="{{ $media->altText($viewerArtwork) }}"
                    data-viewer-title="{{ $viewerArtwork->title }}"
                    data-viewer-page="{{ $presentation::artworkPagesEnabled($category) && ! (($stagedPreview ?? false) && $viewerArtwork === $artwork) ? $preview->url(route('artworks.show', $viewerArtwork->slug)) : '' }}"
                    data-viewer-navigation="{{ $presentation::viewerNavigationEnabled($category) ? '1' : '0' }}"
                    data-viewer-cyclic="{{ $presentation::viewerNavigationCyclic($category) ? '1' : '0' }}"
                ></span>
            @endforeach
        </div>
        @endif
    </article>
@endsection
