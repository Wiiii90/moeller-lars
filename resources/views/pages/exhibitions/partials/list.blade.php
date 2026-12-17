    <section class="exhibitions-page" data-layout-flow="stream" aria-label="Exhibitions">
        @foreach ($exhibitions as $exhibition)
            @php
                $timing = $exhibition->temporalState(now());
                $cover = $exhibition->mediaUsages->firstWhere('role', \App\Models\JournalEntryMedia::ROLE_COVER);
                $gallery = $exhibition->shouldShowPublicGallery()
                    ? $exhibition->mediaUsages->where('role', \App\Models\JournalEntryMedia::ROLE_GALLERY)->sortBy('position')
                    : collect();
                $galleryPresentation = $exhibition->galleryPresentation();
                $displayDate = $exhibition->displayDate();
                $vernissage = $exhibition->shouldShowPublicVernissage() ? $exhibition->vernissageDisplay() : null;
                $address = $exhibition->publicAddress();
                $map = $exhibition->shouldShowPublicMap() ? $exhibition->mapPresentation() : null;
                $mapDialogId = 'exhibition-map-'.(isset($embedPrefix) ? $embedPrefix.'-' : '').$exhibition->getKey();
                $attribution = $exhibition->summaryAttribution();
                $physicalVenue = $exhibition->publicVenue();
                $location = $exhibition->mapLocationLabel();
                $hasDescription = $exhibition->hasDistinctPublicDescription();
                $viewerEnabled = $exhibition->shouldEnableImageViewer();
                $hasCover = $cover instanceof \App\Models\JournalEntryMedia;
                $hasFacts = $vernissage !== null || $address !== null || $physicalVenue !== null;
                $hasActions = $map !== null || ($exhibition->publicFieldVisible('external_url') && $exhibition->external_url !== null);
                $hasFeature = $hasCover || $hasFacts || $hasActions || $hasDescription;
                $hasDetails = $hasFeature || $gallery->isNotEmpty();
            @endphp
            <article id="exhibition-{{ isset($embedPrefix) ? $embedPrefix.'-' : '' }}{{ $exhibition->getKey() }}" class="exhibition-entry{{ $hasCover ? ' exhibition-entry--with-cover' : '' }}" data-layout-flow="unit" {!! \App\Domain\Content\VideoPlaybackPolicy::attributes(\App\Domain\Content\VideoPlaybackPolicy::forEntry($exhibition)) !!} @if ($viewerEnabled) data-artwork-viewer-sequence @endif data-matomo-event-view="exhibition_view" data-matomo-event-category="Journal" data-matomo-event-name="exhibition:{{ $exhibition->getKey() }}">
                @if ($hasDetails)
                    <details class="exhibition-entry__disclosure" data-matomo-event-open="exhibition_open" data-matomo-event-category="Journal" data-matomo-event-name="exhibition:{{ $exhibition->getKey() }}">
                        <summary class="exhibition-entry__summary">
                @else
                    <div class="exhibition-entry__summary exhibition-entry__summary--static">
                @endif
                    <span class="exhibition-entry__schedule">
                        @if ($displayDate !== null)
                            <span class="exhibition-entry__date">{{ $displayDate }}</span>
                        @endif
                        @if (in_array($timing, ['current', 'upcoming'], true))
                            <span class="exhibition-entry__timing">{{ $timing === 'current' ? 'Current' : 'Upcoming' }}</span>
                        @endif
                    </span>
                    @if ($hasCover)
                        @php
                            $isVideoCover = \App\Domain\Media\MediaTypePolicy::isVideo(
                                (string) $cover->mediaAsset?->getAttribute('mime_type')
                            );
                        @endphp
                        <span class="exhibition-entry__teaser">
                            <span class="exhibition-entry__teaser-media" aria-hidden="true">
                                {!! $journalMedia->renderPreview($cover) !!}
                            </span>
                            @if ($isVideoCover)
                                <button class="exhibition-entry__video-play" type="button"
                                    data-exhibition-video-play
                                    aria-label="Open and play video for {{ $exhibition->title }}">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                        <path d="M9 5.5 18 12l-9 6.5z" fill="currentColor" />
                                    </svg>
                                </button>
                            @endif
                        </span>
                    @endif
                    <span class="exhibition-entry__heading">
                        <span class="exhibition-entry__title">{{ $exhibition->title }}</span>
                        @if ($attribution !== null)
                            <span class="exhibition-entry__byline">
                                <span class="exhibition-entry__location">{{ $attribution }}</span>
                            </span>
                        @endif
                    </span>
                @if ($hasDetails)
                        </summary>
                        <div class="exhibition-entry__body">
                            {{-- The cover reserves its real height; editorial content
                                 can reclaim the room below it. --}}
                            @if ($hasFeature)
                                <div class="exhibition-entry__feature{{ $hasCover ? ' exhibition-entry__feature--with-cover' : '' }}">
                                    @if ($hasCover)
                                        {!! $journalMedia->render($cover, 'journal-entry-media journal-entry-media--cover exhibition-entry__cover', includeInheritedCopyright: false, showCaption: false, enableViewer: (bool) $viewerEnabled) !!}
                                    @endif
                                    @if ($hasFacts || $hasActions || $hasDescription)
                                        <div class="exhibition-entry__content">
                                            @if ($hasFacts || $hasActions)
                                                <div class="exhibition-entry__info">
                                                    @if ($hasFacts)
                                                        <dl class="exhibition-entry__facts">
                                                            @if ($physicalVenue !== null)
                                                                <div class="exhibition-entry__fact">
                                                                    <dt>Venue</dt>
                                                                    <dd>{{ $physicalVenue }}</dd>
                                                                </div>
                                                            @endif
                                                            @if ($vernissage !== null)
                                                                <div class="exhibition-entry__fact">
                                                                    <dt>Vernissage</dt>
                                                                    <dd>{{ $vernissage }}</dd>
                                                                </div>
                                                            @endif
                                                            @if ($address !== null)
                                                                <div class="exhibition-entry__fact">
                                                                    <dt>Address</dt>
                                                                    <dd>{{ $address }}</dd>
                                                                </div>
                                                            @endif
                                                        </dl>
                                                    @endif
                                                    @if ($hasActions)
                                                        <div class="exhibition-entry__links">
                                                            @if ($map !== null)
                                                                <button class="exhibition-entry__map-trigger" type="button"
                                                                    data-exhibition-map-open
                                                                    aria-haspopup="dialog"
                                                                    aria-controls="{{ $mapDialogId }}">
                                                                    Show map
                                                                </button>
                                                            @endif
                                                            @if ($exhibition->publicFieldVisible('external_url') && $exhibition->external_url !== null)
                                                                <a href="{{ $exhibition->external_url }}" target="_blank" rel="noopener noreferrer"
                                                                    data-matomo-event-category="Journal"
                                                                    data-matomo-event-action="exhibition_external_click"
                                                                    data-matomo-event-name="exhibition:{{ $exhibition->getKey() }}">More information <x-public-icon name="external-link" /></a>
                                                            @endif
                                                        </div>
                                                    @endif
                                                </div>
                                            @endif
                                            @if ($hasDescription)
                                                <div class="rich-text journal-entry-content exhibition-entry__description">{!! $viewerEnabled ? $journalMedia->renderRichText((string) $exhibition->description) : $richText->render((string) $exhibition->description) !!}</div>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endif

                            @if ($gallery->isNotEmpty())
                                {{-- The Gallery follows the feature's text axis.
                                     Gallery modes query that actual reading width. --}}
                                <div class="exhibition-entry__gallery-lane">
                                    <x-journal-gallery :gallery="$gallery" :presentation="$galleryPresentation" label="Exhibition media" :journal-media="$journalMedia" :show-captions="true" :enable-viewer="(bool) $viewerEnabled" />
                                </div>
                            @endif

                            @if ($map !== null)
                                <dialog id="{{ $mapDialogId }}"
                                    class="exhibition-map-dialog"
                                    aria-labelledby="{{ $mapDialogId }}-heading">
                                    <div class="exhibition-map-dialog__content">
                                        <header class="exhibition-map-dialog__header">
                                            <div class="exhibition-map-dialog__identity">
                                                <span class="exhibition-map-dialog__eyebrow">Exhibition location</span>
                                                <h4 id="{{ $mapDialogId }}-heading">{{ $exhibition->title }}</h4>
                                                @if ($location !== null)
                                                    <p>{{ $location }}</p>
                                                @endif
                                            </div>
                                            <button class="exhibition-map-dialog__close" type="button" data-exhibition-map-close>
                                                Close <x-public-icon name="close" />
                                            </button>
                                        </header>
                                        <div class="exhibition-map-dialog__canvas"
                                            data-exhibition-map-canvas
                                            data-latitude="{{ $map['latitude'] }}"
                                            data-longitude="{{ $map['longitude'] }}"
                                            data-leaflet-script="{{ asset('assets/leaflet/leaflet.js') }}"
                                            data-leaflet-style="{{ asset('assets/leaflet/leaflet.css') }}"
                                            role="region"
                                            aria-label="Map for {{ $exhibition->title }}">
                                            <p class="exhibition-map-dialog__status" data-exhibition-map-status role="status">Loading map…</p>
                                        </div>
                                        <footer class="exhibition-map-dialog__footer">
                                            <a href="{{ $map['public_url'] }}" target="_blank" rel="noopener noreferrer"
                                                data-matomo-event-category="Journal"
                                                data-matomo-event-action="exhibition_directions_click"
                                                data-matomo-event-name="exhibition:{{ $exhibition->getKey() }}">
                                                {{ in_array($timing, ['current', 'upcoming'], true) ? 'Directions in OpenStreetMap' : 'Open in OpenStreetMap' }}
                                                <x-public-icon name="external-link" />
                                            </a>
                                        </footer>
                                    </div>
                                </dialog>
                            @endif
                        </div>
                    </details>
                @else
                    </div>
                @endif
            </article>
            @unless ($loop->last)
                <div class="exhibition-entry-boundary" data-layout-flow="unit" aria-hidden="true"></div>
            @endunless
        @endforeach
    </section>
