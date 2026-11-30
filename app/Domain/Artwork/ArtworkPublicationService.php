<?php

namespace App\Domain\Artwork;

use App\Domain\Admin\AdminAuditService;
use App\Domain\Media\MediaPreviewVariant;
use App\Domain\Media\MediaTypePolicy;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\CustomPageModule;
use App\Models\ArtworkMedia;
use App\Models\MediaAsset;
use App\Models\SiteSection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ArtworkPublicationService
{
    public function __construct(private readonly AdminAuditService $audit) {}

    public function publish(Artwork $artwork): Artwork
    {
        $actor = $this->audit->requireActor();
        /** @var Artwork $fresh */
        $fresh = Artwork::query()
            ->with(['category.siteSection', 'artworkMedia.mediaAsset.variants'])
            ->findOrFail($artwork->getKey());
        if (! $this->isPublishable($fresh)) {
            throw ValidationException::withMessages(['state' => 'This artwork is not ready to publish.']);
        }

        $wasPublished = $fresh->getAttribute('state') === 'published';
        DB::transaction(function () use ($fresh, $actor, $wasPublished): void {
            $fresh->forceFill([
                'state' => 'published',
                'published_at' => $fresh->getAttribute('published_at') ?? now(),
            ])->save();

            if (! $wasPublished) {
                $this->audit->record($actor, 'artwork.published', 'artwork', $fresh->getKey());
            }
        });

        return $fresh->fresh(['category', 'artworkMedia.mediaAsset.variants']);
    }

    /**
     * Submit-time auto-publication follows the canonical readiness gate.
     * Creating or uploading media never publishes an unfinished Artwork;
     * callers must own their transaction around creation and attachment.
     */
    public function publishSubmittedIfReady(Artwork $artwork, bool $autoPublish): bool
    {
        if (! $autoPublish || ! $this->canPublish($artwork)) {
            return false;
        }

        $this->publish($artwork);

        return true;
    }

    /** Auto-publish is opportunistic. An unfinished Artwork remains a draft. */
    public function canPublish(Artwork $artwork): bool
    {
        /** @var Artwork $fresh */
        $fresh = Artwork::query()
            ->with(['category.siteSection', 'artworkMedia.mediaAsset.variants'])
            ->findOrFail($artwork->getKey());

        return $this->isPublishable($fresh);
    }

    private function isPublishable(Artwork $artwork): bool
    {
        /** @var ArtworkCategory|null $category */
        $category = $artwork->getRelationValue('category');
        /** @var SiteSection|null $section */
        $section = $category?->getRelationValue('siteSection');

        return $this->readiness(
            $artwork,
            ($section instanceof SiteSection && $section->getAttribute('state') === 'published')
                || ($category instanceof ArtworkCategory
                    && CustomPageModule::query()->where('artwork_category_id', $category->getKey())
                        ->where('type', 'gallery')->exists()),
        )['publication_problem'] === null;
    }

    /**
     * Evaluate the already-loaded primary usage once for both the Gallery
     * projection and the actual publication gate. Media eligibility is
     * independent of the Gallery's publication state (Working previews).
     *
     * @return array{asset:?MediaAsset,media_problem:?string,publication_problem:?string}
     */
    public function readiness(Artwork $artwork, bool $galleryPublished): array
    {
        /** @var Collection<int, ArtworkMedia> $primaries */
        $primaries = $artwork->getRelation('artworkMedia')->where('role', 'primary')->values();
        /** @var ArtworkMedia|null $primary */
        $primary = $primaries->count() === 1 ? $primaries->first() : null;
        /** @var MediaAsset|null $asset */
        $asset = $primary?->getRelationValue('mediaAsset');
        $mediaProblem = match (true) {
            $primaries->isEmpty() => 'Primary media required',
            $primaries->count() !== 1 => 'Primary media is ambiguous',
            ! $asset instanceof MediaAsset => 'Primary media unavailable',
            default => $this->mediaReadinessProblem($asset, $primary?->getAttribute('alt_text_override')),
        };

        $publicationProblem = match (true) {
            ! filled($artwork->getAttribute('title')) || ! filled($artwork->getAttribute('slug')) => 'Missing title or URL',
            $mediaProblem !== null => $mediaProblem,
            ! $galleryPublished => 'Gallery must be published',
            default => null,
        };

        return [
            'asset' => $asset,
            'media_problem' => $mediaProblem,
            'publication_problem' => $publicationProblem,
        ];
    }

    public function unpublish(Artwork $artwork): Artwork
    {
        $actor = $this->audit->requireActor();
        /** @var Artwork $fresh */
        $fresh = Artwork::query()->findOrFail($artwork->getKey());
        $wasPublished = $fresh->getAttribute('state') === 'published';

        DB::transaction(function () use ($fresh, $actor, $wasPublished): void {
            $fresh->forceFill(['state' => 'draft'])->save();
            if ($wasPublished) {
                $this->audit->record($actor, 'artwork.unpublished', 'artwork', $fresh->getKey());
            }
        });

        return $fresh->fresh(['category', 'artworkMedia.mediaAsset.variants']);
    }

    public function mediaReadinessProblem(MediaAsset $asset, ?string $altOverride): ?string
    {
        if ($asset->getAttribute('state') !== 'available') {
            return 'Primary media unavailable';
        }

        $mime = (string) $asset->getAttribute('mime_type');
        if (! in_array($mime, MediaTypePolicy::VISUAL_MIME_TYPES, true)) {
            return 'Primary media must be image or video';
        }
        if (blank($altOverride) && blank($asset->getAttribute('alt_text'))) {
            return 'ALT text required';
        }
        if (MediaTypePolicy::isVideo($mime)) {
            return MediaPreviewVariant::videoPoster($asset) === null ? 'Video poster processing required' : null;
        }

        return MediaPreviewVariant::imageThumbnail($asset) === null ? 'Thumbnail processing required' : null;
    }
}
