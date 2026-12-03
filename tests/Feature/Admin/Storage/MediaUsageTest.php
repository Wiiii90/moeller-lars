<?php

use App\Domain\Content\CustomPageEditorialService;
use App\Domain\Content\GalleryTemplate;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\SiteSectionType;
use App\Domain\Media\MediaAssetEditorialService;
use App\Domain\Media\MediaReferenceQuery;
use App\Filament\Support\MediaReferenceCatalog;
use App\Filament\Support\SiteNodePresentation;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\ArtworkMedia;
use App\Models\BlogPost;
use App\Models\CustomPageSetting;
use App\Models\Exhibition;
use App\Models\GalleryHeroSetting;
use App\Models\JournalEntryMedia;
use App\Models\MediaAsset;
use App\Models\SiteSection;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Storage::fake(config('media.disk'));
    $this->actingAs(User::factory()->admin()->create(), 'web');
});

require_once __DIR__.'/MediaReferenceFixtures.php';

it('builds broad and specific Usage destinations from canonical site nodes', function (): void {
    $category = ArtworkCategory::query()->create(['slug' => 'archive', 'name' => 'Archive']);
    $gallery = workspaceReferenceNode(SiteSectionType::Gallery->value, 'Archive', categoryId: $category->id);
    $journal = workspaceReferenceNode(SiteSectionType::Journal->value, 'Studio Notes', JournalTemplate::Blog->value);
    $custom = workspaceReferenceNode(SiteSectionType::CustomPage->value, 'Biography');
    $custom->customPageSetting()->create(['blocks' => []]);

    $groups = app(MediaReferenceCatalog::class)->destinationGroups();
    $options = collect($groups)->flatMap(fn (array $group): array => $group['options']);

    expect($options->pluck('label')->all())
        ->toContain(
            'Any Gallery',
            'Archive',
            'Any Journal',
            'Studio Notes',
            'Any Custom Page',
            'Biography',
            'Site identity',
        )
        ->and($options->pluck('value')->all())
        ->toContain(
            'kind:'.SiteSectionType::Gallery->value,
            'node:'.$gallery->id,
            'kind:'.SiteSectionType::Journal->value,
            'node:'.$journal->id,
            'kind:'.SiteSectionType::CustomPage->value,
            'node:'.$custom->id,
            'site-identity',
        );
});

it('uses one canonical Usage path for in-use unreferenced broad and specific destinations', function (): void {
    $galleryAsset = workspaceReferenceAsset('gallery.jpg');
    $journalAsset = workspaceReferenceAsset('journal.jpg');
    $customAsset = workspaceReferenceAsset('custom.jpg');
    $other = workspaceReferenceAsset('other.jpg');

    $category = ArtworkCategory::query()->create(['slug' => 'paintings', 'name' => 'Paintings']);
    $gallery = workspaceReferenceNode(SiteSectionType::Gallery->value, 'Paintings', categoryId: $category->id);
    $artwork = Artwork::query()->create([
        'artwork_category_id' => $category->id,
        'slug' => 'red-painting',
        'title' => 'The Red Painting',
        'state' => 'draft',
        'position' => 0,
    ]);
    ArtworkMedia::query()->create([
        'artwork_id' => $artwork->id,
        'media_asset_id' => $galleryAsset->id,
        'role' => 'primary',
        'position' => 0,
    ]);

    $journal = workspaceReferenceNode(SiteSectionType::Journal->value, 'Artist Blog', JournalTemplate::Blog->value);
    $post = BlogPost::query()->create([
        'site_section_id' => $journal->id,
        'slug' => 'studio-notes',
        'title' => 'Studio notes',
        'body' => 'Body',
        'state' => 'draft',
        'position' => 0,
    ]);
    JournalEntryMedia::query()->create([
        'blog_post_id' => $post->id,
        'media_asset_id' => $journalAsset->id,
        'role' => JournalEntryMedia::ROLE_COVER,
        'position' => 0,
    ]);

    $custom = workspaceReferenceNode(SiteSectionType::CustomPage->value, 'CV');
    $custom->customPageSetting()->create([
        'blocks' => [[
            'type' => 'image',
            'media_asset_id' => $customAsset->id,
            'image_decorative' => false,
        ]],
    ]);

    $catalog = app(MediaReferenceCatalog::class);

    $query = MediaAsset::query()->whereIn('id', [$galleryAsset->id, $journalAsset->id, $customAsset->id]);
    $catalog->eagerLoad($query);
    $loaded = $query->get()->keyBy('id');
    foreach ([$galleryAsset, $journalAsset, $customAsset] as $asset) {
        $batchAsset = $loaded->get($asset->id);
        expect($batchAsset->relationLoaded('variants'))->toBeFalse();
        $catalog->loadAssetReferences($asset);
        expect($catalog->references($batchAsset))->toBe($catalog->references($asset));
    }

    $catalog->loadAssetReferences($galleryAsset);
    expect($catalog->references($galleryAsset))->toBe([[
        'reference_key' => 'artwork:'.$artwork->id.':primary',
        'area' => 'galleries',
        'target_key' => 'gallery:'.$category->id,
        'target_label' => 'Paintings',
        'usage_filter' => 'node:'.$gallery->id,
        'type' => 'Gallery: Paintings',
        'label' => 'The Red Painting — Primary image',
        'url' => app(SiteNodePresentation::class)->workspaceUrl($gallery),
        'artwork_id' => $artwork->id,
        'primary_artwork_id' => $artwork->id,
    ]]);

    $catalog->loadAssetReferences($journalAsset);
    expect($catalog->references($journalAsset))->toBe([[
        'reference_key' => 'blog:'.$post->id.':cover',
        'area' => 'journal',
        'target_key' => 'blog:'.$post->id,
        'target_label' => 'Blog post · Studio notes',
        'usage_filter' => null,
        'type' => 'Journal: Blog',
        'label' => 'Studio notes — Cover image',
        'url' => app(SiteNodePresentation::class)->workspaceUrl($journal),
    ]]);

    $catalog->loadAssetReferences($customAsset);
    $componentId = $custom->customPageSetting()->firstOrFail()->components()[0]['id'];
    expect($catalog->references($customAsset))->toBe([[
        'reference_key' => 'node:'.$custom->id.':component:'.$componentId,
        'area' => 'custom-pages',
        'target_key' => 'node:'.$custom->id,
        'target_label' => 'CV',
        'usage_filter' => 'node:'.$custom->id,
        'type' => 'Custom Page: CV',
        'label' => 'Image component',
        'url' => app(SiteNodePresentation::class)->workspaceUrl($custom->fresh('customPageSetting')),
    ]]);

    $specificGallery = MediaAsset::query();
    $catalog->applyUsageFilter($specificGallery, 'node:'.$gallery->id);
    expect($specificGallery->pluck('id')->all())->toBe([$galleryAsset->id]);

    $anyGallery = MediaAsset::query();
    $catalog->applyUsageFilter($anyGallery, 'kind:'.SiteSectionType::Gallery->value);
    expect($anyGallery->pluck('id')->all())->toBe([$galleryAsset->id]);

    $anyJournal = MediaAsset::query();
    $catalog->applyUsageFilter($anyJournal, 'kind:'.SiteSectionType::Journal->value);
    expect($anyJournal->pluck('id')->all())->toBe([$journalAsset->id]);

    $anyCustomPage = MediaAsset::query();
    $catalog->applyUsageFilter($anyCustomPage, 'kind:'.SiteSectionType::CustomPage->value);
    expect($anyCustomPage->pluck('id')->all())->toBe([$customAsset->id]);

    $inUse = MediaAsset::query();
    $catalog->applyUsageFilter($inUse, 'in-use');
    expect($inUse->pluck('id')->all())
        ->toContain($galleryAsset->id, $journalAsset->id, $customAsset->id)
        ->not->toContain($other->id);

    $unreferenced = MediaAsset::query();
    $catalog->applyUsageFilter($unreferenced, 'unreferenced');
    expect($unreferenced->pluck('id')->all())->toBe([$other->id]);
});

it('keeps broad Gallery Usage as the union of specific Gallery destinations', function (): void {
    $shared = workspaceReferenceAsset('shared-gallery-usage.jpg');
    $firstOnly = workspaceReferenceAsset('first-gallery-usage.jpg');
    $secondOnly = workspaceReferenceAsset('second-gallery-usage.jpg');
    workspaceReferenceAsset('outside-gallery-usage.jpg');

    $galleries = [];
    foreach (['First' => [$shared, $firstOnly], 'Second' => [$shared, $secondOnly]] as $name => $assets) {
        $category = ArtworkCategory::query()->create([
            'slug' => strtolower($name).'-gallery-usage',
            'name' => $name,
        ]);
        $galleries[] = workspaceReferenceNode(
            SiteSectionType::Gallery->value,
            $name,
            template: 'standard',
            categoryId: $category->id,
        );

        foreach ($assets as $position => $asset) {
            $artwork = Artwork::query()->create([
                'artwork_category_id' => $category->id,
                'slug' => strtolower($name).'-gallery-usage-'.$position,
                'title' => $name.' Artwork '.$position,
                'state' => 'draft',
                'position' => $position,
            ]);
            ArtworkMedia::query()->create([
                'artwork_id' => $artwork->id,
                'media_asset_id' => $asset->id,
                'role' => 'primary',
                'position' => 0,
            ]);
        }
    }

    $catalog = app(MediaReferenceCatalog::class);
    $idsFor = static function (string $usage) use ($catalog): array {
        $query = MediaAsset::query();
        $catalog->applyUsageFilter($query, $usage);

        return $query->orderBy('id')->pluck('id')->all();
    };

    expect($idsFor('node:'.$galleries[0]->id))->toBe([$shared->id, $firstOnly->id])
        ->and($idsFor('node:'.$galleries[1]->id))->toBe([$shared->id, $secondOnly->id])
        ->and($idsFor('kind:'.SiteSectionType::Gallery->value))->toBe([$shared->id, $firstOnly->id, $secondOnly->id]);
});

it('retains Layout-assigned and Home Rich Text references in Storage regardless of public visibility', function (): void {
    $customEmbedded = workspaceReferenceAsset('nested-custom-rich-text.jpg');
    $homeEmbedded = workspaceReferenceAsset('home-rich-text.jpg');
    $unassigned = workspaceReferenceAsset('unassigned-rich-text.jpg');
    $page = workspaceReferenceNode(SiteSectionType::CustomPage->value, 'Nested Rich Text');
    $layout = CustomPageSetting::layoutBlock(false);
    $page->customPageSetting()->create(['blocks' => [
        $layout,
        ['type' => 'text', 'published' => true, 'name' => 'Studio illustration', 'layout_area_id' => $layout['areas'][0]['id'],
            'body' => '<p><img data-id="'.$customEmbedded->id.'" alt="Nested image"></p>'],
    ]]);
    $homeNode = SiteSection::query()->where('is_home', true)->firstOrFail();
    $homeNode = app(SiteSectionEditorialService::class)->convertType($homeNode, SiteSectionType::CustomPage->value);
    $home = $homeNode->customPageSetting()->firstOrFail();
    $home->update(['blocks' => [[
        'type' => 'text', 'published' => false,
        'body' => '<p><img data-id="'.$homeEmbedded->id.'" alt="Home image"></p>',
    ]]]);
    $references = app(MediaReferenceQuery::class);
    expect($references->mediaIdsForCustomPage($page->customPageSetting()->firstOrFail()))
        ->toBe([$customEmbedded->id])
        ->and($references->mediaIdsForCustomPage($home->fresh()))->toBe([$homeEmbedded->id])
        ->and($references->referencedIds([$customEmbedded->id, $homeEmbedded->id, $unassigned->id, $homeEmbedded->id, 0]))
        ->toEqualCanonicalizing([$customEmbedded->id, $homeEmbedded->id])
        ->and($references->referencedIds([]))->toBe([])
        ->and($references->isReferenced($unassigned))->toBeFalse();
    $catalog = app(MediaReferenceCatalog::class);
    $catalog->loadAssetReferences($customEmbedded);
    expect($catalog->references($customEmbedded)[0]['label'])->toBe('Rich Text · Studio illustration');
    foreach ([
        'node:'.$page->id => [$customEmbedded->id],
        'node:'.$homeNode->id => [$homeEmbedded->id],
        'home' => [$homeEmbedded->id],
        'kind:'.SiteSectionType::CustomPage->value => [$customEmbedded->id, $homeEmbedded->id],
    ] as $filter => $expected) {
        $query = MediaAsset::query();
        $catalog->applyUsageFilter($query, $filter);
        expect($query->orderBy('id')->pluck('id')->all())->toBe($expected);
    }
    $unused = MediaAsset::query();
    $references->apply($unused, false);
    expect($unused->pluck('id')->all())->toContain($unassigned->id)
        ->not->toContain($customEmbedded->id, $homeEmbedded->id);
});

it('counts available files, images and unreferenced media for the library overview', function (): void {
    $referenced = workspaceReferenceAsset('metric-referenced.jpg', bytes: 4);
    workspaceReferenceAsset('metric-image.png', 'image/png', alt: null, bytes: 8);
    workspaceReferenceAsset('metric-video.mp4', 'video/mp4', alt: null, bytes: 12);
    workspaceReferenceAsset('metric-audio.mp3', 'audio/mpeg', alt: null, bytes: 20);
    workspaceReferenceAsset('metric-quarantined.jpg', state: 'quarantined', alt: null, bytes: 100);
    workspaceReferenceAsset('metric-deleted.jpg', state: 'deleted', alt: null, bytes: 200);

    $category = ArtworkCategory::query()->create(['slug' => 'metric-gallery', 'name' => 'Metric gallery']);
    workspaceReferenceNode(SiteSectionType::Gallery->value, 'Metric gallery', categoryId: $category->id);
    $artwork = Artwork::query()->create([
        'artwork_category_id' => $category->id,
        'slug' => 'metric-artwork',
        'title' => 'Metric artwork',
        'state' => 'draft',
        'position' => 0,
    ]);
    ArtworkMedia::query()->create([
        'artwork_id' => $artwork->id,
        'media_asset_id' => $referenced->id,
        'role' => 'primary',
        'position' => 0,
    ]);

    expect(app(MediaReferenceCatalog::class)->libraryMetrics())->toBe([
        'files' => 4,
        'images' => 2,
        'unreferenced' => 3,
    ]);

    MediaAsset::query()->where('state', 'available')->update(['state' => 'quarantined']);

    expect(app(MediaReferenceCatalog::class)->libraryMetrics())->toBe([
        'files' => 0,
        'images' => 0,
        'unreferenced' => 0,
    ]);
});

it('projects distinct image references within one Layout and removes only those components on asset deletion', function (): void {
    $asset = workspaceReferenceAsset('repeated-reference.jpg');
    $survivor = workspaceReferenceAsset('retained-reference.jpg');
    $custom = workspaceReferenceNode(SiteSectionType::CustomPage->value, 'Biography');
    $layout = CustomPageSetting::layoutBlock(false);
    $area = $layout['areas'][0]['id'];
    testStoredImageThumbnail($asset);
    testStoredImageThumbnail($survivor);
    $settings = $custom->customPageSetting()->create(['blocks' => [
        $layout,
        ['type' => 'image', 'published' => true, 'media_asset_id' => $asset->id,
            'image_decorative' => false, 'layout_area_id' => $area],
        ['type' => 'image', 'published' => true, 'media_asset_id' => $survivor->id,
            'image_decorative' => false, 'layout_area_id' => $area],
        ['type' => 'image', 'published' => false, 'media_asset_id' => $asset->id,
            'image_decorative' => false, 'layout_area_id' => $area],
        ['type' => 'text', 'name' => 'Biography text', 'published' => false,
            'body' => '<p>Unrelated biography</p>', 'layout_area_id' => $area],
    ]]);
    $original = $settings->refresh()->components();
    $references = app(MediaReferenceQuery::class);
    expect($references->componentMediaIdsByIndex($original))->toBe([1 => [$asset->id], 2 => [$survivor->id], 3 => [$asset->id]])
        ->and($references->componentMediaIds($original))->toBe([$asset->id, $survivor->id])
        ->and($references->componentMediaIds($original, publishedOnly: true))->toBe([]);
    $catalog = app(MediaReferenceCatalog::class);
    $catalog->loadAssetReferences($asset);
    $rows = collect($catalog->references($asset));
    expect($rows)->toHaveCount(2)
        ->and($rows->pluck('reference_key')->all())->toEqualCanonicalizing([
            'node:'.$custom->id.':component:'.$original[1]['id'],
            'node:'.$custom->id.':component:'.$original[3]['id'],
        ])
        ->and($rows->pluck('target_key')->unique()->values()->all())->toBe(['node:'.$custom->id])
        ->and($rows->pluck('usage_filter')->unique()->values()->all())->toBe(['node:'.$custom->id]);
    expect(app(MediaReferenceQuery::class)->isReferenced($asset))->toBeTrue();
    // A hidden Layout does not authorize deleting a published child.
    expect(fn () => app(MediaAssetEditorialService::class)->delete($asset))
        ->toThrow(ValidationException::class, 'Unpublish the component before deleting it.');
    expect($asset->fresh()->state)->toBe('available')
        ->and($settings->fresh()->components())->toBe($original);

    expect(app(CustomPageEditorialService::class)->updateBlock(
        $settings->fresh(), 1, 'image', [...$original[1], 'published' => false], $original[1],
    ))->toBeTrue();
    expect(app(MediaAssetEditorialService::class)->delete($asset))->toBeTrue();
    $deletedAsset = $asset->fresh();
    $afterDeleteCatalog = app(MediaReferenceCatalog::class);
    $afterDeleteCatalog->loadAssetReferences($deletedAsset);
    expect($deletedAsset->getAttribute('state'))->toBe('deleted')
        ->and($settings->fresh()->components())->toBe([$original[0], $original[2], $original[4]])
        ->and(app(MediaReferenceQuery::class)->isReferenced($deletedAsset))->toBeFalse()
        ->and(app(MediaReferenceQuery::class)->isReferenced($survivor))->toBeTrue()
        ->and($afterDeleteCatalog->references($deletedAsset))->toBe([]);
});

it('combines Hero and standard Gallery destinations while retaining disabled Hero candidates', function (): void {
    $shared = workspaceReferenceAsset('hero-shared.jpg');
    $firstOnly = workspaceReferenceAsset('hero-first-disabled.jpg');
    $secondOnly = workspaceReferenceAsset('hero-second.jpg');
    $standardOnly = workspaceReferenceAsset('standard-only.jpg');
    $unused = workspaceReferenceAsset('hero-unused.jpg');
    $heroPages = [];
    $settingsIds = [];
    foreach (['First Hero' => [$shared, $firstOnly], 'Second Hero' => [$shared, $secondOnly]] as $name => $assets) {
        $page = workspaceReferenceNode(
            SiteSectionType::Gallery->value,
            $name,
            GalleryTemplate::HeroArtworks->value,
        );
        $settings = new GalleryHeroSetting([
            'configuration' => [
                'group_source' => 'automatic',
                'dummy_galleries' => [[
                    'id' => -1,
                    'name' => 'Retained candidates',
                    'enabled' => false,
                    'members' => array_map(static fn (MediaAsset $asset): array => [
                        'media_asset_id' => (int) $asset->getKey(),
                        'enabled' => false,
                    ], $assets),
                ]],
            ],
        ]);
        $settings->setAttribute('site_section_id', $page->getKey());
        $settings->save();
        $heroPages[] = $page;
        $settingsIds[] = (int) $settings->getKey();
    }
    $category = ArtworkCategory::query()->create(['slug' => 'hero-standard-usage', 'name' => 'Standard source']);
    $standard = workspaceReferenceNode(SiteSectionType::Gallery->value, 'Standard source', GalleryTemplate::Standard->value, $category->id);
    $artwork = Artwork::query()->create([
        'artwork_category_id' => $category->id,
        'slug' => 'standard-hero-usage',
        'title' => 'Standard artwork',
        'state' => 'draft',
        'position' => 0,
    ]);
    ArtworkMedia::query()->create([
        'artwork_id' => $artwork->id,
        'media_asset_id' => $standardOnly->id,
        'role' => 'primary',
        'position' => 0,
    ]);

    $catalog = app(MediaReferenceCatalog::class);
    $idsFor = static function (string $usage) use ($catalog): array {
        $query = MediaAsset::query();
        $catalog->applyUsageFilter($query, $usage);

        return $query->orderBy('id')->pluck('id')->all();
    };

    expect($idsFor('node:'.$heroPages[0]->id))->toBe([$shared->id, $firstOnly->id])
        ->and($idsFor('node:'.$heroPages[1]->id))->toBe([$shared->id, $secondOnly->id])
        ->and($idsFor('node:'.$standard->id))->toBe([$standardOnly->id])
        ->and($idsFor('kind:'.SiteSectionType::Gallery->value))->toBe([$shared->id, $firstOnly->id, $secondOnly->id, $standardOnly->id]);

    $catalog->loadAssetReferences($shared);
    $keys = array_column($catalog->references($shared), 'reference_key');
    sort($keys);
    $expectedKeys = array_map(static fn (int $id): string => 'hero:'.$id, $settingsIds);
    sort($expectedKeys);
    expect($keys)->toBe($expectedKeys);

    $references = app(MediaReferenceQuery::class);
    expect($references->isReferenced($firstOnly))->toBeTrue()
        ->and($references->isReferenced($secondOnly))->toBeTrue()
        ->and($references->isReferenced($unused))->toBeFalse();
});

it('preserves component identity while deduplicating media across direct and Rich Text references', function (): void {
    $layout = CustomPageSetting::layoutBlock(false);
    $components = [
        $layout,
        ['type' => 'image', 'published' => true, 'media_asset_id' => 101, 'layout_area_id' => $layout['areas'][0]['id']],
        ['type' => 'text', 'published' => true, 'body' => '![First](media:101) ![Again](media:101) <img data-id="102" src="media:102">'],
        ['type' => 'video', 'published' => false, 'media_asset_id' => 103],
        ['type' => 'text', 'body' => 'No media'],
        ['type' => 'image', 'media_asset_id' => null],
    ];

    $references = app(MediaReferenceQuery::class);
    expect($references->componentMediaIdsByIndex($components))->toBe([
        1 => [101],
        2 => [101, 102],
        3 => [103],
    ])->and($references->componentMediaIds($components))->toBe([101, 102, 103])
        ->and($references->componentMediaIdsByIndex($components, publishedOnly: true))->toBe([2 => [101, 102]])
        ->and($references->componentMediaIds($components, publishedOnly: true))->toBe([101, 102])
        ->and($references->componentMediaIds([]))->toBe([]);
});

it('combines Journal Usage across pages without losing inactive template references', function (): void {
    $shared = workspaceReferenceAsset('journal-shared.jpg');
    $blogOnly = workspaceReferenceAsset('journal-blog-only.jpg');
    $exhibitionOnly = workspaceReferenceAsset('journal-exhibition-only.jpg');
    $unused = workspaceReferenceAsset('journal-unused.jpg');
    $blogPage = workspaceReferenceNode(SiteSectionType::Journal->value, 'Blog source', JournalTemplate::Exhibitions->value);
    $exhibitionPage = workspaceReferenceNode(SiteSectionType::Journal->value, 'Exhibition source', JournalTemplate::Blog->value);

    $post = BlogPost::query()->create([
        'site_section_id' => $blogPage->id,
        'slug' => 'retained-blog-post',
        'title' => 'Retained Blog',
        'body' => '![Blog](media:'.$blogOnly->id.')',
        'state' => 'draft',
        'position' => 0,
    ]);
    $exhibition = Exhibition::query()->create([
        'site_section_id' => $exhibitionPage->id,
        'slug' => 'retained-exhibition',
        'title' => 'Retained Exhibition',
        'description' => '<img data-id="'.$exhibitionOnly->id.'" src="media:'.$exhibitionOnly->id.'">',
        'state' => 'draft',
    ]);
    foreach ([['blog_post_id' => $post->id], ['exhibition_id' => $exhibition->id]] as $owner) {
        JournalEntryMedia::query()->create([
            ...$owner,
            'media_asset_id' => $shared->id,
            'role' => JournalEntryMedia::ROLE_COVER,
            'position' => 0,
        ]);
    }

    $catalog = app(MediaReferenceCatalog::class);
    $idsFor = static function (string $usage) use ($catalog): array {
        $query = MediaAsset::query();
        $catalog->applyUsageFilter($query, $usage);

        return $query->orderBy('id')->pluck('id')->all();
    };

    expect($idsFor('node:'.$blogPage->id))->toBe([$shared->id, $blogOnly->id])
        ->and($idsFor('node:'.$exhibitionPage->id))->toBe([$shared->id, $exhibitionOnly->id])
        ->and($idsFor('kind:'.SiteSectionType::Journal->value))->toBe([$shared->id, $blogOnly->id, $exhibitionOnly->id]);

    $references = app(MediaReferenceQuery::class);
    expect($references->mediaIdsForJournalSections([]))->toBe([])
        ->and($references->isReferenced($blogOnly))->toBeTrue()
        ->and($references->isReferenced($exhibitionOnly))->toBeTrue()
        ->and($references->isReferenced($unused))->toBeFalse();

    foreach ([[$blogOnly, 'blog:'.$post->id], [$exhibitionOnly, 'exhibition:'.$exhibition->id]] as [$asset, $target]) {
        $catalog->loadAssetReferences($asset);
        expect(array_column($catalog->references($asset), 'reference_key'))->toBe([$target.':rich-text']);
    }
});
