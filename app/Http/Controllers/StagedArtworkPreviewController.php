<?php

namespace App\Http\Controllers;

use App\Domain\Artwork\ArtworkDate;
use App\Domain\Artwork\ArtworkDimensions;
use App\Domain\Artwork\ArtworkInformation;
use App\Domain\Artwork\GalleryPresentation;
use App\Domain\Artwork\PublicArtworkQuery;
use App\Domain\Artwork\PublicArtworkViewerItem;
use App\Domain\Content\SafeRichTextRenderer;
use App\Domain\Media\MediaAssetEditorialService;
use App\Domain\Media\MediaTypePolicy;
use App\Domain\Media\PublicMedia;
use App\Http\Responses\GalleryIndexResponse;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\ArtworkMedia;
use App\Models\MediaAsset;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final class StagedArtworkPreviewController extends Controller
{
    public function __construct(
        private readonly PublicMedia $media,
        private readonly SafeRichTextRenderer $richText,
    ) {}

    /**
     * Render the canonical Public Artwork or Gallery with an in-memory draft.
     * The private Livewire editor supplies this browser-session snapshot;
     * no Artwork or media relationship is persisted until Create Artwork.
     */
    public function show(int $gallery, string $token): View|JsonResponse
    {
        $snapshot = session()->get('gallery.stage.preview.'.$token);
        abort_unless(is_array($snapshot) && (int) ($snapshot['gallery_id'] ?? 0) === $gallery, 404);

        $category = ArtworkCategory::query()->findOrFail($gallery);
        if (isset($snapshot['artwork_id'])) {
            return $this->showSelectedArtwork($category, (int) $snapshot['artwork_id'], is_array($snapshot['form'] ?? null) ? $snapshot['form'] : []);
        }
        $asset = MediaAsset::query()->with('variants')
            ->whereKey((int) ($snapshot['media_asset_id'] ?? 0))
            ->where('state', 'available')->firstOrFail();
        $mime = (string) $asset->getAttribute('mime_type');
        abort_unless(MediaTypePolicy::isImage($mime) || MediaTypePolicy::isVideo($mime), 404);
        $data = is_array($snapshot['form'] ?? null) ? $snapshot['form'] : [];

        try {
            $date = ArtworkDate::normalize($data['artwork_date'] ?? null);
        } catch (ValidationException) {
            $date = ['year' => null, 'month' => null, 'day' => null];
        }
        try {
            $dimensions = ArtworkDimensions::compose(
                $data['dimension_height'] ?? null,
                $data['dimension_width'] ?? null,
                $data['dimension_depth'] ?? null,
                $data['dimension_unit'] ?? 'cm',
                null,
            );
        } catch (ValidationException) {
            $dimensions = null;
        }

        $title = trim((string) ($data['title'] ?? ''));
        $title = $title !== '' ? $title : (string) $asset->getAttribute('original_filename');
        if (blank($asset->getAttribute('alt_text'))) {
            $asset->setAttribute('alt_text', MediaAssetEditorialService::defaultAltTextFromFilename(
                (string) $asset->getAttribute('original_filename'),
            ));
        }

        $artwork = new Artwork;
        $artwork->forceFill([
            'id' => -((int) $asset->getKey()),
            'artwork_category_id' => $gallery,
            'slug' => 'staged-'.(int) $asset->getKey(),
            'title' => $title,
            // Stage has no Description editor. Rich Text form data may be
            // structured before validation and must not enter this string model.
            'description' => null,
            'medium' => filled($data['medium'] ?? null) ? trim((string) $data['medium']) : null,
            'dimensions' => $dimensions,
            'state' => 'draft',
            'analytics_key' => 'staged-'.(int) $asset->getKey(),
            ...$date,
        ]);
        $artwork->setRelation('category', $category);

        $usage = new ArtworkMedia;
        $usage->forceFill([
            'media_asset_id' => $asset->getKey(),
            'role' => 'primary',
            'position' => 1,
            'alt_text_override' => null,
        ]);
        $usage->setRelation('mediaAsset', $asset);
        $artwork->setRelation('artworkMedia', new Collection([$usage]));

        return $this->renderDraft($category, $artwork, $data);
    }

    /**
     * Preview an existing selected Artwork with its unsubmitted compact edits.
     * Its model and existing primary-media relation are changed in memory only.
     */
    private function showSelectedArtwork(ArtworkCategory $category, int $id, array $data): View|JsonResponse
    {
        $artwork = Artwork::query()
            ->whereKey($id)
            ->where('artwork_category_id', (int) $category->getKey())
            ->with(['category', 'artworkMedia' => static fn ($query) => $query->where('role', 'primary'), 'artworkMedia.mediaAsset.variants'])
            ->firstOrFail();
        $media = $artwork->getRelation('artworkMedia');
        abort_unless($media->count() === 1 && $media->first()->getRelationValue('mediaAsset') instanceof MediaAsset, 404);

        try {
            $date = ArtworkDate::normalize(array_key_exists('artwork_date', $data) ? $data['artwork_date'] : ArtworkDate::fromArtwork($artwork));
        } catch (ValidationException) {
            $date = ArtworkDate::normalize(ArtworkDate::fromArtwork($artwork));
        }
        $dimensions = $artwork->getAttribute('dimensions');
        $hasStructuredDimensions = filled($data['dimension_height'] ?? null)
            || filled($data['dimension_width'] ?? null)
            || filled($data['dimension_depth'] ?? null);
        if ($hasStructuredDimensions || blank($dimensions)) {
            try {
                $dimensions = ArtworkDimensions::compose(
                    $data['dimension_height'] ?? null,
                    $data['dimension_width'] ?? null,
                    $data['dimension_depth'] ?? null,
                    $data['dimension_unit'] ?? 'cm',
                    null,
                );
            } catch (ValidationException) {
                // Incomplete edits are not persisted; the last valid dimensions
                // remain visible until the artist finishes the input.
            }
        }

        $title = trim((string) ($data['title'] ?? $artwork->getAttribute('title')));
        $artwork->forceFill([
            ...$date,
            'title' => $title !== '' ? $title : (string) $artwork->getAttribute('title'),
            'medium' => array_key_exists('medium', $data)
                ? (filled($data['medium']) ? trim((string) $data['medium']) : null)
                : $artwork->getAttribute('medium'),
            'dimensions' => $dimensions,
        ]);
        if (array_key_exists('info_enabled', $data)) {
            try {
                $artwork->setAttribute(
                    'artwork_information_override',
                    ArtworkInformation::individualFromForm($data, $category, $artwork),
                );
            } catch (ValidationException) {
                // Keep the saved effective information while editing an
                // incomplete override instead of leaking a validation page.
            }
        }
        $artwork->setRelation('category', $category);

        return $this->renderDraft($category, $artwork, $data);
    }

    private function renderDraft(ArtworkCategory $category, Artwork $artwork, array $data): View|JsonResponse
    {
        if (GalleryPresentation::artworkPagesEnabled($category)) {
            return view('pages.artworks.show', [
                'artwork' => $artwork,
                'media' => $this->media,
                'richText' => $this->richText,
                'viewerArtworks' => new Collection([$artwork]),
                'stagedPreview' => true,
            ]);
        }

        $section = $category->siteSection()->firstOrFail();
        $manifest = request()->query('gallery_viewer') === '1'
            && request()->header('X-Gallery-Viewer') === '1';
        $requestedPage = request()->query('gallery_page', '1');
        abort_unless(is_scalar($requestedPage)
            && preg_match('/^[1-9][0-9]{0,4}$/', (string) $requestedPage) === 1, 404);
        $batch = app(PublicArtworkQuery::class)->stagedCategoryBatch(
            $category, $artwork, $data, (int) $requestedPage,
            request()->header('X-Gallery-Chunk') === '1', $manifest,
        );
        if ($manifest) {
            $viewer = app(PublicArtworkViewerItem::class);

            return response()->json(['items' => $batch['artworks']
                ->map(fn (Artwork $item): array => $viewer->forArtwork($item, $this->media))
                ->values()->all()])->header('Cache-Control', 'private, no-store');
        }

        return app(GalleryIndexResponse::class)->render(
            $section, $category, $batch, $batch['page'], (int) $artwork->getKey(),
        );
    }
}
