<?php

namespace App\Domain\Content;

use App\Domain\Artwork\GalleryPresentation;
use App\Domain\Artwork\PublicArtworkQuery;
use App\Domain\Media\PublicMedia;
use App\Models\BlogPost;
use App\Models\CustomPageSetting;
use App\Models\Exhibition;
use App\Models\SiteSection;
use App\Routing\SiteNodeRoute;
use Illuminate\Validation\ValidationException;

/** Embedded complete templates render the canonical child Page's native
 * content. No source selector, copied configuration or table-local editor.
 */
final class CustomPageEmbeddedContent
{
    public function __construct(
        private readonly PublicArtworkQuery $artworks,
        private readonly PublicMedia $media,
        private readonly SitePreviewContext $preview,
        private readonly SiteNodeRoute $routes,
        private readonly GalleryHeroPresentationResolver $heroPresentation,
    ) {}

    /** @param array<string,mixed> $block */
    public function assertValid(array $block, bool $public, ?CustomPageSetting $owner = null): ?SiteSection
    {
        if (! in_array($block['type'] ?? null, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
            throw ValidationException::withMessages(['type' => 'Unsupported complete Page component.']);
        }
        if (! $owner instanceof CustomPageSetting) {
            throw ValidationException::withMessages(['page_id' => 'The owning Custom Page is required.']);
        }
        // A stored obsolete reference is allowed during editorial cleanup,
        // never as publicly visible content or a new broken component.
        $required = $public || ! $owner->canRetainUnavailableComponent($block);
        $page = app(CustomPageComponentPageService::class)->resolve($owner, $block, required: $required);
        if ($public && ($page === null || (string) $page->getAttribute('state') !== 'published')) {
            throw ValidationException::withMessages([
                'page_id' => 'Publish the component and its child Page before making this content public.',
            ]);
        }

        return $page;
    }

    /** @param array<string,mixed> $block
     * @return array<string,mixed>|null
     */
    public function presentation(array $block, CustomPageSetting $owner): ?array
    {
        try {
            $page = $this->assertValid($block, true, $owner);
        } catch (ValidationException) {
            // Unpublished or unfinished components have no Public rendering.
            return null;
        }
        // Public validation requires an existing published child. Reuse
        // that resolved record rather than querying the same identity again.
        if ($page === null) {
            return null;
        }
        $type = (string) ($block['type'] ?? '');

        if ($type === 'gallery') {
            $category = $page->artworkCategory()->first();
            if ($category === null) {
                return null;
            }
            $batch = $this->artworks->categoryBatch((string) $category->getAttribute('slug'), $page);
            $url = $this->routes->url($page);

            return [
                'type' => $type, 'category' => $category, 'section' => $page,
                'artworks' => $batch['artworks'], 'outline' => $batch['outline'],
                'hasMore' => $batch['hasMore'], 'page' => 1,
                'galleryOffsets' => GalleryPresentation::indexCardOffsets($batch['outline'], $category),
                'galleryGaps' => GalleryPresentation::indexCardGapSteps($batch['outline'], $category),
                'galleryUrl' => $url === null ? null : $this->preview->url($url),
                'media' => $this->media,
            ];
        }

        if ($type === 'hero_artworks') {
            return [
                'type' => $type,
                ...$this->heroPresentation->presentation($page),
            ];
        }

        if ($type === 'exhibitions') {
            return [
                'type' => $type, 'section' => $page,
                'exhibitions' => ExhibitionChronology::order(Exhibition::query()
                    ->where('site_section_id', $page->getKey())->where('state', 'published')
                    ->with(['mediaUsages.mediaAsset.variants', 'siteSection.journalSetting'])
                    ->get()),
            ];
        }

        if ($type === 'blog') {
            return [
                'type' => $type, 'section' => $page,
                'posts' => BlogPost::query()
                    ->where('site_section_id', $page->getKey())->publiclyVisible()
                    ->with('siteSection', 'mediaUsages.mediaAsset.variants')
                    ->orderBy('position')->orderBy('id')->get(),
            ];
        }

        return null;
    }

    /** @param list<array<string,mixed>> $blocks
     * @return array<int,array<string,mixed>>
     */
    public function presentations(array $blocks, ?int $editorDraftIndex = null, ?CustomPageSetting $owner = null): array
    {
        if (! $owner instanceof CustomPageSetting) {
            return [];
        }
        $resolved = [];
        $visit = function (array $nodes) use (&$visit, &$resolved, $editorDraftIndex, $owner): void {
            foreach ($nodes as $node) {
                if (! is_array($node) || ! CustomPageSetting::componentVisibleInPresentation($node, $editorDraftIndex)) {
                    continue;
                }
                if (($node['type'] ?? null) === 'layout') {
                    foreach ($node['areas'] ?? [] as $area) {
                        $visit($area['blocks'] ?? []);
                    }

                    continue;
                }
                if (! in_array($node['type'] ?? null, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
                    continue;
                }
                $presentation = $this->presentation($node, $owner);
                if ($presentation !== null) {
                    $resolved[(int) $node['_root_index']] = $presentation;
                }
            }
        };
        $visit(CustomPageSetting::layoutProjection($blocks));

        return $resolved;
    }
}
