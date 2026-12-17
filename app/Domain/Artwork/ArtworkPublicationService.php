<?php

namespace App\Domain\Artwork;

use App\Domain\Admin\AdminAuditService;
use App\Domain\Media\MediaPreviewVariant;
use App\Domain\Media\MediaTypePolicy;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\ArtworkMedia;
use App\Models\CustomPageModule;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use App\Models\SiteSection;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ArtworkPublicationService
{
    public function __construct(private readonly AdminAuditService $audit) {}

    public function publish(Artwork $artwork): Artwork
    {
        $actor = $this->audit->requireActor();
        $fresh = $this->loadForPublication($artwork);
        if (! $this->isPublishable($fresh)) {
            throw ValidationException::withMessages(['state' => 'This artwork is not ready to publish.']);
        }

        return $this->persistPublished($fresh, $actor);
    }

    private function persistPublished(Artwork $fresh, User $actor): Artwork
    {
        $wasPublished = $fresh->getAttribute('state') === 'published';
        if ($wasPublished && $fresh->getAttribute('published_at') !== null) {
            return $fresh;
        }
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
        if (! $autoPublish) {
            return false;
        }
        $fresh = $this->loadForPublication($artwork);
        if (! $this->isPublishable($fresh)) {
            return false;
        }

        $this->persistPublished($fresh, $this->audit->requireActor());

        return true;
    }

    /** Auto-publish is opportunistic. An unfinished Artwork remains a draft. */
    public function canPublish(Artwork $artwork): bool
    {
        return $this->isPublishable($this->loadForPublication($artwork));
    }

    private function loadForPublication(Artwork $artwork): Artwork
    {
        return Artwork::query()
            ->with(['category.siteSection', 'artworkMedia.mediaAsset.variants'])
            ->findOrFail($artwork->getKey());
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
     * The Gallery may also need a thumbnail for an otherwise unready
     * Artwork (for example one missing alternative text).
     *
     * @return array{asset:?MediaAsset,preview:?MediaVariant,media_problem:?string,publication_problem:?string}
     */
    public function readiness(Artwork $artwork, bool $galleryPublished, bool $includePreview = false): array
    {
        /** @var Collection<int, ArtworkMedia> $primaries */
        $primaries = $artwork->getRelation('artworkMedia')->where('role', 'primary')->values();
        /** @var ArtworkMedia|null $primary */
        $primary = $primaries->count() === 1 ? $primaries->first() : null;
        /** @var MediaAsset|null $asset */
        $asset = $primary?->getRelationValue('mediaAsset');
        $media = match (true) {
            $primaries->isEmpty() => ['problem' => 'Primary media required', 'preview' => null],
            $primaries->count() !== 1 => ['problem' => 'Primary media is ambiguous', 'preview' => null],
            ! $asset instanceof MediaAsset => ['problem' => 'Primary media unavailable', 'preview' => null],
            default => $this->mediaReadiness($asset, $primary?->getAttribute('alt_text_override'), $includePreview),
        };
        $mediaProblem = $media['problem'];

        $publicationProblem = match (true) {
            ! filled($artwork->getAttribute('title')) || ! filled($artwork->getAttribute('slug')) => 'Missing title or URL',
            $mediaProblem !== null => $mediaProblem,
            ! $galleryPublished => 'Gallery must be published',
            default => null,
        };

        return [
            'asset' => $asset,
            'preview' => $media['preview'],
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
        return $this->mediaReadiness($asset, $altOverride)['problem'];
    }

    /** @return array{problem:?string,preview:?MediaVariant} */
    private function mediaReadiness(MediaAsset $asset, ?string $altOverride, bool $includePreview = false): array
    {
        if ($asset->getAttribute('state') !== 'available') {
            return ['problem' => 'Primary media unavailable', 'preview' => null];
        }

        $mime = (string) $asset->getAttribute('mime_type');
        if (! in_array($mime, MediaTypePolicy::VISUAL_MIME_TYPES, true)) {
            return ['problem' => 'Primary media must be image or video', 'preview' => null];
        }
        $missingAlt = blank($altOverride) && blank($asset->getAttribute('alt_text'));
        if ($missingAlt && ! $includePreview) {
            return ['problem' => 'ALT text required', 'preview' => null];
        }

        $preview = MediaPreviewVariant::preview($asset);
        $problem = match (true) {
            $missingAlt => 'ALT text required',
            $preview instanceof MediaVariant => null,
            MediaTypePolicy::isVideo($mime) => 'Video poster processing required',
            default => 'Thumbnail processing required',
        };

        return ['problem' => $problem, 'preview' => $preview];
    }
}
