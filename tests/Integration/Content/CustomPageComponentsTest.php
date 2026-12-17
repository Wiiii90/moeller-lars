<?php

use App\Domain\Content\CustomPageComponentPageService;
use App\Domain\Content\CustomPageEditorialService;
use App\Domain\Content\CustomPageEmbeddedContent;
use App\Domain\Content\PublicLegalContent;
use App\Domain\Content\SafeRichTextRenderer;
use App\Domain\Content\SiteSectionEditorialService;
use App\Models\Artwork;
use App\Models\AuditEvent;
use App\Models\Exhibition;
use App\Models\JournalEntryMedia;
use App\Models\JournalSetting;
use App\Models\CustomPageSetting;
use App\Models\MediaAsset;
use App\Models\PublicContentSetting;
use App\Models\SiteSection;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Validation\ValidationException;
use Illuminate\View\ViewException;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
});

function customPageComponentAsset(string $suffix): MediaAsset
{
    $asset = MediaAsset::query()->create([
        'storage_key' => 'originals/custom-page-component-'.$suffix.'.jpg',
        'original_filename' => 'custom-page-component-'.$suffix.'.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => 4,
        'sha256' => hash('sha256', 'custom-page-component-'.$suffix),
        'state' => 'available',
        'alt_text' => 'Custom page component '.$suffix,
        'width' => 2,
        'height' => 2,
    ]);

    testStoredImageThumbnail($asset);

    return $asset;
}

it('rejects publishing a Custom Page image without a canonical thumbnail', function (): void {
    $section = app(SiteSectionEditorialService::class)->createCustomPage('Missing preview page', 'missing-preview-page');
    $settings = CustomPageSetting::query()->where('site_section_id', $section->getKey())->firstOrFail();
    $asset = customPageComponentAsset('without-preview');
    $asset->variants()->delete();
    $settings->update(['blocks' => [[
        'type' => 'image',
        'published' => true,
        'media_asset_id' => $asset->getKey(),
        'image_decorative' => true,
    ]]]);

    expect(fn () => $settings->fresh()->assertReadyForPublic())
        ->toThrow(ValidationException::class, 'public thumbnail');
});

it('persists component additions, removals and ordering through the editorial service', function (): void {
    $section = app(SiteSectionEditorialService::class)->createCustomPage('Component page', 'component-persistence-page');
    $settings = CustomPageSetting::query()->where('site_section_id', $section->getKey())->firstOrFail();
    $service = app(CustomPageEditorialService::class);
    $asset = customPageComponentAsset('order');
    $layout = CustomPageSetting::layoutBlock(false);

    $service->addBlock($settings, ['type' => 'image', 'published' => false, 'media_asset_id' => $asset->getKey()]);
    $service->addBlock($settings, $layout);
    $service->addBlock($settings, ['type' => 'text', 'published' => false, 'title' => 'Statement', 'body' => 'Persistent text']);
    expect(array_column($settings->fresh()->components(), 'type'))->toBe(['image', 'layout', 'text']);

    expect($service->placeLayoutComponent($settings, $settings->fresh()->components()[2]['id'], 0, 'root'))->toBeTrue();
    expect($service->deleteBlock($settings, 2, 'layout'))->toBeTrue();
    $blocks = $settings->fresh()->components();
    expect(array_column($blocks, 'type'))->toBe(['text', 'image'])
        ->and($blocks[0]['body'])->toBe('Persistent text')
        ->and($blocks[1]['media_asset_id'])->toBe((int) $asset->getKey());
});

it('retains a published Contact Form child without a retired form state', function (): void {
    $section = app(SiteSectionEditorialService::class)->createCustomPage('Contact contract', 'contact-component-page');
    $settings = CustomPageSetting::query()->where('site_section_id', $section->getKey())->firstOrFail();

    $settings->update(['blocks' => [[
        'type' => 'contact',
        'children' => [['type' => 'contact_form', 'published' => true]],
    ]]]);

    $block = $settings->fresh()->components()[0];
    expect($settings->fresh()->contactChildren($block)[0]['published'])->toBeTrue();
});

it('accepts external HTTP image sources in Custom Page rich text without fetching them', function (): void {
    $section = app(SiteSectionEditorialService::class)->createCustomPage('External image contract', 'external-image-component-page');
    $settings = CustomPageSetting::query()->where('site_section_id', $section->getKey())->firstOrFail();
    $body = "![](https://images.example.com/work.jpg)\n\n![](http://images.example.com/archive.jpg)";

    $settings->update(['blocks' => [['type' => 'text', 'body' => $body]]]);
    $settings->fresh()->assertReadyForPublic();

    $rendered = (string) app(SafeRichTextRenderer::class)->render($body);
    expect($rendered)->toContain('src="https://images.example.com/work.jpg"')
        ->and($rendered)->toContain('src="http://images.example.com/archive.jpg"');
});

it('stores decorative images and authored biographical text in separate Layout areas', function (): void {
    $section = app(SiteSectionEditorialService::class)->createCustomPage('About artist', 'about-artist-components');
    $settings = CustomPageSetting::query()->where('site_section_id', $section->getKey())->firstOrFail();
    $asset = customPageComponentAsset('decorative');
    $layout = CustomPageSetting::layoutBlock(true);
    [$left, $right] = array_column($layout['areas'], 'id');
    $body = '<p>1989: Born in Hamburg</p><p>Lives and works in Hamburg</p>';

    $settings->update(['blocks' => [
        $layout,
        ['type' => 'image', 'media_asset_id' => $asset->getKey(), 'image_decorative' => true, 'layout_area_id' => $left],
        ['type' => 'text', 'title' => 'Curriculum Vitae', 'body' => $body, 'layout_area_id' => $right],
    ]]);

    $settings->fresh()->assertReadyForPublic();
    $projected = CustomPageSetting::layoutProjection($settings->fresh()->components());
    expect($projected)->toHaveCount(1)
        ->and($projected[0]['areas'][0]['blocks'][0]['image_decorative'])->toBeTrue()
        ->and($projected[0]['areas'][1]['blocks'][0]['body'])->toBe($body);
});

it('rejects invalid Layout membership and cyclic nesting without changing the saved document', function (): void {
    $section = app(SiteSectionEditorialService::class)->createCustomPage('Layout composition', 'layout-composition');
    $settings = CustomPageSetting::query()->where('site_section_id', $section->getKey())->firstOrFail();
    $outer = CustomPageSetting::layoutBlock(false);
    $inner = CustomPageSetting::layoutBlock(false);
    $inner['layout_area_id'] = $outer['areas'][0]['id'];
    $before = $settings->fresh()->components();
    expect(fn () => $settings->update(['blocks' => [$outer, $inner]]))
        ->toThrow(ValidationException::class);
    expect($settings->fresh()->components())->toBe($before);
});

it('preserves the existing disclaimer component while rendering separately authored legal sections', function (): void {
    $section = app(SiteSectionEditorialService::class)->createCustomPage('Artist legal', 'artist-legal');
    $settings = CustomPageSetting::query()->where('site_section_id', $section->getKey())->firstOrFail();
    $settings->update(['blocks' => [['type' => 'legal_disclaimer', 'published' => true]]]);

    expect($settings->fresh()->components()[0]['type'])->toBe('legal_disclaimer');

    $general = PublicContentSetting::general();
    $general->update([
        'legal_imprint' => "Artist\nStreet 3",
        'legal_privacy' => 'Data processing',
        'legal_usage_rights' => 'No AI training',
        'legal_disclaimer' => 'Archived external links notice',
    ]);

    $sections = PublicLegalContent::sections($general);
    expect(array_column($sections, 'slug'))->toBe([
        'imprint', 'privacy', 'copyright-ai', 'external-links',
    ]);

    $general->update(['legal_privacy' => null]);
    expect(array_column(PublicLegalContent::sections($general), 'slug'))
        ->toBe(['imprint', 'copyright-ai', 'external-links']);
});

it('renders legal copy as escaped disclosures and omits unpublished or blank content', function (): void {
    $generalSettings = new PublicContentSetting;
    $generalSettings->setRawAttributes([
        'legal_imprint' => "Line A\nLine B",
        'legal_privacy' => '<script>alert(1)</script>',
        'legal_usage_rights' => null,
        'legal_disclaimer' => 'External notes',
    ], true);
    $blocks = [['type' => 'legal_disclaimer', 'published' => true]];
    $assets = collect();
    $media = null;
    $label = 'About Artist';
    $isHome = false;
    $isPreview = false;
    $componentSettings = new CustomPageSetting;
    $richText = app(SafeRichTextRenderer::class);
    $viewData = compact('generalSettings', 'blocks', 'assets', 'media', 'label', 'isHome', 'isPreview', 'componentSettings', 'richText');

    expect(fn () => Blade::render("@include('pages.partials.component-sequence')", $viewData))
        ->toThrow(ViewException::class, 'Unsupported rich-text syntax.');
    $generalSettings->setAttribute('legal_privacy', 'Privacy & safety');

    $html = Blade::render(
        "@include('pages.partials.component-sequence')",
        compact('generalSettings', 'blocks', 'assets', 'media', 'label', 'isHome', 'isPreview', 'componentSettings', 'richText'),
    );

    expect($html)->toContain('>Legal Disclaimer</h2>')
        ->toContain('id="legal-imprint"')
        ->toContain('id="legal-privacy"')
        ->toContain('id="legal-external-links"')
        ->not->toContain('id="legal-copyright-ai"')
        ->toContain('Line A<br>')
        ->toContain('Line B</p>')
        ->toContain('Privacy &amp; safety')
        ->not->toContain('<script>alert(1)</script>')
        ->toContain('<details')
        ->not->toContain('data-legal-section');

    $blocks = [['type' => 'legal_disclaimer', 'published' => false]];
    $hidden = Blade::render(
        "@include('pages.partials.component-sequence')",
        compact('generalSettings', 'blocks', 'assets', 'media', 'label', 'isHome', 'isPreview', 'componentSettings', 'richText'),
    );
    expect($hidden)->not->toContain('legal-imprint');

    $blocks = [['type' => 'legal_disclaimer', 'published' => true]];
    foreach (['legal_imprint', 'legal_privacy', 'legal_usage_rights', 'legal_disclaimer'] as $field) {
        $generalSettings->setAttribute($field, null);
    }
    $empty = Blade::render(
        "@include('pages.partials.component-sequence')",
        compact('generalSettings', 'blocks', 'assets', 'media', 'label', 'isHome', 'isPreview', 'componentSettings', 'richText'),
    );
    expect($empty)->not->toContain('custom-page__legal-sections');
});

it('releases a component to the page without losing content or unrelated siblings', function (): void {
    $section = app(SiteSectionEditorialService::class)->createCustomPage('Drag content', 'drag-content');
    $settings = CustomPageSetting::query()->where('site_section_id', $section->getKey())->firstOrFail();
    $layout = CustomPageSetting::layoutBlock(false);
    $area = $layout['areas'][0]['id'];
    $settings->update(['blocks' => [
        $layout,
        ['type' => 'text', 'title' => 'Before', 'body' => 'Before'],
        ['type' => 'text', 'title' => 'Biography', 'body' => 'Undated biography'],
        ['type' => 'text', 'title' => 'After', 'body' => 'After'],
    ]]);
    $before = $settings->fresh()->components();
    $service = app(CustomPageEditorialService::class);
    expect($service->placeLayoutComponent($settings, $before[2]['id'], 0, $area))->toBeTrue();
    $nested = $settings->fresh()->components();
    expect($nested)->toEqual([$before[0], [...$before[2], 'layout_area_id' => $area], $before[1], $before[3]]);

    expect($service->placeLayoutComponent($settings, $before[2]['id'], 2, 'root'))->toBeTrue();
    expect($settings->fresh()->components())->toBe($before);

    // Replayed or stale drag payloads identify the saved component, never
    // whichever component happens to occupy its former numeric index.
    $auditCount = AuditEvent::query()->count();
    expect($service->placeLayoutComponent($settings, $before[2]['id'], 2, 'root'))->toBeFalse();
    expect(fn () => $service->placeLayoutComponent($settings, 'missing-component-id', 0, 'root'))
        ->toThrow(ValidationException::class, 'This component changed.');
    expect($settings->fresh()->components())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($auditCount);
});

it('sorts components within a Layout area while preserving publication and other areas', function (): void {
    $section = app(SiteSectionEditorialService::class)->createCustomPage('Area order', 'area-order');
    $settings = CustomPageSetting::query()->where('site_section_id', $section->getKey())->firstOrFail();
    $layout = CustomPageSetting::layoutBlock(true);
    [$left, $right] = array_column($layout['areas'], 'id');
    $settings->update(['blocks' => [
        $layout,
        ['type' => 'text', 'published' => true, 'title' => 'First', 'body' => 'A', 'layout_area_id' => $left],
        ['type' => 'text', 'published' => false, 'title' => 'Second', 'body' => 'B', 'layout_area_id' => $left],
        ['type' => 'text', 'title' => 'Outside', 'body' => 'C', 'layout_area_id' => $right],
    ]]);
    $service = app(CustomPageEditorialService::class);
    expect($service->placeLayoutComponent($settings, $settings->fresh()->components()[2]['id'], 0, $left))->toBeTrue();

    $areas = CustomPageSetting::layoutProjection($settings->fresh()->components())[0]['areas'];
    expect(array_column($areas[0]['blocks'], 'name'))->toBe(['Second', 'First'])
        ->and($areas[0]['blocks'][0]['published'])->toBeFalse()
        ->and(array_column($areas[1]['blocks'], 'name'))->toBe(['Outside']);
});

it('moves components between Layout areas without changing unrelated content', function (): void {
    $section = app(SiteSectionEditorialService::class)->createCustomPage('Area placement', 'area-placement');
    $settings = CustomPageSetting::query()->where('site_section_id', $section->getKey())->firstOrFail();
    $layout = CustomPageSetting::layoutBlock(true);
    [$left, $right] = array_column($layout['areas'], 'id');
    $settings->update(['blocks' => [
        $layout,
        ['type' => 'text', 'title' => 'Biography', 'body' => 'Text', 'layout_area_id' => $left],
        ['type' => 'text', 'title' => 'Unchanged', 'body' => 'Middle'],
        ['type' => 'text', 'title' => 'Second column', 'body' => 'Existing', 'layout_area_id' => $right],
    ]]);
    $before = $settings->fresh()->components();
    expect(app(CustomPageEditorialService::class)->placeLayoutComponent($settings, $before[1]['id'], 1, $right))->toBeTrue();
    $blocks = $settings->fresh()->components();
    expect($blocks)->toBe([$before[0], $before[2], $before[3], array_replace($before[1], ['layout_area_id' => $right])]);

    $areas = CustomPageSetting::layoutProjection($blocks)[0]['areas'];
    expect($areas[0]['blocks'])->toBe([])
        ->and(array_column($areas[1]['blocks'], 'name'))->toBe(['Second column', 'Biography']);
});

it('persists Empty Space dimensions without a heading and rejects invalid heights atomically', function (): void {
    $section = app(SiteSectionEditorialService::class)
        ->createCustomPage('Spacer composition', 'spacer-composition');
    $settings = CustomPageSetting::query()
        ->where('site_section_id', $section->getKey())->firstOrFail();

    $settings->update(['blocks' => [[
        'type' => 'empty_space', 'name' => 'Between sections',
        'published' => false, 'height' => 48, 'unit' => 'vh',
    ]]]);
    $saved = $settings->fresh()->components()[0];
    expect($saved['type'])->toBe('empty_space')
        ->and($saved['height'])->toBe(48)
        ->and($saved['unit'])->toBe('vh')
        ->and($saved['published'])->toBeFalse()
        ->and($settings->fresh()->componentHeadingVisible($saved))->toBeFalse();

    $settings->update(['blocks' => [['type' => 'empty_space', 'published' => true]]]);
    $defaults = $settings->fresh()->components();
    expect($defaults[0]['height'])->toBe(CustomPageSetting::DEFAULT_SPACE_HEIGHT)
        ->and($defaults[0]['unit'])->toBe(CustomPageSetting::DEFAULT_SPACE_UNIT);

    foreach ([
        ['height' => 0, 'unit' => 'px'],
        ['height' => 2001, 'unit' => 'px'],
        ['height' => 101, 'unit' => 'vh'],
        ['height' => '1.5', 'unit' => 'vh'],
        ['height' => 20, 'unit' => 'rem'],
    ] as $invalid) {
        expect(fn () => $settings->update(['blocks' => [[
            'type' => 'empty_space', ...$invalid,
        ]]]))->toThrow(ValidationException::class);
        expect($settings->fresh()->components())->toBe($defaults);
    }
});

it('creates an owned native child page for every embedded complete template and refuses foreign reassignment', function (string $componentType, string $pageType, string $template): void {
    $section = app(SiteSectionEditorialService::class)
        ->createCustomPage('Embedded '.$componentType, 'embedded-'.str_replace('_', '-', $componentType));
    $settings = CustomPageSetting::query()
        ->where('site_section_id', $section->getKey())->firstOrFail();
    $service = app(CustomPageEditorialService::class);
    $ownedPages = app(CustomPageComponentPageService::class);
    $name = 'Original '.$componentType;

    expect($service->addBlock($settings, [
        'type' => $componentType, 'name' => $name, 'published' => false,
    ]))->toBeTrue();

    $block = $settings->fresh()->components()[0];
    $pageId = $block['page_id'];
    $child = SiteSection::query()->findOrFail($pageId);
    $slug = $child->getAttribute('slug');

    expect($block['type'])->toBe($componentType)
        ->and($block['name'])->toBe($name)
        ->and($child->getAttribute('type'))->toBe($pageType)
        ->and($child->getAttribute('template'))->toBe($template)
        ->and((int) $child->getAttribute('parent_id'))->toBe((int) $section->getKey())
        ->and($child->getAttribute('state'))->toBe('hidden')
        ->and($ownedPages->resolve($settings->fresh(), $block)->getKey())->toBe($child->getKey());

    // Every template keeps its own canonical editor and immutable slug.
    $renamed = [...$block, 'name' => 'Renamed '.$componentType, 'published' => true];
    expect($service->updateBlock($settings, 0, $componentType, $renamed))->toBeTrue();
    expect($child->refresh()->getAttribute('title'))->toBe('Renamed '.$componentType)
        ->and($child->getAttribute('state'))->toBe('published')
        ->and($child->getAttribute('slug'))->toBe($slug)
        ->and($settings->fresh()->components()[0]['page_id'])->toBe($pageId);

    $renderer = app(CustomPageEmbeddedContent::class);
    $owner = $settings->fresh();
    $publishedBlock = $owner->components()[0];
    $other = app(SiteSectionEditorialService::class)->createCustomPage('Foreign '.$componentType, 'foreign-'.str_replace('_', '-', $componentType));
    $otherSettings = $other->customPageSetting()->firstOrFail();
    expect($renderer->assertValid($publishedBlock, true, $owner)?->getKey())->toBe($pageId)
        ->and($renderer->presentation($publishedBlock, $owner)['section']->getKey())->toBe($pageId)
        ->and($renderer->presentation($publishedBlock, $otherSettings))->toBeNull()
        ->and($renderer->presentation([...$publishedBlock, 'page_id' => $pageId + 99999], $owner))->toBeNull();

    // Repeating the exact same edit is a no-op, not another publication edit.
    expect($service->updateBlock(
        $settings, 0, $componentType, $settings->fresh()->components()[0],
    ))->toBeFalse();

    $before = $settings->fresh()->components();
    expect(fn () => $service->updateBlock($settings, 0, $componentType, [
        ...$before[0], 'page_id' => $pageId + 99999,
    ]))->toThrow(ValidationException::class, 'A component cannot be reassigned to another Page.');
    expect($settings->fresh()->components())->toBe($before)
        ->and($child->refresh()->getAttribute('title'))->toBe('Renamed '.$componentType);

    expect(fn () => $service->addBlock($settings, [
        'type' => $componentType, 'name' => 'Borrowed page', 'page_id' => $pageId,
    ]))->toThrow(ValidationException::class, 'A new component creates its own child Page.');
    expect($settings->fresh()->components())->toBe($before);
    expect($service->updateBlock($settings, 0, $componentType, [...$before[0], 'published' => false]))->toBeTrue();
    $owner = $settings->fresh();
    $hiddenBlock = $owner->components()[0];
    expect($renderer->assertValid($hiddenBlock, false, $owner)?->getKey())->toBe($pageId)
        ->and($renderer->presentation($hiddenBlock, $owner))->toBeNull()
        ->and(fn () => $renderer->assertValid($hiddenBlock, true, $owner))->toThrow(ValidationException::class);
})->with([
    'standard Gallery' => ['gallery', 'gallery', 'standard'],
    'Hero Artworks' => ['hero_artworks', 'gallery', 'hero_artworks'],
    'Blog' => ['blog', 'journal', 'blog'],
    'Exhibitions' => ['exhibitions', 'journal', 'exhibitions'],
]);

it('refuses to delete an embedded Gallery while it still owns an Artwork and permits explicit safe removal', function (): void {
    $section = app(SiteSectionEditorialService::class)
        ->createCustomPage('Protected embedded Gallery', 'protected-embedded-gallery');
    $settings = CustomPageSetting::query()
        ->where('site_section_id', $section->getKey())->firstOrFail();
    $service = app(CustomPageEditorialService::class);
    $service->addBlock($settings, [
        'type' => 'gallery', 'published' => false, 'name' => 'Gallery with Artwork',
    ]);

    $component = $settings->fresh()->components()[0];
    $child = SiteSection::query()->findOrFail($component['page_id']);
    $gallery = $child->artworkCategory()->firstOrFail();
    $artwork = Artwork::query()->create([
        'artwork_category_id' => $gallery->getKey(),
        'slug' => 'protected-embedded-work',
        'title' => 'Protected embedded work',
        'state' => 'draft',
        'position' => 0,
    ]);

    $auditBefore = AuditEvent::query()->count();
    expect(fn () => $service->deleteBlock($settings, 0, 'gallery'))
        ->toThrow(ValidationException::class, 'This Gallery cannot be deleted while it is public or owns artwork or submenu Galleries.');
    expect($settings->fresh()->components())->toBe([$component])
        ->and(SiteSection::query()->whereKey($child->getKey())->exists())->toBeTrue()
        ->and(Artwork::query()->whereKey($artwork->getKey())->exists())->toBeTrue()
        ->and(AuditEvent::query()->count())->toBe($auditBefore);

    // Emptying the child Gallery explicitly permits deletion of only its
    // owned Page/Category. No sibling or independent Page is affected.
    $artwork->delete();
    expect($service->deleteBlock($settings, 0, 'gallery'))->toBeTrue();
    expect($settings->fresh()->components())->toBe([])
        ->and(SiteSection::query()->whereKey($child->getKey())->exists())->toBeFalse()
        ->and($gallery->newQuery()->whereKey($gallery->getKey())->exists())->toBeFalse();
});

it('validates changed component edits and keeps unchanged edits silent', function (): void {
    $section = app(SiteSectionEditorialService::class)->createCustomPage('Edit validation', 'edit-validation');
    $settings = CustomPageSetting::query()->where('site_section_id', $section->getKey())->firstOrFail();
    $service = app(CustomPageEditorialService::class);
    $service->addBlock($settings, ['type' => 'text', 'published' => false, 'body' => 'Original']);
    $block = $settings->fresh()->components()[0];
    $before = AuditEvent::query()->count();

    expect($service->updateBlock($settings, 0, 'text', $block))->toBeFalse()
        ->and(AuditEvent::query()->count())->toBe($before);
    expect(fn () => $service->updateBlock($settings, 0, 'text', [...$block, 'layout_area_id' => 'missing-area']))
        ->toThrow(ValidationException::class);
    expect($settings->fresh()->components()[0])->toBe($block)
        ->and(AuditEvent::query()->count())->toBe($before);

    expect($service->updateBlock($settings, 0, 'text', [...$block, 'body' => 'Edited']))->toBeTrue()
        ->and($settings->fresh()->components()[0]['body'])->toBe('Edited')
        ->and(AuditEvent::query()->count())->toBe($before + 1);
});

it('references an existing Exhibitions Page without taking ownership or changing its publication', function (): void {
    $sections = app(SiteSectionEditorialService::class);
    $source = $sections->createJournal('Source exhibitions', 'source-exhibitions', 'exhibitions');
    $host = $sections->createCustomPage('CV and exhibitions', 'cv-and-exhibitions');
    $settings = $host->customPageSetting()->firstOrFail();
    $editor = app(CustomPageEditorialService::class);
    $editor->addBlock($settings, [
        'type' => 'exhibitions', 'published' => true, 'reference_page_id' => (int) $source->getKey(),
    ]);

    $settings->refresh();
    expect($settings->componentPageIds())->toBe([])
        ->and($source->fresh()->getAttribute('parent_id'))->toBeNull()
        ->and($source->fresh()->getAttribute('state'))->toBe('hidden');
    $block = $settings->components()[0];
    $renderer = app(CustomPageEmbeddedContent::class);
    expect($renderer->presentation($block, $settings))->toBeNull();
    $settings->assertReadyForPublic();

    $sections->updatePlacement($source, 'published', null);
    expect($renderer->presentation($block, $settings)['section']->getKey())->toBe($source->getKey());
    expect(fn () => $sections->deleteConfigurableSection($source))->toThrow(ValidationException::class, 'Remove references');

    $editor->updateBlock($settings, 0, 'exhibitions', [...$block, 'published' => false, 'name' => 'Local heading']);
    $editor->deleteBlock($settings, 0, 'exhibitions');
    expect($source->fresh()->getAttribute('state'))->toBe('published')
        ->and($source->fresh()->getAttribute('title'))->toBe('Source exhibitions');
});

it('copies an Exhibitions source into an independent owned component including states and media links', function (): void {
    $sections = app(SiteSectionEditorialService::class);
    $source = $sections->createJournal('Original exhibitions', 'original-exhibitions', 'exhibitions');
    $asset = customPageComponentAsset('copy-exhibition');
    $entry = Exhibition::query()->create([
        'site_section_id' => $source->getKey(),
        'title' => 'Original exhibition',
        'state' => 'published',
        'starts_on' => '2025-03',
        'gallery_enabled' => true,
    ]);
    JournalEntryMedia::query()->create([
        'exhibition_id' => $entry->getKey(), 'media_asset_id' => $asset->getKey(),
        'role' => JournalEntryMedia::ROLE_GALLERY, 'position' => 1,
    ]);
    Exhibition::query()->create([
        'site_section_id' => $source->getKey(), 'title' => 'Private draft', 'state' => 'draft',
    ]);
    JournalSetting::forSection($source)->update([
        'default_settings_enabled' => true, 'default_image_viewer_enabled' => true,
    ]);
    $host = $sections->createCustomPage('Independent CV', 'independent-cv');
    $settings = $host->customPageSetting()->firstOrFail();
    $editor = app(CustomPageEditorialService::class);
    $editor->addBlock($settings, [
        'type' => 'exhibitions', 'published' => false, 'name' => 'Copied exhibitions',
    ], copyFromPageId: $source->getKey());

    $block = $settings->fresh()->components()[0];
    $copyPage = SiteSection::query()->findOrFail($block['page_id']);
    $copies = Exhibition::query()->where('site_section_id', $copyPage->getKey())->orderBy('id')->get();
    expect($copyPage->getAttribute('parent_id'))->toBe($host->getKey())
        ->and($copyPage->getAttribute('state'))->toBe('hidden')
        ->and($block)->not->toHaveKey('copy_from_page_id')
        ->and($copies->pluck('state')->all())->toBe(['published', 'draft'])
        ->and($copies[0]->getKey())->not->toBe($entry->getKey())
        ->and($copies[0]->mediaUsages()->firstOrFail()->getAttribute('media_asset_id'))->toBe($asset->getKey())
        ->and(JournalSetting::forSection($copyPage)->getAttribute('default_image_viewer_enabled'))->toBeTrue();

    $copies[0]->update(['title' => 'Changed copy']);
    expect($entry->fresh()->getAttribute('title'))->toBe('Original exhibition')
        ->and($source->fresh()->getAttribute('state'))->toBe('hidden');

    $count = SiteSection::query()->count();
    expect(fn () => $editor->addBlock($settings, ['type' => 'blog', 'published' => false], copyFromPageId: $source->getKey()))
        ->toThrow(ValidationException::class, 'same template');
    expect(SiteSection::query()->count())->toBe($count)
        ->and($settings->fresh()->components())->toHaveCount(1);
});
