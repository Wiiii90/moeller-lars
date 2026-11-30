<?php

namespace App\Domain\Content;

use App\Domain\Artwork\GalleryPresentation;
use App\Domain\Artwork\PublicArtworkQuery;
use App\Domain\Media\PublicMedia;
use App\Models\Artwork;
use App\Models\BlogPost;
use App\Models\CustomPageModule;
use App\Models\CustomPageSetting;
use App\Models\Exhibition;
use App\Models\GalleryHeroSetting;
use App\Models\SiteSection;
use Illuminate\Validation\ValidationException;

/** Embedded modules are page-local owners of canonical Artwork and Journal
 * records. No source SiteSection, copied renderer or second entry schema.
 */
final class CustomPageEmbeddedContent
{
    public function __construct(
        private readonly PublicArtworkQuery $artworks,
        private readonly PublicMedia $media,
        private readonly SitePreviewContext $preview,
        private readonly GalleryHeroPresentationResolver $heroPresentation,
        private readonly GalleryHeroResolver $heroResolver,
    ) {}

    /** @param array<string,mixed> $block */
    public function assertValid(array $block, bool $public, ?CustomPageSetting $owner = null): void
    {
        $type = (string) ($block['type'] ?? '');
        if (! in_array($type, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
            throw ValidationException::withMessages(['type' => 'Unsupported embedded component.']);
        }

        $id = $block['module_id'] ?? null;
        if ($id === null && ! $public) {
            return; // Unsaved New Stage draft; module is allocated on Submit.
        }
        if (! is_int($id) || $id < 1) {
            throw ValidationException::withMessages(['module_id' => 'Save the module component before publishing it.']);
        }

        $module = CustomPageModule::forBlock($block, $owner);
        if (! $module instanceof CustomPageModule) {
            throw ValidationException::withMessages(['module_id' => 'The module is missing or belongs to another page.']);
        }
        if ($type === 'gallery' && $module->artworkCategory === null) {
            throw ValidationException::withMessages(['module_id' => 'The embedded Gallery is missing its collection.']);
        }
    }

    /** @param array<string,mixed> $block
     * @return array<string,mixed>|null
     */
    public function presentation(array $block, ?CustomPageSetting $owner = null): ?array
    {
        $type = (string) ($block['type'] ?? '');
        $module = CustomPageModule::forBlock($block, $owner);
        if ($module === null) {
            return null;
        }

        $page = $owner?->siteSection ?? $module->customPageSetting->siteSection;
        if (! $page instanceof SiteSection) {
            return null;
        }

        if ($type === 'gallery') {
            $category = $module->artworkCategory;
            if ($category === null) {
                return null;
            }
            $batch = $this->artworks->moduleCategoryBatch($category);
            $galleryUrl = route('custom.module.gallery', [
                'section' => $page->isHome() ? 'home' : $page->getAttribute('slug'),
                'module' => $module->getKey(),
            ]);

            return [
                'type' => $type,
                'category' => $category,
                'section' => $page,
                'module' => $module,
                'artworks' => $batch['artworks'],
                'outline' => $batch['outline'],
                'hasMore' => $batch['hasMore'],
                'page' => 1,
                'galleryOffsets' => GalleryPresentation::indexCardOffsets($batch['outline'], $category),
                'galleryGaps' => GalleryPresentation::indexCardGapSteps($batch['outline'], $category),
                'galleryUrl' => $this->preview->url($galleryUrl),
                'media' => $this->media,
            ];
        }

        if ($type === 'hero_artworks') {
            return [
                'type' => $type,
                'module' => $module,
                ...$this->heroPresentation->presentationForModule($module),
            ];
        }

        if ($type === 'exhibitions') {
            $query = Exhibition::query()->where('custom_page_module_id', $module->getKey())
                ->with('mediaUsages.mediaAsset.variants')
                ->orderBy('position')->orderBy('id');
            $this->preview->active()
                ? $query->where('state', '<>', 'archived')
                : $query->where('state', 'published');

            return [
                'type' => $type, 'module' => $module, 'section' => $page,
                'exhibitions' => $query->get(),
            ];
        }

        if ($type === 'blog') {
            $query = BlogPost::query()->where('custom_page_module_id', $module->getKey())
                ->with('mediaUsages.mediaAsset.variants')
                ->orderBy('position')->orderBy('id');
            $this->preview->active()
                ? $query->where('state', '<>', 'archived')
                : $query->publiclyVisible();

            return [
                'type' => $type, 'module' => $module, 'section' => $page,
                'posts' => $query->get(),
            ];
        }

        return null;
    }

    /** Actual native records listed beneath their owning component.
     * @return list<array{id:string,kind:string,title:string,state:string,record_id:int|null}>
     */
    public function hierarchyChildren(CustomPageModule $module): array
    {
        $type = (string) $module->getAttribute('type');
        if ($type === 'gallery') {
            $category = $module->artworkCategory;
            if ($category === null) {
                return [];
            }
            return GalleryPresentation::orderArtworks(
                Artwork::query()->where('artwork_category_id', $category->getKey()),
                $category,
            )->get(['id', 'title', 'state'])
                ->map(static fn (Artwork $artwork): array => [
                    'id' => 'artwork:'.$artwork->getKey(),
                    'record_id' => (int) $artwork->getKey(),
                    'kind' => 'Artwork',
                    'title' => (string) ($artwork->getAttribute('title') ?: 'Untitled artwork'),
                    'state' => ucfirst((string) $artwork->getAttribute('state')),
                ])->all();
        }

        if ($type === 'hero_artworks') {
            $settings = GalleryHeroSetting::forModule($module);
            $resolved = $this->heroResolver->resolve($settings);
            return $resolved['group']->map(static fn (GalleryHeroCandidate $candidate): array => [
                'id' => $candidate->key(),
                'record_id' => $candidate->artwork() instanceof Artwork
                    ? (int) $candidate->artwork()->getKey() : null,
                'kind' => $candidate->kind === 'artwork' ? 'Artwork' : 'Media',
                'title' => $candidate->title(),
                'state' => '',
            ])->all();
        }

        if ($type === 'exhibitions') {
            return Exhibition::query()->where('custom_page_module_id', $module->getKey())
                ->orderBy('position')->orderBy('id')->get(['id', 'title', 'state'])
                ->map(static fn (Exhibition $entry): array => [
                    'id' => 'exhibition:'.$entry->getKey(),
                    'record_id' => (int) $entry->getKey(),
                    'kind' => 'Exhibition',
                    'title' => (string) ($entry->getAttribute('title') ?: 'Untitled exhibition'),
                    'state' => ucfirst((string) $entry->getAttribute('state')),
                ])->all();
        }

        if ($type === 'blog') {
            return BlogPost::query()->where('custom_page_module_id', $module->getKey())
                ->orderBy('position')->orderBy('id')->get(['id', 'title', 'state'])
                ->map(static fn (BlogPost $entry): array => [
                    'id' => 'post:'.$entry->getKey(),
                    'record_id' => (int) $entry->getKey(),
                    'kind' => 'Post',
                    'title' => (string) ($entry->getAttribute('title') ?: 'Untitled post'),
                    'state' => ucfirst((string) $entry->getAttribute('state')),
                ])->all();
        }

        return [];
    }

    /** @param list<array<string,mixed>> $blocks
     * @return array<int,array<string,mixed>>
     */
    public function presentations(array $blocks, ?int $editorDraftIndex = null, ?CustomPageSetting $owner = null): array
    {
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
