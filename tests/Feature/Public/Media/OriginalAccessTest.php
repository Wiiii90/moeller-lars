<?php

use App\Domain\Admin\AdminSettingsService;
use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\CustomPageEditorialService;
use App\Domain\Content\ExhibitionEditorialService;
use App\Domain\Content\GalleryHeroConfigurationService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Media\MediaReferenceQuery;
use App\Domain\Publication\PublicationService;
use App\Models\CustomPageSetting;
use App\Models\GalleryHeroSetting;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use App\Models\PublicContentSetting;
use App\Models\SiteSection;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

it('denies public delivery of an unreferenced original even after publication, while the admin can access it', function (): void {
    Storage::fake('public-media-access-test');
    config(['media.disk' => 'public-media-access-test']);

    $contents = 'synthetic-media-content';
    $storageKey = 'originals/not-public.jpg';
    Storage::disk(config('media.disk'))->put($storageKey, $contents);

    $asset = MediaAsset::query()->create([
        'storage_key' => $storageKey,
        'original_filename' => 'not-public.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => strlen($contents),
        'sha256' => hash('sha256', $contents),
        'state' => 'available',
        'alt_text' => 'Private media fixture',
    ]);

    $adminUrl = route('admin.media.original', ['mediaAsset' => $asset->getKey()]);
    $this->get($adminUrl)->assertForbidden();
    $this->actingAs(User::factory()->create(), 'web')
        ->get($adminUrl)
        ->assertForbidden();

    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');

    expect(app(PublicationService::class)->commit($actor))->not->toBeNull();

    $this->get(route('admin.media.original', ['mediaAsset' => $asset->getKey()]))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Sendfile', Storage::disk(config('media.disk'))->path($storageKey));

    Auth::guard('web')->logout();
    $this->get(route('media.original', ['mediaAsset' => $asset->getKey()]))
        ->assertNotFound();
});

it('serves an image only while its complete reference is visible on the committed public website', function (string $reference): void {
    Storage::fake('public-media-publication-test');
    config(['media.disk' => 'public-media-publication-test']);

    $originalKey = 'originals/page-image.jpg';
    $variantKey = 'variants/page-image.webp';
    Storage::disk(config('media.disk'))->put($originalKey, 'original-image');
    Storage::disk(config('media.disk'))->put($variantKey, 'thumbnail-image');

    $asset = MediaAsset::query()->create([
        'storage_key' => $originalKey,
        'original_filename' => 'page-image.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => strlen('original-image'),
        'sha256' => hash('sha256', 'original-image'),
        'state' => 'available',
        'alt_text' => 'Published page image',
        'width' => 100,
        'height' => 100,
    ]);
    $variant = MediaVariant::query()->create([
        'media_asset_id' => $asset->getKey(),
        'variant_kind' => 'thumbnail',
        'storage_key' => $variantKey,
        'mime_type' => 'image/webp',
        'byte_size' => strlen('thumbnail-image'),
        'sha256' => hash('sha256', 'thumbnail-image'),
        'state' => 'available',
        'width' => 20,
        'height' => 20,
    ]);

    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');

    $editor = app(SiteSectionEditorialService::class);
    $hideLastReference = null;
    if (in_array($reference, ['hero-member', 'shared-hero'], true)) {
        $hero = $editor->createHeroGallery('Hero media publication test', 'hero-media-publication-test');
        $heroSettings = GalleryHeroSetting::forSection($hero);
        $sources = app(GalleryHeroConfigurationService::class);
        $sources->updateArtworkSettings($heroSettings, ['group_source' => 'manual']);
        $dummy = $sources->createDummyGallery($heroSettings, 'Stored image selection');
        expect($dummy)->toBeInt();
        expect($sources->addDummyMedia($heroSettings, $dummy, (int) $asset->getKey()))->toBeTrue();
        $editor->updatePlacement($hero, 'published', null);
    }

    if ($reference === 'hero-member') {
        $hideReference = function () use ($sources, $heroSettings, $dummy, $asset): void {
            expect($sources->setDummyMemberEnabled($heroSettings, $dummy, 'media:'.$asset->getKey(), false))->toBeTrue();
        };
    } elseif ($reference === 'site-icon') {
        $general = app(AdminSettingsService::class);
        $general->updatePublicContent(PublicContentSetting::general(), [
            'favicon_media_asset_id' => $asset->getKey(),
        ]);
        expect(app(MediaReferenceQuery::class)->isReferenced($asset))->toBeTrue();
        $hideReference = function () use ($general): void {
            $general->updatePublicContent(PublicContentSetting::general(), [
                'favicon_media_asset_id' => null,
            ]);
            expect(PublicContentSetting::general()->fresh()->favicon_media_asset_id)->toBeNull();
        };
    } elseif ($reference === 'exhibition-description') {
        $section = $editor->createJournal('Image publication test', 'image-publication-test', JournalTemplate::Exhibitions->value);
        $editor->updatePlacement($section, 'published', null);
        $exhibitions = app(ExhibitionEditorialService::class);
        $description = '<p>Exhibition image</p><p><img data-id="'.$asset->getKey().'" alt="Published exhibition image"></p>';
        $entry = $exhibitions->publish($exhibitions->createDraft([
            'site_section_id' => $section->getKey(),
            'title' => 'Exhibition with an embedded image',
            'starts_on' => '2027-06-01',
            'description' => $description,
            'description_enabled' => true,
            'map_enabled' => false,
        ]));
        $hideReference = function () use ($exhibitions, $entry): void {
            $before = $entry->fresh()->description;
            $exhibitions->update($entry, [
                'title' => $entry->title,
                'description_enabled' => false,
            ]);
            expect($entry->fresh()->description_enabled)->toBeFalse()
                ->and($entry->fresh()->description)->toBe($before);
        };
    } elseif ($reference === 'embedded-blog') {
        $page = $editor->createCustomPage('Image publication test', 'image-publication-test');
        $settings = $page->customPageSetting()->firstOrFail();
        $components = app(CustomPageEditorialService::class);
        expect($components->addBlock($settings, [
            'type' => 'blog',
            'name' => 'Embedded Blog',
            'published' => false,
        ]))->toBeTrue();
        $block = $settings->fresh()->components()[0];
        $child = SiteSection::query()->findOrFail($block['page_id']);

        $blog = app(BlogEditorialService::class);
        $entry = $blog->publish($blog->createDraft([
            'site_section_id' => $child->getKey(),
            'title' => 'Embedded Blog with a cover',
            'body' => 'A retained article.',
            'cover_media_asset_id' => $asset->getKey(),
        ]));
        expect($entry->mediaUsages()->where('media_asset_id', $asset->getKey())->exists())->toBeTrue();
        expect($components->updateBlock($settings, 0, 'blog', [
            ...$block, 'published' => true,
        ]))->toBeTrue();
        expect($child->fresh()->state)->toBe('published');
        $editor->updatePlacement($page, 'published', null);

        $hideReference = function () use ($components, $settings, $child, $entry, $asset): void {
            expect($components->updateBlock($settings, 0, 'blog', [
                ...$settings->fresh()->components()[0], 'published' => false,
            ]))->toBeTrue();
            expect($child->fresh()->state)->toBe('hidden')
                ->and($entry->fresh()->state)->toBe('published')
                ->and($entry->mediaUsages()->where('media_asset_id', $asset->getKey())->exists())->toBeTrue();
        };
    } else {
        $page = $editor->createCustomPage('Image publication test', 'image-publication-test');
        $settings = $page->customPageSetting()->firstOrFail();
        $publishedImage = [
            'type' => 'image',
            'published' => true,
            'media_asset_id' => (int) $asset->getKey(),
            'image_decorative' => false,
        ];
        $layout = $reference === 'layout' ? CustomPageSetting::layoutBlock(true) : null;
        if ($layout !== null) {
            $publishedImage['layout_area_id'] = $layout['areas'][0]['id'];
        }
        $settings->update(['blocks' => $layout === null ? [$publishedImage] : [$layout, $publishedImage]]);
        $editor->updatePlacement($page, 'published', null);
        $hideReference = function () use ($settings, $layout, $asset): void {
            $blocks = $settings->fresh()->components();
            // The Layout owns effective visibility; its image remains published.
            $blocks[0]['published'] = false;
            $settings->update(['blocks' => $blocks]);
            $stored = $settings->fresh()->components();
            if ($layout !== null) {
                expect($stored[1]['published'])->toBeTrue();
            }
            $references = app(MediaReferenceQuery::class);
            expect($references->componentMediaIds($stored))->toBe([(int) $asset->getKey()])
                ->and($references->componentMediaIds($stored, publishedOnly: true))->toBe([]);
        };
    }

    if ($reference === 'shared-hero') {
        $hideLastReference = function () use ($sources, $heroSettings, $asset): void {
            $before = $sources->configuration($heroSettings->fresh())['dummy_galleries'];
            expect($sources->updateArtworkSettings($heroSettings, ['group_source' => 'automatic']))->toBeTrue();
            $configuration = $sources->configuration($heroSettings->fresh());
            expect($configuration['group_source'])->toBe('automatic')
                ->and($configuration['dummy_galleries'])->toBe($before)
                ->and(collect($configuration['dummy_galleries'])->flatMap(fn (array $gallery): array => $gallery['members'])
                    ->pluck('media_asset_id')->all())->toContain((int) $asset->getKey());
        };
    }

    $url = route('media.original', ['mediaAsset' => $asset->getKey()]);
    $variantUrl = route('media.variant', ['mediaVariant' => $variant->getKey()]);

    $this->get($url)->assertNotFound();
    $this->get($variantUrl)->assertNotFound();

    $previewOriginal = route('preview.media.original', ['mediaAsset' => $asset->getKey()]);
    $previewVariant = route('preview.media.variant', ['mediaVariant' => $variant->getKey()]);

    // Working media remains private even when the actual original and variant
    // files exist. Signing in as an ordinary user is not sufficient.
    Auth::guard('web')->logout();
    $this->get($previewOriginal)->assertNotFound();
    $this->get($previewVariant)->assertNotFound();

    $this->actingAs(User::factory()->create(), 'web');
    $this->get($previewOriginal)->assertNotFound();
    $this->get($previewVariant)->assertNotFound();

    // Only an administrator may inspect the Working media before Commit.
    $this->actingAs($actor, 'web');
    $this->get($previewOriginal)
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-store, private');
    $this->get($previewVariant)->assertOk();

    $publication = app(PublicationService::class);
    expect($publication->commit($actor))->not->toBeNull();

    // Committed content is public to guests, not merely visible to the
    // administrator who authored the draft.
    Auth::guard('web')->logout();
    $this->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
    $this->get($variantUrl)->assertOk()->assertHeader('Content-Type', 'image/webp');

    $this->actingAs($actor, 'web');

    // An editorial change must not leak before the next explicit Commit.
    $hideReference();
    $this->get($url)->assertOk();
    $this->get($variantUrl)->assertOk();

    expect($publication->commit($actor))->not->toBeNull();
    Auth::guard('web')->logout();

    if ($hideLastReference !== null) {
        // The Custom Page reference is hidden, but the selected Hero still
        // authorizes the same image independently.
        $this->get($url)->assertOk();
        $this->get($variantUrl)->assertOk();
        $this->actingAs($actor, 'web');
        $hideLastReference();
        $this->get($url)->assertOk();
        $this->get($variantUrl)->assertOk();
        expect($publication->commit($actor))->not->toBeNull();
        Auth::guard('web')->logout();
    }

    $this->get($url)->assertNotFound();
    $this->get($variantUrl)->assertNotFound();

    // Removing the public reference does not delete the underlying stored file.
    Storage::disk(config('media.disk'))->assertExists($originalKey);
    Storage::disk(config('media.disk'))->assertExists($variantKey);
    // Removing the Site Icon selection drops its Working reference entirely;
    // hidden components and inactive Hero members retain their references.
    expect(app(MediaReferenceQuery::class)->isReferenced($asset))->toBe($reference !== 'site-icon');
})->with([
    'root image hidden directly' => ['root'],
    'published image inside a hidden Layout' => ['layout'],
    'cover of a published entry in an unpublished embedded Blog' => ['embedded-blog'],
    'image in a disabled Exhibition description' => ['exhibition-description'],
    'removed site icon selection' => ['site-icon'],
    'disabled direct Hero media member' => ['hero-member'],
    'shared page and Hero image until the last active source is removed' => ['shared-hero'],
]);

it('publishes a native rich-text video snapshot but never exposes an unused reusable constant', function (): void {
    Storage::fake('public-rich-video-test');
    config(['media.disk' => 'public-rich-video-test']);

    $key = 'originals/reusable-clip.mp4';
    Storage::disk(config('media.disk'))->put($key, 'synthetic-video');
    $asset = MediaAsset::query()->create([
        'storage_key' => $key,
        'original_filename' => 'reusable-clip.mp4',
        'mime_type' => 'video/mp4',
        'byte_size' => strlen('synthetic-video'),
        'sha256' => hash('sha256', 'synthetic-video'),
        'state' => 'available',
        'alt_text' => 'A studio clip',
    ]);
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $general = app(AdminSettingsService::class);
    $general->updatePublicContent(PublicContentSetting::general(), ['text_constants' => [[
        'id' => (string) Str::uuid(),
        'type' => 'video',
        'name' => 'Studio clip',
        'value' => (string) $asset->getKey(),
    ]]]);
    $reference = app(MediaReferenceQuery::class);
    expect($reference->isReferenced($asset))->toBeTrue();
    $publication = app(PublicationService::class);
    $original = route('media.original', ['mediaAsset' => $asset]);
    expect($publication->commit($actor))->not->toBeNull();
    $this->get($original)->assertNotFound();

    $editor = app(SiteSectionEditorialService::class);
    $page = $editor->createCustomPage('Clip', 'rich-text-clip');
    $settings = $page->customPageSetting()->firstOrFail();
    $settings->update(['blocks' => [[
        'type' => 'text',
        'published' => true,
        'body' => '<div data-artist-video-id="'.$asset->getKey().'"></div>',
    ]]]);
    $editor->updatePlacement($page, 'published', null);
    $general->updatePublicContent(PublicContentSetting::general(), ['text_constants' => []]);
    $reference->forgetContentReferences();
    expect($reference->isReferenced($asset))->toBeTrue();
    $this->get($original)->assertNotFound();

    expect($publication->commit($actor))->not->toBeNull();
    $this->get($original)->assertOk()->assertHeader('Content-Type', 'video/mp4');
    $this->get('/rich-text-clip')->assertOk()
        ->assertSee('<video', escape: false)
        ->assertSee(e($original), escape: false)
        ->assertSee('aria-label="A studio clip"', escape: false);
});
