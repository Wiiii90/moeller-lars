    @php
        $isEmbedded = (bool) ($isEmbedded ?? false);
        $componentPreview = app(\App\Domain\Content\SitePreviewContext::class)->active();
        $imageBlockPrefix = $imageBlockPrefix ?? 'page';
        $homeImageViewerEnabled = (bool) (($isHome ?? false) && ($enableImageViewer ?? false));
        $editorDraftIndex = is_int($editorDraftBlockIndex ?? null) ? $editorDraftBlockIndex : null;
    @endphp
    <div class="custom-page{{ $isHome ? ' home-components' : '' }}{{ $isEmbedded ? ' custom-page--embedded' : '' }}"
        {!! \App\Domain\Content\VideoPlaybackPolicy::attributes(\App\Domain\Content\VideoPlaybackPolicy::values($componentSettings)) !!}
        @unless($isEmbedded)aria-label="{{ $label }}"@endunless @if ($homeImageViewerEnabled && ! $isEmbedded) data-artwork-viewer-sequence @endif>
        @foreach (\App\Models\CustomPageSetting::layoutProjection($blocks) as $blockIndex => $block)
            @php
                $blockIndex = $block['_root_index'] ?? $blockIndex;
                $type = is_array($block) ? ($block['type'] ?? null) : null;
                $headingAlignment = is_array($block) ? $componentSettings->componentHeadingAlignmentFor($block) : 'left';
                $headingDivider = is_array($block) ? $componentSettings->componentHeadingDividerFor($block) : 'none';
            @endphp
            @continue(! \App\Models\CustomPageSetting::componentVisibleInPresentation($block, $editorDraftIndex))
            @continue(in_array($type, \App\Models\CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true) && ! isset($embedded[$blockIndex]))

            @if (($block['layout_divider_before'] ?? 'none') !== 'none')
                <div class="custom-page__divider custom-page__divider--{{ $block['layout_divider_before'] }}" data-layout-flow="unit" aria-hidden="true"></div>
            @endif

            @if ($type === 'empty_space')
                @php
                    $space = \App\Models\CustomPageSetting::emptySpaceDimensions($block);
                    $spaceClass = 'custom-page__space--'.$space['height'].$space['unit'];
                @endphp
                @push('public-component-styles')
                    <style nonce="{{ request()->attributes->get(\App\Http\Middleware\SecurityHeaders::STYLE_NONCE_ATTRIBUTE) }}">
                        .{{ $spaceClass }} { block-size: {{ $space['height'] }}{{ $space['unit'] }}; }
                    </style>
                @endpush
                <div id="custom-page-component-{{ $imageBlockPrefix }}-{{ $blockIndex }}"
                    class="custom-page__component custom-page__space {{ $spaceClass }}{{ $editorDraftIndex === $blockIndex ? ' custom-page__space--editing' : '' }}"
                    data-layout-flow="unit" aria-hidden="true"></div>
            @endif

            @if ($type === 'layout')
                @if (is_array($block['column_widths'] ?? null))
                    @push('public-component-styles')
                        <style nonce="{{ request()->attributes->get(\App\Http\Middleware\SecurityHeaders::STYLE_NONCE_ATTRIBUTE) }}">
                            #custom-page-component-{{ $imageBlockPrefix }}-{{ $blockIndex }} {
                                --custom-page-layout-tracks: {{ \App\Domain\Content\LayoutColumnWidths::cssTracks($block) }};
                            }
                        </style>
                    @endpush
                @endif
                <section id="custom-page-component-{{ $imageBlockPrefix }}-{{ $blockIndex }}"
                    class="custom-page__component custom-page__layout custom-page__layout--mode-{{ $block['layout_mode'] ?? 'rows' }} custom-page__layout--columns-{{ $block['columns'] }} custom-page__layout--layout-{{ $block['column_layout'] ?? 'equal' }} custom-page__layout--gap-{{ $block['gap'] }}"
                    aria-label="Layout">
                    @foreach ($block['areas'] as $area)
                        <div class="custom-page__layout-area custom-page__layout-area--border-{{ $area['border'] }}"
                            data-layout-area="{{ $area['id'] }}">
                            @if (($area['blocks'] ?? []) !== [])
                                @include('pages.partials.component-sequence', [
                                    'blocks' => $area['blocks'],
                                    'label' => $label,
                                    'isEmbedded' => true,
                                    'imageBlockPrefix' => $imageBlockPrefix,
                                    'editorDraftBlockIndex' => $editorDraftIndex,
                                ])
                            @endif
                        </div>
                    @endforeach
                </section>
            @endif

            @if (in_array($type, \App\Models\CustomPageSetting::MEDIA_COMPONENT_TYPES, true))
                @php
                    $assetId = is_numeric($block['media_asset_id'] ?? null) ? (int) $block['media_asset_id'] : null;
                    $asset = $assetId !== null ? $assets->get($assetId) : null;
                    $isVideo = $asset !== null && \App\Domain\Media\MediaTypePolicy::isVideo((string) $asset->getAttribute('mime_type'));
                    $posterVariant = $isVideo && $asset->getAttribute('state') === 'available'
                        ? \App\Domain\Media\MediaPreviewVariant::videoPoster($asset) : null;
                    $posterUrl = $posterVariant ? $media->variantUrl($posterVariant) : null;
                    $variant = $asset !== null && $asset->getAttribute('state') === 'available' && ! $isVideo
                        ? $media->thumbnailVariantForAsset($asset) : null;
                    $decorative = (bool) ($block['image_decorative'] ?? false);
                    $imageAlignment = \App\Models\CustomPageSetting::imageAlignment($block);
                    $imageAlt = $asset !== null && ! $decorative ? $media->altTextForAsset($asset) : '';
                    $loading = $blockIndex === 0 ? 'eager' : 'lazy';
                    $imageScalePercent = \App\Models\CustomPageSetting::imageScalePercent($block);
                    $imageScale = $imageScalePercent / 100;
                @endphp

                @if ($asset !== null && ($variant !== null || $isVideo))
                    {{-- Livewire retains head styles across navigation and history.
                         Bind each nonce-authorized rule to its scale, not a page-local
                         block index that can identify a different image after a swap. --}}
                    @if ($imageScale !== 1.0)
                        @push('public-component-styles')
                            <style nonce="{{ request()->attributes->get(\App\Http\Middleware\SecurityHeaders::STYLE_NONCE_ATTRIBUTE) }}">
                                .custom-page__image--scale-{{ $imageScalePercent }} {
                                    --custom-page-image-width: {{ 28 * $imageScale }}rem;
                                }
                            </style>
                        @endpush
                    @endif
                    <div data-layout-flow="unit">
                        <figure id="custom-page-image-{{ $blockIndex }}" class="custom-page__component custom-page__media custom-page__image custom-page__image--scale-{{ $imageScalePercent }} custom-page__image--align-{{ $imageAlignment }}" data-component-heading-alignment="{{ $headingAlignment }}" data-component-heading-divider="{{ $headingDivider }}">
                            @if ($componentSettings->componentHeadingVisible($block))
                                @php($mediaHeading = $componentSettings->componentHeadingText($block))
                                @if ($isHome)<h2>{{ $mediaHeading }}</h2>@else<h3>{{ $mediaHeading }}</h3>@endif
                            @endif
                            @if ($isVideo)
                                <video src="{{ $media->originalUrlForAsset($asset) }}"
                                    {!! \App\Domain\Content\VideoPlaybackPolicy::attributes(\App\Domain\Content\VideoPlaybackPolicy::values($block, \App\Domain\Content\VideoPlaybackPolicy::values($componentSettings))) !!}
                                    @if ($posterUrl) poster="{{ $posterUrl }}" @endif
                                    @if ($posterVariant)
                                        width="{{ $posterVariant->getAttribute('width') }}"
                                        height="{{ $posterVariant->getAttribute('height') }}"
                                    @endif
                                    @if ($decorative) aria-hidden="true" @else aria-label="{{ $imageAlt }}" @if (\App\Models\CustomPageSetting::videoControls($block)) controls @endif @endif
                                    muted loop playsinline preload="metadata" data-public-loop-video></video>
                            @else
                                <img src="{{ $media->variantUrl($variant) }}" alt="{{ $imageAlt }}" loading="{{ $loading }}" decoding="async" @if ($homeImageViewerEnabled && ! $decorative) {!! $imageViewer->attributes('home-image-'.$imageBlockPrefix.'-'.$blockIndex, $media->originalUrlForAsset($asset), $imageAlt) !!} @endif>
                            @endif
                        </figure>
                    </div>
                @endif
            @endif

            @if ($type === 'text')
                <section id="custom-page-component-{{ $imageBlockPrefix }}-{{ $blockIndex }}" class="custom-page__component" data-layout-flow="stream"
                    data-component-heading-alignment="{{ $headingAlignment }}" data-component-heading-divider="{{ $headingDivider }}">
                    <div class="custom-page__copy" data-layout-flow="stream">
                        @php($textHeading = $componentSettings->componentHeadingText($block))
                        @if ($componentSettings->componentHeadingVisible($block) && filled($textHeading))
                            @if ($isHome)<h2 data-layout-flow="unit">{{ $textHeading }}</h2>@else<h3 data-layout-flow="unit">{{ $textHeading }}</h3>@endif
                        @endif
                        @if (filled($block['body'] ?? null))
                            <div class="rich-text">{!! $homeImageViewerEnabled ? $imageViewer->renderRichText((string) $block['body'], 'home-rich-'.$imageBlockPrefix.'-'.$blockIndex) : $richText->render((string) $block['body']) !!}</div>
                        @endif
                    </div>
                </section>
            @endif

            @if (isset($embedded[$blockIndex]) && in_array($type, \App\Models\CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true))
                @php($template = $embedded[$blockIndex])
                <section id="custom-page-component-{{ $imageBlockPrefix }}-{{ $blockIndex }}"
                    class="custom-page__component custom-page__embedded custom-page__embedded--{{ $type }}"
                    data-layout-flow="{{ $type === 'hero_artworks' ? 'unit' : 'stream' }}"
                    data-component-heading-alignment="{{ $headingAlignment }}" data-component-heading-divider="{{ $headingDivider }}"
                    aria-label="{{ ucwords(str_replace('_', ' ', $type)) }}">
                    @if ($componentSettings->componentHeadingVisible($block))
                        @php($embeddedHeading = $componentSettings->componentHeadingText($block))
                        @if ($isHome)<h2 data-layout-flow="unit">{{ $embeddedHeading }}</h2>@else<h3 data-layout-flow="unit">{{ $embeddedHeading }}</h3>@endif
                    @endif
                    @if ($type === 'gallery')
                        @include('pages.artworks.partials.list', $template)
                    @elseif ($type === 'hero_artworks')
                        @include('pages.gallery.hero-artwork', $template)
                    @elseif ($type === 'exhibitions')
                        @include('pages.exhibitions.partials.list', [
                            'exhibitions' => $template['exhibitions'],
                            'journalMedia' => app(\App\Domain\Content\JournalMediaRenderer::class),
                            'embedPrefix' => $imageBlockPrefix.'-'.$blockIndex,
                        ])
                    @elseif ($type === 'blog')
                        @include('pages.blog.partials.list', [
                            'posts' => $template['posts'],
                            'section' => $template['section'],
                            'embeddedListing' => true,
                            'journalMedia' => app(\App\Domain\Content\JournalMediaRenderer::class),
                        ])
                    @endif
                </section>
            @endif

            @if ($type === 'contact' && array_any($componentSettings->contactChildren($block), \App\Models\CustomPageSetting::contactChildPublished(...)))
                <div id="custom-page-component-{{ $imageBlockPrefix }}-{{ $blockIndex }}" class="custom-page__component custom-page__contact" data-layout-flow="unit"
                    data-component-heading-alignment="{{ $headingAlignment }}" data-component-heading-divider="{{ $headingDivider }}">
                    <x-contact :submittable="! $componentPreview" :title="$componentSettings->componentHeadingText($block)" :show-heading="$componentSettings->componentHeadingVisible($block)" :heading-id="'contact-heading-'.$imageBlockPrefix.'-'.$blockIndex" :field-prefix="'contact-'.$imageBlockPrefix.'-'.$blockIndex" />
                </div>
            @endif

            @if ($type === 'legal_disclaimer')
                @php($legalSections = \App\Domain\Content\PublicLegalContent::embeddedSections(
                    $generalSettings, $componentPreview
                ))
                @if ($legalSections !== [])
                    <section id="custom-page-component-{{ $imageBlockPrefix }}-{{ $blockIndex }}" class="legal-disclaimer custom-page__component custom-page__legal" data-layout-flow="stream" aria-labelledby="legal-heading-{{ $imageBlockPrefix }}-{{ $blockIndex }}">
                        <h2 id="legal-heading-{{ $imageBlockPrefix }}-{{ $blockIndex }}" data-layout-flow="unit">Legal Disclaimer</h2>
                        <x-public.legal-sections :sections="$legalSections" />
                    </section>
                @endif
            @endif
        @endforeach
    </div>
