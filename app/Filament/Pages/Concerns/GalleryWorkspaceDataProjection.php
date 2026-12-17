<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Analytics\ArtistReportingService;
use App\Domain\Artwork\ArtworkDate;
use App\Domain\Artwork\ArtworkPublicationService;
use App\Domain\Artwork\GalleryPresentation;
use App\Domain\Artwork\PublicArtworkQuery;
use App\Domain\Content\RegionalFormats;
use App\Domain\Media\MediaTypePolicy;
use App\Domain\Publication\CommittedRead;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

trait GalleryWorkspaceDataProjection
{
    public int $unfilteredArtworkCount = 0;

    private function loadGalleryDataset(): void
    {
        /** @var ArtworkCategory $gallery */
        $gallery = ArtworkCategory::query()->findOrFail((int) $this->galleryContext['id']);
        /** @var EloquentCollection<int, Artwork> $records */
        $records = GalleryPresentation::orderArtworks(Artwork::query()
            ->where('artwork_category_id', $this->galleryContext['id'])
            ->with([
                'artworkMedia' => static fn ($query) => $query
                    ->where('role', 'primary')->orderBy('position')
                    ->select(['id', 'artwork_id', 'media_asset_id', 'role', 'position', 'alt_text_override']),
                'artworkMedia.mediaAsset:id,state,mime_type,alt_text',
                'artworkMedia.mediaAsset.variants:id,media_asset_id,variant_kind,mime_type,state,storage_key,byte_size',
            ]), $gallery)
            ->get(['id', 'analytics_key', 'title', 'slug', 'state', 'year', 'month', 'day', 'medium', 'dimensions']);

        $this->unfilteredArtworkCount = $records->count();
        $this->publishedCount = $records->where('state', 'published')->count();
        $galleryPublished = $this->galleryContext['state'] === 'published';
        $artworkPagesEnabled = GalleryPresentation::artworkPagesEnabled($gallery);
        $count = $records->count();

        // The button opens the last truly public Artwork detail page, not a
        // Working draft and not merely a row bearing a published state flag.
        // One canonical public read also preserves the old LIVE slug until Commit.
        $committedSlugs = $records->isEmpty() ? [] : app(CommittedRead::class)->run(
            fn (): array => app(PublicArtworkQuery::class)->publicDetailSlugsForIds($records->modelKeys()),
        );

        $publication = app(ArtworkPublicationService::class);
        $this->artworkDataset = $records->values()->map(function (Artwork $artwork, int $index) use ($galleryPublished, $artworkPagesEnabled, $count, $committedSlugs, $publication): array {
            $readiness = $publication->readiness($artwork, $galleryPublished, includePreview: true);
            $primaryAsset = $readiness['asset'];
            $thumbnail = $readiness['preview'];
            $mime = $primaryAsset instanceof MediaAsset ? (string) $primaryAsset->getAttribute('mime_type') : '';
            $kind = MediaTypePolicy::isVideo($mime) ? 'video' : (MediaTypePolicy::isImage($mime) ? 'image' : 'none');
            $mediaReady = $readiness['media_problem'] === null;

            return [
                'id' => (int) $artwork->getKey(),
                'analytics_key' => (string) ($artwork->getAttribute('analytics_key') ?? ''),
                'sequence' => $index + 1,
                'title' => (string) $artwork->getAttribute('title'),
                'slug' => (string) $artwork->getAttribute('slug'),
                'state' => (string) $artwork->getAttribute('state'),
                'state_label' => $artwork->getAttribute('state') === 'draft'
                    ? 'Unpublished'
                    : ucfirst((string) $artwork->getAttribute('state')),
                'readiness_label' => $readiness['publication_problem'] ?? 'Ready',
                'is_ready' => $readiness['publication_problem'] === null,
                // Only published Working Artworks on a published Gallery
                // have a public Preview detail route. The Stage editor
                // separately previews viable unpublished drafts.
                'can_preview' => $artworkPagesEnabled
                    && $galleryPublished
                    && $artwork->getAttribute('state') === 'published'
                    && filled($artwork->getAttribute('slug'))
                    && $mediaReady,
                // Selected Editor uses its protected Stage preview even when
                // public Artwork Detail pages are deliberately disabled.
                'can_editor_preview' => $artwork->getAttribute('state') !== 'archived'
                    && $mediaReady,
                'year' => $artwork->getAttribute('year'),
                'date' => ArtworkDate::display($artwork),
                'medium' => $artwork->getAttribute('medium'),
                'dimensions' => $artwork->getAttribute('dimensions'),
                'primary_kind' => $kind,
                'primary_media_asset_id' => $primaryAsset instanceof MediaAsset ? (int) $primaryAsset->getKey() : null,
                'primary_variant_id' => $thumbnail instanceof MediaVariant ? (int) $thumbnail->getKey() : null,
                'thumbnail_url' => $thumbnail instanceof MediaVariant ? route('admin.media.variant', $thumbnail) : null,
                'primary_original_url' => $primaryAsset instanceof MediaAsset && $primaryAsset->getAttribute('state') === 'available'
                    ? route('admin.media.original', $primaryAsset)
                    : null,
                'public_url' => isset($committedSlugs[(int) $artwork->getKey()])
                    ? route('artworks.show', ['slug' => $committedSlugs[(int) $artwork->getKey()]])
                    : null,
                'can_move_up' => $index > 0,
                'can_move_down' => $index < $count - 1,
            ];
        })->all();

        $currentIds = array_fill_keys(array_column($this->artworkDataset, 'id'), true);
        $this->selectedArtworkIds = array_values(array_filter(
            $this->selectedArtworkIds,
            static fn (int|string $id): bool => isset($currentIds[(int) $id]),
        ));
    }

    private function loadGalleryAnalytics(): void
    {
        $analyticsKeys = collect($this->artworkDataset)
            ->pluck('analytics_key')
            ->filter(static fn (mixed $key): bool => is_string($key) && trim($key) !== '')
            ->values()
            ->all();

        // Analytics is an initial workspace snapshot. Filters, selection, preview and
        // normal mutations reuse it instead of turning UI interactions into Matomo calls.
        $this->analytics = app(ArtistReportingService::class)->gallery(
            (string) $this->galleryContext['path'],
            $analyticsKeys,
            '30d',
            (int) $this->galleryContext['section_id'],
        );
    }

    /** @var list<array<string, mixed>>|null Request-local, never dehydrated by Livewire. */
    private ?array $visibleArtworksCache = null;

    /** @return list<array<string, mixed>> */
    public function visibleArtworks(): array
    {
        if ($this->visibleArtworksCache !== null) {
            return $this->visibleArtworksCache;
        }
        $analyticsState = (string) (($this->analytics ?? [])['artworks']['state'] ?? 'unavailable');
        $rawAnalyticsRows = ($this->analytics ?? [])['artworks']['rows'] ?? [];
        $analyticsRows = collect(is_array($rawAnalyticsRows) ? $rawAnalyticsRows : [])
            ->mapWithKeys(static function (mixed $row): array {
                if (! is_array($row)) {
                    return [];
                }

                $key = (string) ($row['analytics_key'] ?? '');

                return $key === '' ? [] : [$key => $row];
            });
        $analyticsAvailable = $analyticsState !== 'unavailable';
        $search = mb_strtolower(trim($this->search));
        $status = $this->statusFilter;
        $readiness = $this->readinessFilter;

        return $this->visibleArtworksCache = collect($this->artworkDataset)
            ->filter(static function (array $artwork) use ($search, $status, $readiness): bool {
                if ($status !== 'any' && $artwork['state'] !== $status) {
                    return false;
                }
                if ($readiness === 'ready' && ! $artwork['is_ready']) {
                    return false;
                }
                if ($readiness === 'needs-attention' && $artwork['is_ready']) {
                    return false;
                }
                if ($search === '') {
                    return true;
                }

                $haystack = mb_strtolower(implode(' ', array_filter([
                    $artwork['title'] ?? null,
                    $artwork['medium'] ?? null,
                    $artwork['year'] ?? null,
                    $artwork['date'] ?? null,
                    $artwork['dimensions'] ?? null,
                ], static fn (mixed $value): bool => $value !== null && $value !== '')));

                return str_contains($haystack, $search);
            })
            ->map(static function (array $artwork) use ($analyticsRows, $analyticsAvailable): array {
                $analyticsRow = $analyticsRows->get((string) ($artwork['analytics_key'] ?? ''));
                $analyticsRow = is_array($analyticsRow) ? $analyticsRow : [];
                unset($artwork['analytics_key']);
                $artwork['analytics'] = [
                    'available' => $analyticsAvailable,
                    'views' => $analyticsAvailable ? (int) ($analyticsRow['detail_views'] ?? 0) : null,
                    'opens' => $analyticsAvailable ? (int) ($analyticsRow['viewer_opens'] ?? 0) : null,
                    'zooms' => $analyticsAvailable ? (int) ($analyticsRow['zooms'] ?? 0) : null,
                    'attention' => $analyticsAvailable ? (string) ($analyticsRow['attention_label'] ?? '0s') : '—',
                ];

                return $artwork;
            })
            ->values()
            ->all();
    }

    private function projectArtworks(): void
    {
        $this->visibleArtworksCache = null;
        // The filtered projection is derived once per request and never
        // serialized as a second copy of the complete Gallery dataset.
        $visibleIds = array_fill_keys(array_column($this->visibleArtworks(), 'id'), true);
        $this->selectedArtworkIds = array_values(array_filter(
            $this->selectedArtworkIds,
            static fn (int|string $id): bool => isset($visibleIds[(int) $id]),
        ));
    }

    private function refreshWorkspaceAfterMutation(bool $reloadActiveEditor = false): void
    {
        $this->actionArtworkCache = [];
        $this->artworkPreviewDialogDataCache = [];
        $previousRows = $this->artworkDataset;
        $draftUrl = $this->galleryEditorPreviewUrl();
        $hadSnapshot = session()->has('gallery.stage.preview.'.$this->getId());
        $this->loadGalleryDataset();
        $this->projectArtworks();
        $this->refreshGalleryMetrics();

        $id = $this->selectedStageArtworkId;
        if ($id !== null && ! in_array($id, $this->selectedGalleryArtworkIds(), true)) {
            $this->onGalleryStageSelectionChanged(activateSelected: false, focusPreview: false, dispatchRefresh: false);
        } elseif ($id !== null) {
            if (! $reloadActiveEditor) {
                $this->rememberSelectedGalleryArtworkChanges(false);
            }
            if ($reloadActiveEditor || ! ($this->selectedGalleryArtworkEdits[$id]['dirty'] ?? false)) {
                $this->loadSelectedGalleryArtwork($id);
            }
        }
        $this->syncGalleryPreviewFocus(focus: false, dispatchRefresh: false);

        $currentRows = collect($this->artworkDataset)->keyBy('id');
        $routeChanges = [];
        foreach ($previousRows as $row) {
            if (! ($row['can_preview'] ?? false)) {
                continue;
            }
            $current = $currentRows->get($row['id']);
            if (($current['can_preview'] ?? false) && $current['slug'] === $row['slug']) {
                continue;
            }
            $routeChanges[] = [
                'from' => route('preview.artworks.show', ['slug' => $row['slug']]),
                'to' => ($current['can_preview'] ?? false)
                    ? route('preview.artworks.show', ['slug' => $current['slug']]) : $this->publishedGalleryPreviewUrl(),
                'preserveSuffix' => (bool) ($current['can_preview'] ?? false),
            ];
        }
        if ($hadSnapshot && ! session()->has('gallery.stage.preview.'.$this->getId())) {
            $routeChanges[] = ['from' => $draftUrl, 'to' => $this->publishedGalleryPreviewUrl()];
        }
        $this->dispatch('admin-live-preview-updated', routeChanges: $routeChanges);
    }

    private function refreshGalleryMetrics(): void
    {
        $this->metrics = $this->galleryMetrics();
    }

    /** @return list<array{label:string,value:string,description:string}> */
    private function galleryMetrics(): array
    {
        $analytics = $this->analytics ?? [];
        $rowsState = (string) ($analytics['artworks']['state'] ?? 'unavailable');
        /** @var list<array<string, mixed>> $rows */
        $rows = [];
        $rawRows = $analytics['artworks']['rows'] ?? [];
        if (is_array($rawRows)) {
            foreach ($rawRows as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
        }
        $opens = $rowsState === 'unavailable' ? null : array_sum(array_map(static fn (array $row): int => (int) ($row['viewer_opens'] ?? 0), $rows));
        $attentionSeconds = $rowsState === 'unavailable' ? null : array_sum(array_map(static fn (array $row): float => (float) ($row['attention_seconds'] ?? 0), $rows));

        return [
            ['label' => 'Artworks', 'value' => RegionalFormats::adminNumber($this->unfilteredArtworkCount), 'description' => 'In this Gallery'],
            ['label' => 'Published', 'value' => RegionalFormats::adminNumber($this->publishedCount), 'description' => 'Working state, commit to go live'],
            ['label' => 'Visits', 'value' => RegionalFormats::adminMetric(ArtistReportingService::availableMetricValue($analytics['page']['visits'] ?? null)), 'description' => 'Gallery, 30d'],
            ['label' => 'Views', 'value' => RegionalFormats::adminMetric(ArtistReportingService::availableMetricValue($analytics['page']['views'] ?? null)), 'description' => 'Gallery, 30d'],
            ['label' => 'Artwork opens', 'value' => $opens === null ? '—' : RegionalFormats::adminNumber($opens), 'description' => 'Viewer opens, 30d'],
            ['label' => 'Attention', 'value' => $attentionSeconds === null ? '—' : $this->formatSeconds($attentionSeconds), 'description' => 'Tracked artwork time, 30d'],
        ];
    }

    private function formatSeconds(float $seconds): string
    {
        $seconds = max(0, (int) round($seconds));
        if ($seconds < 60) {
            return $seconds.'s';
        }
        if ($seconds < 3600) {
            return intdiv($seconds, 60).'m '.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).'s';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours.'h '.str_pad((string) $minutes, 2, '0', STR_PAD_LEFT).'m';
    }
}
