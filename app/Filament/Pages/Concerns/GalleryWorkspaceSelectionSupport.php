<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Artwork\GalleryEditorialService;
use App\Domain\Artwork\GalleryPresentation;
use App\Domain\Content\SitePreviewContext;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\SiteSection;
use App\Routing\SiteNodeRoute;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Validation\ValidationException;

trait GalleryWorkspaceSelectionSupport
{
    /** @var array<int, Artwork> */
    private array $actionArtworkCache = [];

    private function actionArtwork(array $arguments): Artwork
    {
        $id = $arguments['artwork'] ?? null;
        abort_unless(is_numeric($id), 404);

        $artworkId = (int) $id;
        if (isset($this->actionArtworkCache[$artworkId])) {
            return $this->actionArtworkCache[$artworkId];
        }

        /** @var Artwork|null $artwork */
        $artwork = Artwork::query()
            ->whereKey($artworkId)
            ->where('artwork_category_id', (int) $this->galleryContext['id'])
            ->first();
        abort_unless($artwork instanceof Artwork, 404);

        return $this->actionArtworkCache[$artworkId] = $artwork;
    }

    /** @return EloquentCollection<int, Artwork> */
    private function selectedArtworks(): EloquentCollection
    {
        $ids = array_keys($this->selectedArtworkIdSet());
        $visibleIds = array_column($this->visibleArtworks(), 'id');
        if (array_diff($ids, $visibleIds) !== []) {
            throw ValidationException::withMessages([
                'artworks' => 'The selection includes hidden artworks. Review the current results and select again.',
            ]);
        }
        if ($ids === []) {
            throw ValidationException::withMessages(['artworks' => 'Select at least one artwork.']);
        }

        /** @var EloquentCollection<int, Artwork> $artworks */
        $artworks = Artwork::query()
            ->where('artwork_category_id', (int) $this->galleryContext['id'])
            ->whereIn('id', $ids)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        if ($artworks->count() !== count($ids)) {
            throw ValidationException::withMessages(['artworks' => 'The selection changed. Review it and try again.']);
        }

        return $artworks;
    }

    /** @return array<int, true> */
    private function selectedArtworkIdSet(): array
    {
        $ids = collect($this->selectedArtworkIds)
            ->map(static fn (int|string $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        return array_fill_keys($ids, true);
    }

    /** @return list<int> */
    private function orderedArtworkIds(): array
    {
        $gallery = ArtworkCategory::query()->findOrFail((int) $this->galleryContext['id']);

        return GalleryPresentation::orderArtworks(Artwork::query()
            ->where('artwork_category_id', (int) $this->galleryContext['id']), $gallery)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    /** @param list<int> $orderedIds */
    private function saveArtworkOrder(array $orderedIds): void
    {
        /** @var ArtworkCategory $gallery */
        $gallery = ArtworkCategory::query()->findOrFail((int) $this->galleryContext['id']);
        app(GalleryEditorialService::class)->reorderArtworks($gallery, $orderedIds);
        $this->loadGallery((int) $gallery->getKey());
    }

    private function clearSelection(): void
    {
        // Bulk mutations reconcile once with the refreshed dataset.
        $this->selectedArtworkIds = [];
    }

    private function loadGallery(int $galleryId): void
    {
        /** @var ArtworkCategory $gallery */
        $gallery = ArtworkCategory::query()->findOrFail($galleryId);
        /** @var SiteSection $section */
        $section = $gallery->siteSection()->firstOrFail();

        $this->galleryContext = [
            'id' => (int) $gallery->getKey(),
            'section_id' => (int) $section->getKey(),
            'name' => (string) $gallery->getAttribute('name'),
            'slug' => (string) $gallery->getAttribute('slug'),
            'state' => (string) $section->getAttribute('state'),
            'sort_mode' => GalleryPresentation::sortMode($gallery),
            'artwork_pages_enabled' => GalleryPresentation::artworkPagesEnabled($gallery),
            'show_artwork_information' => GalleryPresentation::showArtworkInformation($gallery),
            'caption_layout' => GalleryPresentation::captionLayout($gallery),
            'path' => app(SiteNodeRoute::class)->path($section) ?? '/',
            'preview_url' => app(SitePreviewContext::class)->previewUrlFor($section),
            'public_url' => $section->getAttribute('state') === 'published'
                ? app(SiteNodeRoute::class)->url($section)
                : null,
        ];
    }

    private function loadMoveTargets(): void
    {
        /** @var EloquentCollection<int, ArtworkCategory> $galleries */
        $galleries = ArtworkCategory::query()
            ->where('id', '<>', (int) $this->galleryContext['id'])
            ->whereHas('siteSection')
            ->with('siteSection')
            ->orderBy('name')
            ->get();

        $this->moveTargets = $galleries->map(static function (ArtworkCategory $gallery): array {
            /** @var SiteSection|null $section */
            $section = $gallery->getRelationValue('siteSection');

            return [
                'id' => (int) $gallery->getKey(),
                'name' => (string) $gallery->getAttribute('name'),
                'state' => (string) ($section?->getAttribute('state') ?? 'hidden'),
            ];
        })->values()->all();
    }
}
