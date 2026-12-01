<?php

namespace App\Filament\Support;

use App\Domain\Content\GalleryTemplate;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\JournalEntryMediaService;
use App\Domain\Content\RichTextMediaReference;
use App\Domain\Content\SiteSectionType;
use App\Domain\Media\MediaReferenceQuery;
use App\Domain\Media\MediaTypePolicy;
use App\Filament\Pages\General;
use App\Models\ArtworkCategory;
use App\Models\BlogPost;
use App\Models\CustomPageSetting;
use App\Models\Exhibition;
use App\Models\GalleryHeroSetting;
use App\Models\JournalEntryMedia;
use App\Models\MediaAsset;
use App\Models\SiteSection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\Pivot;

final class MediaReferenceCatalog
{
    /** @var EloquentCollection<int, SiteSection>|null */
    private ?EloquentCollection $nodes = null;

    /** @var array<int, list<array<string,mixed>>>|null */
    private ?array $contentReferenceRowsByMediaId = null;

    public function __construct(
        private readonly SiteNodePresentation $presentation,
        private readonly MediaReferenceQuery $referenceQuery,
        private readonly JournalEntryMediaService $journalMedia,
    ) {}

    /** @return list<array{label:string,options:list<array{value:string,label:string}>}> */
    public function destinationGroups(): array
    {
        $groups = [
            SiteSectionType::Gallery->value => ['label' => 'Galleries', 'options' => []],
            SiteSectionType::Journal->value => ['label' => 'Journals', 'options' => []],
            SiteSectionType::CustomPage->value => ['label' => 'Custom pages', 'options' => []],
        ];
        $broad = [
            SiteSectionType::Gallery->value => 'Any Gallery',
            SiteSectionType::Journal->value => 'Any Journal',
            SiteSectionType::CustomPage->value => 'Any Custom Page',
        ];

        foreach ($this->nodes() as $node) {
            $type = $node->nodeType();
            if (isset($groups[$type->value])) {
                $groups[$type->value]['options'][] = [
                    'value' => 'node:'.$node->getKey(),
                    'label' => $this->nodeLabel($node),
                ];
            }
        }

        foreach ($groups as $type => &$group) {
            if ($group['options'] !== []) {
                array_unshift($group['options'], [
                    'value' => 'kind:'.$type,
                    'label' => $broad[$type],
                ]);
            }
        }
        unset($group);

        $groups['site'] = [
            'label' => 'Site',
            'options' => [
                ['value' => 'home', 'label' => 'Home'],
                ['value' => 'site-identity', 'label' => 'Site identity'],
            ],
        ];

        return array_values(array_filter(
            $groups,
            static fn (array $group): bool => $group['options'] !== [],
        ));
    }

    /** @param Builder<MediaAsset> $query */
    public function applyUsageFilter(Builder $query, string $usage): void
    {
        if ($usage === 'all') {
            return;
        }
        if ($usage === 'in-use') {
            $this->referenceQuery->apply($query, true);

            return;
        }
        if ($usage === 'unreferenced') {
            $this->referenceQuery->apply($query, false);

            return;
        }

        $this->applyDestinationFilter($query, $usage);
    }

    /** @param Builder<MediaAsset> $query */
    public function applyDestinationFilter(Builder $query, string $destination): void
    {
        if ($destination === 'all') {
            return;
        }
        if ($destination === 'site-identity') {
            $query->whereHas('siteIdentitySettings');

            return;
        }
        if ($destination === 'home') {
            $this->applyHomeDestination($query);

            return;
        }
        if (str_starts_with($destination, 'kind:')) {
            $type = SiteSectionType::tryFrom(substr($destination, 5));
            if ($type === null || ! in_array($type, [SiteSectionType::Gallery, SiteSectionType::Journal, SiteSectionType::CustomPage], true)) {
                $query->whereRaw('1 = 0');

                return;
            }
            $this->applyKindDestination($query, $type);

            return;
        }

        $node = $this->nodeForDestination($destination);
        if (! $node instanceof SiteSection) {
            $query->whereRaw('1 = 0');

            return;
        }

        match ($node->nodeType()) {
            SiteSectionType::Gallery => $this->applyGalleryDestination($query, [$node]),
            SiteSectionType::Journal => $this->applyJournalDestination($query, $node),
            SiteSectionType::CustomPage => $this->applyCustomPageDestination($query, $node),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** @return array{files:int,images:int,videos:int,audio:int,unreferenced:int,bytes:int} */
    public function libraryMetrics(): array
    {
        $available = MediaAsset::query()
            ->where('state', 'available')
            ->whereIn('mime_type', MediaTypePolicy::acceptedMimeTypes());
        $unreferenced = clone $available;
        $this->referenceQuery->apply($unreferenced, false);

        return [
            'files' => (clone $available)->count(),
            'images' => (clone $available)->whereIn('mime_type', MediaTypePolicy::IMAGE_MIME_TYPES)->count(),
            'videos' => (clone $available)->whereIn('mime_type', MediaTypePolicy::VIDEO_MIME_TYPES)->count(),
            'audio' => (clone $available)->whereIn('mime_type', MediaTypePolicy::AUDIO_MIME_TYPES)->count(),
            'unreferenced' => $unreferenced->count(),
            'bytes' => (int) (clone $available)->sum('byte_size'),
        ];
    }

    /** @param Builder<MediaAsset> $query */
    public function eagerLoad(Builder $query): void
    {
        $query->with([
            'variants',
            'artworks.category.siteSection',
            'journalEntryMedia.blogPost.siteSection',
            'journalEntryMedia.exhibition.siteSection',
            'siteIdentitySettings',
        ]);
    }

    public function loadAssetReferences(MediaAsset $asset): void
    {
        $asset->loadMissing([
            'artworks.category.siteSection',
            'journalEntryMedia.blogPost.siteSection',
            'journalEntryMedia.exhibition.siteSection',
            'siteIdentitySettings',
        ]);
    }

    /**
     * A deletion preview supplies its complete selected asset IDs. Normal
     * Storage listings omit them and do not compute deletion consequences.
     *
     * @param list<int>|null $deletingAssetIds
     * @return list<array<string,mixed>>
     */
    public function references(MediaAsset $asset, ?array $deletingAssetIds = null): array
    {
        $rows = [];
        $kind = MediaTypePolicy::kind((string) $asset->getAttribute('mime_type'));
        $noun = match ($kind) {
            'video' => 'video',
            'audio' => 'audio',
            default => 'image',
        };

        foreach ($asset->getRelation('artworks') as $artwork) {
            $category = $artwork->getRelationValue('category');
            $node = $category instanceof ArtworkCategory ? $category->getRelationValue('siteSection') : null;
            $gallery = $node instanceof SiteSection
                ? $this->nodeLabel($node)
                : trim((string) ($category?->getAttribute('name') ?? 'Gallery'));
            $pivot = $artwork->getRelationValue('pivot');
            $role = $pivot instanceof Pivot ? (string) $pivot->getAttribute('role') : 'additional';
            $rows[] = [
                'reference_key' => 'artwork:'.$artwork->getKey().':'.$role,
                'area' => 'galleries',
                'target_key' => 'gallery:'.$artwork->getAttribute('artwork_category_id'),
                'target_label' => $gallery !== '' ? $gallery : 'Gallery',
                'usage_filter' => $node instanceof SiteSection ? 'node:'.$node->getKey() : null,
                'type' => 'Gallery: '.$gallery,
                'label' => (string) $artwork->getAttribute('title').' — '.($role === 'primary' ? 'Primary ' : 'Additional ').$noun,
                'url' => $node instanceof SiteSection ? $this->presentation->workspaceUrl($node) : null,
                // Only primary Artwork references own an optional Artwork
                // deletion checkbox in the Storage confirmation.
                'artwork_id' => (int) $artwork->getKey(),
                'primary_artwork_id' => $role === 'primary' ? (int) $artwork->getKey() : null,
            ];
        }

        foreach ($asset->getRelation('journalEntryMedia') as $usage) {
            if (! $usage instanceof JournalEntryMedia) {
                continue;
            }

            $entry = $usage->entry();
            if ($entry === null) {
                continue;
            }

            $node = $entry->getRelationValue('siteSection');
            $template = $entry instanceof BlogPost ? 'Blog' : 'Exhibitions';
            $mediaRole = (string) $usage->getAttribute('role');
            $role = match ($mediaRole) {
                JournalEntryMedia::ROLE_COVER => 'Cover image',
                JournalEntryMedia::ROLE_GALLERY => 'Gallery image',
                default => 'Journal image',
            };
            $row = [
                ...$this->journalReferenceTarget($entry, $mediaRole),
                'type' => 'Journal: '.$template,
                'label' => (string) $entry->getAttribute('title').' — '.$role,
                'url' => $node instanceof SiteSection ? $this->presentation->workspaceUrl($node) : null,
            ];

            if ($deletingAssetIds !== null && $mediaRole === JournalEntryMedia::ROLE_GALLERY) {
                $fallback = $this->journalMedia->carouselFallbackAfterRemoving($entry, $deletingAssetIds);
                if ($fallback !== null) {
                    $row['impact'] = 'Carousel changes to Slideshow ('
                        .$fallback['before'].' → '.$fallback['after'].' gallery files) if the selected files are deleted.';
                }
            }
            $rows[] = $row;
        }

        foreach ($this->contentReferenceRowsByMediaId()[(int) $asset->getKey()] ?? [] as $row) {
            if ($deletingAssetIds !== null && isset($row['blog_post_id'])) {
                $post = BlogPost::query()->find((int) $row['blog_post_id']);
                $nextState = $post instanceof BlogPost
                    ? $this->journalMedia->blogRichTextStateAfterRemoving($post, $deletingAssetIds)
                    : null;
                if ($nextState === 'unpublished') {
                    $row['impact'] = 'This published Blog will be unpublished because its Rich Text becomes empty.';
                } elseif ($nextState === 'draft') {
                    $row['impact'] = 'This scheduled Blog will return to Draft because its Rich Text becomes empty.';
                }
            }
            $rows[] = $row;
        }

        if ($asset->getRelation('siteIdentitySettings')->isNotEmpty()) {
            $rows[] = [
                'reference_key' => 'site-identity:favicon',
                'area' => 'site-identity',
                'target_key' => 'site-identity',
                'target_label' => 'Site identity',
                'usage_filter' => 'site-identity',
                'type' => 'Site identity',
                'label' => 'Favicon',
                'url' => General::getUrl(),
            ];
        }

        $unique = [];
        foreach ($rows as $row) {
            // Distinct content identities must never collapse merely because
            // their displayed names or media roles happen to match.
            $unique[$row['reference_key']] = $row;
        }

        return array_values($unique);
    }

    /** @return EloquentCollection<int, SiteSection> */
    private function nodes(): EloquentCollection
    {
        if ($this->nodes instanceof EloquentCollection) {
            return $this->nodes;
        }

        /** @var EloquentCollection<int, SiteSection> $nodes */
        $nodes = SiteSection::query()
            ->with('customPageSetting')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        return $this->nodes = $nodes;
    }

    /** @return EloquentCollection<int, SiteSection> */
    private function customPageNodes(): EloquentCollection
    {
        return $this->nodes()
            ->filter(fn (SiteSection $node): bool => $node->nodeType() === SiteSectionType::CustomPage);
    }

    /** @return list<int> */
    private function heroMediaIds(SiteSection $node): array
    {
        if ($node->nodeType() !== SiteSectionType::Gallery
            || $node->galleryTemplate() !== GalleryTemplate::HeroArtworks) {
            return [];
        }
        /** @var GalleryHeroSetting|null $settings */
        $settings = GalleryHeroSetting::query()->where('site_section_id', $node->getKey())->first();

        return $settings instanceof GalleryHeroSetting
            ? $this->referenceQuery->galleryHeroMediaIds($settings)
            : [];
    }

    private function journalNodes(): EloquentCollection
    {
        return $this->nodes()
            ->filter(fn (SiteSection $node): bool => $node->nodeType() === SiteSectionType::Journal);
    }

    private function homeNode(): ?SiteSection
    {
        $node = $this->nodes()->first(
            fn (SiteSection $candidate): bool => $candidate->isHome(),
        );

        return $node instanceof SiteSection ? $node : null;
    }

    private function nodeForDestination(string $destination): ?SiteSection
    {
        if (preg_match('/^node:(\d+)$/', $destination, $matches) !== 1) {
            return null;
        }

        $node = $this->nodes()->first(
            fn (SiteSection $candidate): bool => (int) $candidate->getKey() === (int) $matches[1],
        );

        return $node instanceof SiteSection ? $node : null;
    }

    /** @param Builder<MediaAsset> $query */
    private function applyKindDestination(Builder $query, SiteSectionType $type): void
    {
        if ($type === SiteSectionType::Gallery) {
            $this->applyGalleryDestination(
                $query,
                $this->nodes()->filter(fn (SiteSection $node): bool => $node->nodeType() === SiteSectionType::Gallery),
            );

            return;
        }

        if ($type === SiteSectionType::Journal) {
            $ids = $this->referenceQuery->mediaIdsForJournalSections($this->journalNodes());
            $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn('media_assets.id', $ids);

            return;
        }

        if ($type === SiteSectionType::CustomPage) {
            $ids = [];
            foreach ($this->customPageNodes() as $node) {
                $settings = $node->getRelationValue('customPageSetting');
                if ($settings instanceof CustomPageSetting) {
                    $ids = array_merge($ids, $this->referenceQuery->mediaIdsForCustomPage($settings));
                }
            }
            $ids = array_values(array_unique($ids));
            $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn('media_assets.id', $ids);

            return;
        }

        $query->whereRaw('1 = 0');
    }

    /**
     * @param  Builder<MediaAsset>  $query
     * @param  iterable<SiteSection>  $nodes
     */
    private function applyGalleryDestination(Builder $query, iterable $nodes): void
    {
        $categoryIds = [];
        $heroIds = [];
        foreach ($nodes as $node) {
            $categoryId = $node->getAttribute('artwork_category_id');
            if (is_numeric($categoryId)) {
                $categoryIds[] = (int) $categoryId;
            }
            $heroIds = array_merge($heroIds, $this->heroMediaIds($node));
        }
        $categoryIds = array_values(array_unique($categoryIds));
        $heroIds = array_values(array_unique($heroIds));

        if ($categoryIds === [] && $heroIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $assets) use ($categoryIds, $heroIds): void {
            if ($categoryIds !== []) {
                $assets->whereHas('artworks', fn (Builder $artwork) => $artwork->whereIn('artwork_category_id', $categoryIds));
            }
            if ($heroIds !== []) {
                $categoryIds !== []
                    ? $assets->orWhereIn('media_assets.id', $heroIds)
                    : $assets->whereIn('media_assets.id', $heroIds);
            }
        });
    }

    /** @param Builder<MediaAsset> $query */
    private function applyJournalDestination(Builder $query, SiteSection $node): void
    {
        if (! in_array($node->journalTemplate(), [JournalTemplate::Blog, JournalTemplate::Exhibitions], true)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $ids = $this->referenceQuery->mediaIdsForJournalSection($node);
        $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn('media_assets.id', $ids);
    }

    /** @param Builder<MediaAsset> $query */
    private function applyCustomPageDestination(Builder $query, SiteSection $node): void
    {
        $settings = $node->getRelationValue('customPageSetting');
        if (! $settings instanceof CustomPageSetting) {
            $query->whereRaw('1 = 0');

            return;
        }

        $ids = $this->referenceQuery->mediaIdsForCustomPage($settings);
        $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn('media_assets.id', $ids);
    }

    /** @param Builder<MediaAsset> $query */
    private function applyHomeDestination(Builder $query): void
    {
        $home = $this->homeNode();
        if (! $home instanceof SiteSection) {
            $query->whereRaw('1 = 0');

            return;
        }

        match ($home->nodeType()) {
            SiteSectionType::Gallery => $this->applyGalleryDestination($query, [$home]),
            SiteSectionType::Journal => $this->applyJournalDestination($query, $home),
            SiteSectionType::CustomPage => $this->applyCustomPageDestination($query, $home),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** @return array<int, list<array<string,mixed>>> */
    private function contentReferenceRowsByMediaId(): array
    {
        if ($this->contentReferenceRowsByMediaId !== null) {
            return $this->contentReferenceRowsByMediaId;
        }

        $rows = [];

        foreach (BlogPost::query()->with('siteSection')->whereNotNull('body')->get(['id', 'site_section_id', 'title', 'body']) as $post) {
            $body = $post->getAttribute('body');
            if (! is_string($body)) {
                continue;
            }
            $node = $post->getRelationValue('siteSection');
            foreach (RichTextMediaReference::ids($body) as $mediaId) {
                $this->appendReferenceRow($rows, $mediaId, [
                    ...$this->journalReferenceTarget($post, 'rich-text'),
                    'type' => 'Journal: Blog',
                    'label' => (string) $post->getAttribute('title').' — Rich Text image',
                    'url' => $node instanceof SiteSection ? $this->presentation->workspaceUrl($node) : null,
                    'blog_post_id' => (int) $post->getKey(),
                ]);
            }
        }

        foreach (Exhibition::query()->with('siteSection')->whereNotNull('description')->get(['id', 'site_section_id', 'title', 'description']) as $exhibition) {
            $description = $exhibition->getAttribute('description');
            if (! is_string($description)) {
                continue;
            }
            $node = $exhibition->getRelationValue('siteSection');
            foreach (RichTextMediaReference::ids($description) as $mediaId) {
                $this->appendReferenceRow($rows, $mediaId, [
                    ...$this->journalReferenceTarget($exhibition, 'rich-text'),
                    'type' => 'Journal: Exhibitions',
                    'label' => (string) $exhibition->getAttribute('title').' — Rich Text image',
                    'url' => $node instanceof SiteSection ? $this->presentation->workspaceUrl($node) : null,
                ]);
            }
        }

        foreach ($this->customPageNodes() as $node) {
            $settings = $node->getRelationValue('customPageSetting');
            if (! $settings instanceof CustomPageSetting) {
                continue;
            }

            foreach ($settings->components() as $index => $component) {
                $target = [
                    'reference_key' => 'node:'.$node->getKey().':component:'.($component['id'] ?? $index),
                    'area' => 'custom-pages',
                    'target_key' => 'node:'.$node->getKey(),
                    'target_label' => $this->nodeLabel($node),
                    'usage_filter' => 'node:'.$node->getKey(),
                ];
                $type = $component['type'] ?? null;
                $mediaId = $component['media_asset_id'] ?? null;

                if (in_array($type, CustomPageSetting::MEDIA_COMPONENT_TYPES, true) && is_numeric($mediaId) && (int) $mediaId > 0) {
                    $this->appendReferenceRow($rows, (int) $mediaId, [
                        ...$target,
                        'type' => 'Custom Page: '.$this->nodeLabel($node),
                        'label' => $type === 'video' ? 'Video component' : 'Image component',
                        'url' => $this->presentation->workspaceUrl($node),
                    ]);
                }

                if ($type === 'text' && is_string($component['body'] ?? null)) {
                    $title = trim((string) ($component['title'] ?? ''));
                    foreach (RichTextMediaReference::ids($component['body']) as $richTextMediaId) {
                        $this->appendReferenceRow($rows, $richTextMediaId, [
                            ...$target,
                            'type' => 'Custom Page: '.$this->nodeLabel($node),
                            'label' => $title === '' ? 'Rich Text component' : 'Rich Text · '.$title,
                            'url' => $this->presentation->workspaceUrl($node),
                        ]);
                    }
                }

            }
        }

        foreach (GalleryHeroSetting::query()->with('siteSection')->get(['id', 'site_section_id', 'configuration']) as $setting) {
            $node = $setting->getRelationValue('siteSection');
            if (! $node instanceof SiteSection) {
                continue;
            }

            foreach ($this->referenceQuery->galleryHeroMediaIds($setting) as $mediaId) {
                $this->appendReferenceRow($rows, $mediaId, [
                    'reference_key' => 'hero:'.$setting->getKey(),
                    'area' => $node->isHome() ? 'home' : 'galleries',
                    'target_key' => 'hero:'.$setting->getKey(),
                    'target_label' => $node->isHome() ? 'Home · Hero Artworks' : $this->nodeLabel($node),
                    'usage_filter' => $node->isHome() ? 'home' : 'node:'.$node->getKey(),
                    'type' => ($node->isHome() ? 'Home' : 'Gallery').': Hero Artworks',
                    'label' => 'Selected Storage Hero candidate',
                    'url' => $this->presentation->workspaceUrl($node),
                ]);
            }
        }

        return $this->contentReferenceRowsByMediaId = $rows;
    }

    /**
     * @param  array<int, list<array<string,mixed>>>  $rows
     * @param  array<string,mixed>  $row
     */
    private function appendReferenceRow(array &$rows, int $mediaId, array $row): void
    {
        if ($mediaId <= 0) {
            return;
        }

        $rows[$mediaId] ??= [];
        $rows[$mediaId][] = $row;
    }

    /** @return array{reference_key:string,area:string,target_key:string,target_label:string,usage_filter:null} */
    private function journalReferenceTarget(BlogPost|Exhibition $entry, string $role): array
    {
        $blog = $entry instanceof BlogPost;
        $key = ($blog ? 'blog:' : 'exhibition:').$entry->getKey();

        return [
            'reference_key' => $key.':'.$role,
            'area' => 'journal',
            'target_key' => $key,
            'target_label' => ($blog ? 'Blog post' : 'Exhibition').' · '.trim((string) $entry->getAttribute('title')),
            // Usage filters address whole Journal Pages, not individual entries.
            'usage_filter' => null,
        ];
    }

    private function nodeLabel(SiteSection $node): string
    {
        return trim((string) ($node->getAttribute('navigation_label') ?: $node->getAttribute('title')));
    }
}
