<?php

namespace App\Http\Responses;

use App\Domain\Artwork\GalleryPresentation;
use App\Domain\Media\PublicMedia;
use App\Models\ArtworkCategory;
use App\Models\SiteSection;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/** The same Gallery cards, layout and chunk transport for Public and private previews. */
final class GalleryIndexResponse
{
    public function __construct(private readonly PublicMedia $media) {}

    public function render(SiteSection $section, ArtworkCategory $categoryRecord, array $batch, int $page, ?int $stagedArtworkId = null): View|JsonResponse
    {
        $isChunk = request()->header('X-Gallery-Chunk') === '1';
        $presentation = [
            'category' => $categoryRecord,
            'section' => $section,
            'artworks' => $batch['artworks'],
            'outline' => $batch['outline'],
            'hasMore' => $batch['hasMore'],
            'page' => $page,
            'media' => $this->media,
            'stagedArtworkId' => $stagedArtworkId,
            'galleryOffsets' => GalleryPresentation::indexCardOffsets($batch['outline'], $categoryRecord),
            'galleryGaps' => GalleryPresentation::indexCardGapSteps($batch['outline'], $categoryRecord),
        ];

        if ($isChunk) {
            // Reuse precisely the same Artwork cards and nonce-protected
            // component styles as the full Gallery. Read the stack inside
            // the render callback, before Laravel flushes the view state.
            // The browser attaches these styles using the document's nonce.
            $styles = '';
            /** @var \Illuminate\View\View $batchView */
            $batchView = view('pages.artworks.partials.batch', $presentation);
            $html = $batchView->render(function () use (&$styles): void {
                $styles = app('view')->yieldPushContent('public-component-styles');
            });

            return response()->json([
                'html' => $html,
                'styles' => $styles,
                'nextPage' => $batch['hasMore'] ? $page + 1 : null,
            ])->header('Cache-Control', 'private, no-store');
        }

        return view('pages.artworks.index', $presentation);
    }
}
