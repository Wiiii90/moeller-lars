<?php

use App\Domain\Content\CustomPageEditorialService;
use App\Domain\Content\CustomPageEmbeddedContent;
use App\Domain\Content\PublicLegalContent;
use App\Domain\Content\SafeRichTextRenderer;
use App\Domain\Content\SiteSectionEditorialService;
use App\Models\CustomPageSetting;
use App\Models\MediaAsset;
use App\Models\PublicContentSetting;
use App\Models\SiteSection;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    expect($service->placeComponent($settings, '2:text', 0, 'root'))->toBeTrue();
    expect($service->deleteBlock($settings, 2, 'layout'))->toBeTrue();
    $blocks = $settings->fresh()->components();
    expect(array_column($blocks, 'type'))->toBe(['text', 'image'])
        ->and($blocks[0]['body'])->toBe('Persistent text')
        ->and($blocks[1]['media_asset_id'])->toBe((int) $asset->getKey());
});

it('defaults Contact Form presentation to enabled when child state is absent', function (): void {
    $section = app(SiteSectionEditorialService::class)->createCustomPage('Contact contract', 'contact-component-page');
    $settings = CustomPageSetting::query()->where('site_section_id', $section->getKey())->firstOrFail();

    $settings->update(['blocks' => [[
        'type' => 'contact',
        'children' => [['type' => 'contact_form', 'published' => true]],
    ]]]);

    $block = $settings->fresh()->components()[0];
    expect($settings->fresh()->contactChildren($block)[0]['form_state'])->toBe('enabled');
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
    $settings->update(['blocks' => [$outer, $inner]]);
    $before = $settings->fresh()->components();
    $service = app(CustomPageEditorialService::class);

    expect(fn () => $service->placeLayoutComponent($settings, '0:layout', 0, $inner['areas'][0]['id']))
        ->toThrow(ValidationException::class);
    expect(fn () => $service->placeLayoutComponent($settings, '1:layout', 0, 'missing-area'))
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

    $html = Blade::render(
        "@include('pages.partials.component-sequence')",
        compact('generalSettings', 'blocks', 'assets', 'media', 'label', 'isHome', 'isPreview'),
    );

    expect($html)->toContain('>Legal Disclaimer</h2>')
        ->toContain('id="legal-imprint"')
        ->toContain('id="legal-privacy"')
        ->toContain('id="legal-external-links"')
        ->not->toContain('id="legal-copyright-ai"')
        ->toContain("Line A\nLine B")
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->not->toContain('<script>alert(1)</script>')
        ->toContain('<details');

    $blocks = [['type' => 'legal_disclaimer', 'published' => false]];
    $hidden = Blade::render(
        "@include('pages.partials.component-sequence')",
        compact('generalSettings', 'blocks', 'assets', 'media', 'label', 'isHome', 'isPreview'),
    );
    expect($hidden)->not->toContain('legal-imprint');

    $blocks = [['type' => 'legal_disclaimer', 'published' => true]];
    foreach (['legal_imprint', 'legal_privacy', 'legal_usage_rights', 'legal_disclaimer'] as $field) {
        $generalSettings->setAttribute($field, null);
    }
    $empty = Blade::render(
        "@include('pages.partials.component-sequence')",
        compact('generalSettings', 'blocks', 'assets', 'media', 'label', 'isHome', 'isPreview'),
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
    expect($service->placeLayoutComponent($settings, '2:text', 0, $area))->toBeTrue();
    $nested = $settings->fresh()->components();
    expect($nested)->toBe([$before[0], [...$before[2], 'layout_area_id' => $area], $before[1], $before[3]]);

    expect($service->placeLayoutComponent($settings, '1:text', 2, 'root'))->toBeTrue();
    expect($settings->fresh()->components())->toBe($before);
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
    expect($service->placeLayoutComponent($settings, '2:text', 0, $left))->toBeTrue();

    $areas = CustomPageSetting::layoutProjection($settings->fresh()->components())[0]['areas'];
    expect(array_column($areas[0]['blocks'], 'title'))->toBe(['Second', 'First'])
        ->and($areas[0]['blocks'][0]['published'])->toBeFalse()
        ->and(array_column($areas[1]['blocks'], 'title'))->toBe(['Outside']);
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
    expect(app(CustomPageEditorialService::class)->placeLayoutComponent($settings, '1:text', 1, $right))->toBeTrue();
    $blocks = $settings->fresh()->components();
    expect($blocks)->toBe([$before[0], $before[2], $before[3], array_replace($before[1], ['layout_area_id' => $right])]);

    $areas = CustomPageSetting::layoutProjection($blocks)[0]['areas'];
    expect($areas[0]['blocks'])->toBe([])
        ->and(array_column($areas[1]['blocks'], 'title'))->toBe(['Second column', 'Biography']);
});

it('reuses the validated embedded Page in presentation without relaxing its ownership or publication checks', function (): void {
    $sections = app(SiteSectionEditorialService::class);
    $owner = $sections->createCustomPage('Embedded presentation owner', 'embedded-presentation-owner');
    $other = $sections->createCustomPage('Other presentation owner', 'other-presentation-owner');
    $settings = CustomPageSetting::query()->where('site_section_id', $owner->getKey())->firstOrFail();
    $otherSettings = CustomPageSetting::query()->where('site_section_id', $other->getKey())->firstOrFail();
    app(CustomPageEditorialService::class)->addBlock($settings, [
        'type' => 'blog', 'published' => true, 'name' => 'Embedded Blog',
    ]);
    $settings = $settings->fresh();
    $block = $settings->components()[0];
    $renderer = app(CustomPageEmbeddedContent::class);

    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $presentation = $renderer->presentation($block, $settings);
        $identityReads = collect(DB::getQueryLog())->filter(static function (array $query): bool {
            return str_contains($query['query'], 'from "site_sections"')
                && str_contains($query['query'], '"parent_id" =')
                && str_contains($query['query'], '"template" =');
        });
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($identityReads)->toHaveCount(1)
        ->and($presentation['section']->getKey())->toBe($block['page_id'])
        ->and($presentation['posts'])->toBeEmpty()
        ->and($renderer->presentation($block, $otherSettings))->toBeNull()
        ->and($renderer->presentation([...$block, 'type' => 'exhibitions'], $settings))->toBeNull()
        ->and($renderer->presentation([...$block, 'page_id' => 0], $settings))->toBeNull();

    $child = SiteSection::query()->findOrFail($block['page_id']);
    $sections->updatePlacement($child, 'hidden', (int) $owner->getKey());

    expect($renderer->assertValid($block, false, $settings)?->getKey())->toBe($child->getKey())
        ->and($renderer->presentation($block, $settings))->toBeNull()
        ->and(fn () => $renderer->assertValid($block, true, $settings))->toThrow(ValidationException::class);
});
