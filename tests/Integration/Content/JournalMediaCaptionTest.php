<?php

use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\JournalMediaRenderer;
use App\Domain\Content\SafeRichTextRenderer;
use App\Domain\Content\SiteSectionEditorialService;
use App\Http\Middleware\SecurityHeaders;
use App\Models\JournalEntryMedia;
use App\Models\JournalSetting;
use App\Models\MediaAsset;
use App\Models\PublicContentSetting;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

function journalImageUsage(): array
{
    $asset = MediaAsset::query()->create([
        'storage_key' => 'originals/blog-caption.jpg',
        'original_filename' => 'blog-caption.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => 10,
        'sha256' => hash('sha256', 'caption-original'),
        'state' => 'available',
        'alt_text' => 'An authored image',
        'credit' => 'Photograph by Studio',
        'copyright_notice_mode' => MediaAsset::COPYRIGHT_INHERIT,
    ]);
    testStoredImageThumbnail($asset);

    $usage = new JournalEntryMedia;
    $usage->setRelation('mediaAsset', $asset);

    return [$asset, $usage];
}

it('keeps authored image credits visible when Blog copyright captions are suppressed', function (): void {
    PublicContentSetting::general()->update([
        'default_media_copyright_notice' => 'Inherited studio copyright',
    ]);

    [$asset, $usage] = journalImageUsage();
    $renderer = app(JournalMediaRenderer::class);

    $blogCaption = $renderer->render($usage, includeInheritedCopyright: false, includeCopyrightNotice: false)->toHtml();
    expect($blogCaption)->toContain('Photograph by Studio')
        ->not->toContain('Inherited studio copyright');

    $hiddenCaption = $renderer->render($usage, showCaption: false, enableViewer: true)->toHtml();
    expect($hiddenCaption)->not->toContain('<figcaption>', 'Photograph by Studio', 'Inherited studio copyright')
        ->toContain('alt="An authored image"', 'data-viewer-alt="An authored image"');
    expect($asset->fresh()->credit)->toBe('Photograph by Studio');

    $regularCaption = $renderer->render($usage)->toHtml();
    expect($regularCaption)->toContain('Photograph by Studio')
        ->toContain('Inherited studio copyright');

    $asset->update([
        'copyright_notice_mode' => MediaAsset::COPYRIGHT_OVERRIDE,
        'copyright_notice' => 'Artwork-specific copyright',
    ]);

    $overrideCaption = $renderer->render($usage, includeInheritedCopyright: false)->toHtml();
    expect($overrideCaption)->toContain('Photograph by Studio')
        ->toContain('Artwork-specific copyright')
        ->not->toContain('Inherited studio copyright');

    // A Blog-only copyright suppression also hides explicit overrides,
    // but never deletes the separate authored credit.
    $hiddenCopyright = $renderer->render($usage, includeInheritedCopyright: false, includeCopyrightNotice: false)->toHtml();
    expect($hiddenCopyright)->toContain('Photograph by Studio')
        ->not->toContain('Artwork-specific copyright');

    $asset->update(['copyright_notice_mode' => MediaAsset::COPYRIGHT_NONE]);
    $noNotice = $renderer->render($usage)->toHtml();
    expect($noNotice)->toContain('Photograph by Studio')
        ->not->toContain('Inherited studio copyright')
        ->not->toContain('Artwork-specific copyright');
});

it('enables the Journal image viewer for opted-in media and Rich Text', function (): void {
    [$asset, $usage] = journalImageUsage();
    $renderer = app(JournalMediaRenderer::class);

    $plain = $renderer->render($usage)->toHtml();
    $interactive = $renderer->render($usage, enableViewer: true)->toHtml();
    expect($plain)->not->toContain('data-artwork-viewer-trigger')
        ->and($interactive)->toContain('data-artwork-viewer-trigger')
        ->toContain('data-viewer-scope="content"')
        ->toContain('data-viewer-kind="image"')
        ->toContain('aria-label="Enlarge image: An authored image"');

    PublicContentSetting::general()->update(['favicon_media_asset_id' => $asset->getKey()]);
    $body = '<p>Studio notes</p><p><img data-id="'.$asset->getKey().'" alt="Detail view"></p>';
    $rich = $renderer->renderRichText($body)->toHtml();
    expect($rich)->toContain('Studio notes')
        ->toContain('data-artwork-viewer-trigger')
        ->toContain('data-viewer-scope="content"')
        ->toContain('data-viewer-alt="Detail view"');
});

function journalVideoElement(string $markup): DOMElement
{
    $document = new DOMDocument;
    $document->loadHTML($markup, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $video = $document->getElementsByTagName('video')->item(0);

    expect($video)->toBeInstanceOf(DOMElement::class);

    return $video;
}

it('respects per-media video playback controls while keeping the existing default', function (): void {
    $asset = MediaAsset::query()->create([
        'storage_key' => 'originals/journal-video.mp4',
        'original_filename' => 'journal-video.mp4',
        'mime_type' => 'video/mp4',
        'byte_size' => 16,
        'sha256' => hash('sha256', 'journal-video'),
        'state' => 'available',
        'alt_text' => 'Studio motion',
    ]);
    $usage = new JournalEntryMedia;
    $usage->setRelation('mediaAsset', $asset);
    $renderer = app(JournalMediaRenderer::class);

    $default = $renderer->render($usage, enableViewer: true)->toHtml();
    $video = journalVideoElement($default);
    expect($usage->videoControlsEnabled())->toBeTrue()
        ->and($video->hasAttribute('controls'))->toBeTrue()
        ->and($video->hasAttribute('loop'))->toBeTrue()
        ->and($video->hasAttribute('playsinline'))->toBeTrue()
        ->and($video->hasAttribute('data-public-loop-video'))->toBeTrue()
        ->and($video->hasAttribute('muted'))->toBeFalse()
        ->and($default)->not->toContain('data-artwork-viewer-trigger');

    $usage->setAttribute('video_controls_enabled', false);
    $disabled = $renderer->render($usage, enableViewer: true)->toHtml();
    expect($usage->videoControlsEnabled())->toBeFalse()
        ->and(journalVideoElement($disabled)->hasAttribute('controls'))->toBeFalse();

    $usage->setAttribute('video_controls_enabled', true);
    expect(journalVideoElement($renderer->render($usage)->toHtml())->hasAttribute('controls'))->toBeTrue();
    $address = e(route('media.original', ['mediaAsset' => $asset]));
    $html = $renderer->render($usage, showCaption: false, enableViewer: true)->toHtml();
    expect($html)->toContain('src="'.$address.'"', 'data-viewer-src="'.$address.'"', 'aria-label="Studio motion"')
        ->not->toContain('<figcaption>');
});

it('renders one public caption below the correct repeated Rich Text image without losing placement', function (): void {
    Storage::fake('rich-text-public-caption');
    config(['media.disk' => 'rich-text-public-caption']);
    [$asset] = journalImageUsage();
    $disk = Storage::disk(config('media.disk'));
    $disk->put($asset->storage_key, str_repeat('o', 10));
    PublicContentSetting::general()->update(['favicon_media_asset_id' => $asset->getKey()]);

    $rich = '<p><img data-id="'.$asset->getKey().'" data-artist-placement="float-left"'
        .' data-artist-caption="Studio &amp; archive" alt="First image"></p>'
        .'<p><img data-id="'.$asset->getKey().'" data-artist-placement="center" alt="Second image"></p>';

    $html = app(SafeRichTextRenderer::class)->render($rich)->toHtml();

    expect(substr_count($html, 'rich-text__image-caption'))->toBe(1)
        ->and(substr_count($html, '<img'))->toBe(2)
        ->and($html)->toContain('rich-text__image--float-left')
        ->toContain('rich-text__image--center')
        ->toContain('Studio &amp; archive')
        ->not->toContain('<script');
    // Both repeated occurrences reserve the canonical thumbnail dimensions.
    preg_match_all('/<img\\b[^>]*>/i', $html, $images);
    foreach ($images[0] as $image) {
        expect($image)->toContain('width="2"', 'height="2"');
    }
    expect($html)->toMatch('/<img[^>]+><span class="rich-text__image-caption">Studio &amp; archive<\/span><\/span>/');
});

it('reserves the validated media dimensions before decoding without introducing inline style attributes', function (): void {
    [$asset, $usage] = journalImageUsage();
    $renderer = app(JournalMediaRenderer::class);
    $variant = $asset->variants()->sole();
    $size = $variant->width.'x'.$variant->height;
    $nonce = 'synthetic-request-nonce';
    request()->attributes->set(SecurityHeaders::STYLE_NONCE_ATTRIBUTE, $nonce);
    try {
        $first = $renderer->render($usage)->toHtml();
        $second = $renderer->render($usage)->toHtml();
        $uncaptioned = $renderer->render($usage, showCaption: false)->toHtml();
        expect($first)->toContain('data-journal-media-size="'.$size.'"', 'width="'.$variant->width.'"', 'height="'.$variant->height.'"')
            ->not->toContain(' style=');
        expect($second)->toBe($first);
        expect($uncaptioned)->not->toContain('data-journal-media-size=', '<figcaption>');
        $styles = view()->yieldPushContent('public-component-styles');
        expect(substr_count($styles, '[data-journal-media-size="'.$size.'"]'))->toBe(1)
            ->and($styles)->toContain('nonce="'.$nonce.'"', '--journal-media-natural-width:'.$variant->width.'px');
    } finally {
        request()->attributes->remove(SecurityHeaders::STYLE_NONCE_ATTRIBUTE);
        view()->flushState();
    }
});

it('resolves Blog video controls from media override, post override, then Journal default', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $section = app(SiteSectionEditorialService::class)->createJournal('Playback Journal', 'playback-journal', 'blog');
    JournalSetting::forSection($section)->update([
        'default_settings_enabled' => true,
        'default_video_controls_enabled' => false,
    ]);
    $service = app(BlogEditorialService::class);
    $inherited = $service->createDraft(['site_section_id' => $section->id, 'title' => 'Inherited playback']);
    $explicit = $service->createDraft([
        'site_section_id' => $section->id, 'title' => 'Explicit playback', 'video_controls_enabled' => true,
    ]);
    $asset = MediaAsset::query()->create([
        'storage_key' => 'originals/blog-playback.mp4',
        'original_filename' => 'blog-playback.mp4',
        'mime_type' => 'video/mp4',
        'byte_size' => 16,
        'sha256' => hash('sha256', 'blog-playback'),
        'state' => 'available',
        'alt_text' => 'Playback motion',
    ]);
    $renderer = app(JournalMediaRenderer::class);
    $usage = new JournalEntryMedia;
    $usage->setRelation('mediaAsset', $asset);
    $usage->setAttribute('blog_post_id', $inherited->id);
    $usage->setAttribute('video_controls_enabled', null);
    expect(journalVideoElement($renderer->render($usage)->toHtml())->hasAttribute('controls'))->toBeFalse();
    $usage->setAttribute('blog_post_id', $explicit->id);
    expect(journalVideoElement($renderer->render($usage)->toHtml())->hasAttribute('controls'))->toBeTrue();
    $usage->setAttribute('video_controls_enabled', false);
    expect(journalVideoElement($renderer->render($usage)->toHtml())->hasAttribute('controls'))->toBeFalse();
    $usage->setAttribute('blog_post_id', $inherited->id);
    $usage->setAttribute('video_controls_enabled', true);
    expect(journalVideoElement($renderer->render($usage)->toHtml())->hasAttribute('controls'))->toBeTrue();
});
