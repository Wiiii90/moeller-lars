<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Analytics\ArtistReportingService;
use App\Domain\Artwork\ArtworkDate;
use App\Domain\Artwork\ArtworkPublicationService;
use App\Domain\Artwork\GalleryPresentation;
use App\Domain\Artwork\PublicArtworkQuery;
use App\Domain\Content\RegionalFormats;
use App\Domain\Media\MediaPreviewVariant;
use App\Domain\Media\MediaTypePolicy;
use App\Domain\Publication\CommittedRead;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\ArtworkMedia;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

use App\Domain\Analytics\ArtistReportingService;
use App\Domain\Artwork\ArtworkDate;
use App\Domain\Artwork\GalleryPresentation;
use App\Domain\Artwork\ArtworkPublicationService;
use App\Domain\Artwork\PublicArtworkQuery;
use App\Domain\Publication\CommittedRead;
use App\Domain\Media\MediaPreviewVariant;
use App\Domain\Media\MediaTypePolicy;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\ArtworkMedia;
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
                'artworkMedia' => static fn ($query) => $query->where('role', 'primary')->orderBy('position'),
                'artworkMedia.mediaAsset.variants',
            ]), $gallery)
            ->get();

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

        $this->artworkDataset = $records->values()->map(function (Artwork $artwork, int $index) use ($galleryPublished, $artworkPagesEnabled, $count, $committedSlugs): array {
            /** @var EloquentCollection<int, ArtworkMedia> $primaries */
            $primaries = $artwork->getRelation('artworkMedia')->where('role', 'primary')->values();
            /** @var ArtworkMedia|null $primary */
            $primary = $primaries->count() === 1 ? $primaries->first() : null;
            /** @var MediaAsset|null $primaryAsset */
            $primaryAsset = $primary?->getRelationValue('mediaAsset');
            /** @var MediaVariant|null $thumbnail */
            $thumbnail = $primaryAsset instanceof MediaAsset
                ? MediaPreviewVariant::preview($primaryAsset)
                : null;
            $mime = $primaryAsset instanceof MediaAsset ? (string) $primaryAsset->getAttribute('mime_type') : '';
            $kind = MediaTypePolicy::isVideo($mime) ? 'video' : (MediaTypePolicy::isImage($mime) ? 'image' : 'none');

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
                'readiness_label' => $this->readinessLabel($artwork, $galleryPublished, $primaries->count(), $primaryAsset, $primary),
                'is_ready' => $this->isReadyToPublish($artwork, $galleryPublished, $primaries->count(), $primaryAsset, $primary),
                // The public Preview route accepts viable Working drafts too.
                // Never auto-focus an incomplete page that would return 404.
                'can_preview' => $artworkPagesEnabled
                    && $artwork->getAttribute('state') !== 'archived'
                    && filled($artwork->getAttribute('slug'))
                    && $primaries->count() === 1
                    && $primaryAsset instanceof MediaAsset
                    && app(ArtworkPublicationService::class)->mediaReady(
                        $primaryAsset, $primary?->getAttribute('alt_text_override'),
                    ),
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

        $currentIds = collect($this->artworkDataset)->pluck('id')->all();
        $this->selectedArtworkIds = array_values(array_filter(
            $this->selectedArtworkIds,
            static fn (int|string $id): bool => in_array((int) $id, $currentIds, true),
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
        );
    }

    private function projectArtworks(): void
    {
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

        $this->artworks = collect($this->artworkDataset)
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

        // Selection is scoped to cards the artist can currently see. A filter,
        // status change or mutation may remove cards from the visible set.
        $visibleIds = array_column($this->artworks, 'id');
        $this->selectedArtworkIds = array_values(array_filter(
            $this->selectedArtworkIds,
            static fn (int|string $id): bool => in_array((int) $id, $visibleIds, true),
        ));
    }

    private function refreshWorkspaceAfterMutation(): void
    {
        $this->loadGalleryDataset();
        $this->projectArtworks();
        $this->refreshGalleryMetrics();
        // The canonical Preview owner refreshes without remounting controls.
        // Pass the current route because an editorial update can change an
        // Artwork slug while retaining the selected Artwork identity.
        $this->syncGalleryPreviewFocus(forceRefresh: true);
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
            ['label' => 'Visits', 'value' => $this->metricValue($analytics['page']['visits'] ?? null), 'description' => 'Gallery, 30d'],
            ['label' => 'Views', 'value' => $this->metricValue($analytics['page']['views'] ?? null), 'description' => 'Gallery, 30d'],
            ['label' => 'Artwork opens', 'value' => $opens === null ? '—' : RegionalFormats::adminNumber($opens), 'description' => 'Viewer opens, 30d'],
            ['label' => 'Attention', 'value' => $attentionSeconds === null ? '—' : $this->formatSeconds($attentionSeconds), 'description' => 'Tracked artwork time, 30d'],
        ];
    }

    private function metricValue(mixed $metric): string
    {
        if (! is_array($metric) || ($metric['state'] ?? null) !== 'available' || ! is_numeric($metric['value'] ?? null)) {
            return '—';
        }

        return RegionalFormats::adminNumber((float) $metric['value'], ((float) $metric['value']) === floor((float) $metric['value']) ? 0 : 1);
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

    private function isReadyToPublish(Artwork $artwork, bool $galleryPublished, int $primaryCount, ?MediaAsset $primaryAsset, ?ArtworkMedia $primary): bool
    {
        return filled($artwork->getAttribute('title'))
            && filled($artwork->getAttribute('slug'))
            && $primaryCount === 1
            && $primaryAsset instanceof MediaAsset
            && app(ArtworkPublicationService::class)->mediaReady($primaryAsset, $primary?->getAttribute('alt_text_override'))
            && $galleryPublished;
    }

    private function readinessLabel(Artwork $artwork, bool $galleryPublished, int $primaryCount, ?MediaAsset $primaryAsset, ?ArtworkMedia $primary): string
    {
        if (! filled($artwork->getAttribute('title')) || ! filled($artwork->getAttribute('slug'))) {
            return 'Missing title or URL';
        }
        if ($primaryCount !== 1) {
            return $primaryCount === 0 ? 'Primary media required' : 'Primary media is ambiguous';
        }
        if (! $primaryAsset || $primaryAsset->getAttribute('state') !== 'available') {
            return 'Primary media unavailable';
        }

        $mime = (string) $primaryAsset->getAttribute('mime_type');
        if (! MediaTypePolicy::isImage($mime) && ! MediaTypePolicy::isVideo($mime)) {
            return 'Primary media must be image or video';
        }
        if (! filled($primary?->getAttribute('alt_text_override')) && ! filled($primaryAsset->getAttribute('alt_text'))) {
            return 'ALT text required';
        }
        if (MediaTypePolicy::isImage($mime) && MediaPreviewVariant::imageThumbnail($primaryAsset) === null) {
            return 'Thumbnail processing required';
        }
        if (MediaTypePolicy::isVideo($mime) && MediaPreviewVariant::videoPoster($primaryAsset) === null) {
            return 'Video poster processing required';
        }
        if (! $galleryPublished) {
            return 'Gallery must be published';
        }

        return 'Ready';
    }
}
