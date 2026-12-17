<?php

use App\Domain\Content\ArtistVideo;
use App\Domain\Content\RichTextDocument;
use App\Domain\Content\RichTextMediaReference;
use App\Domain\Content\SafeRichTextRenderer;
use App\Domain\Content\UnsafeRichTextException;
use App\Filament\Support\RichTextEditorPlugin;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Tests\Support\QualifiedLaravelTestCase;

uses(QualifiedLaravelTestCase::class);

it('treats a video as a self-contained snapshot and direct Storage reference', function (): void {
    $source = '<div data-artist-video-id="87"></div><p>After</p><img data-id="71">';

    expect(RichTextMediaReference::ids($source))->toBe([71, 87])
        ->and(RichTextMediaReference::remove($source, 87))->toBe('<p>After</p><img data-id="71">')
        ->and(RichTextDocument::plainText($source))->toBe('Video After')
        ->and((new ArtistVideo)->renderHTML((object) ['attrs' => (object) ['id' => '87']]))
        ->toBe(['div', ['data-artist-video-id' => '87']]);
});

it('does not authorize a video lookalike inside another attribute', function (): void {
    $source = <<<'HTML'
<div title=' data-artist-video-id="87"'></div><p title='<div data-artist-video-id="89"></div>'></p><!-- <div data-artist-video-id="90"></div> -->
HTML;
    expect(RichTextMediaReference::ids($source))->toBe([]);
});

it('does not accept user-authored media URLs or video atoms in text-only fields', function (): void {
    $renderer = app(SafeRichTextRenderer::class);
    expect(fn () => $renderer->assertValid('<div data-artist-video-id="87"></div>'))
        ->toThrow(UnsafeRichTextException::class)
        ->and(fn () => $renderer->assertValid('<p><video src="https://example.test/clip.mp4"></video></p>', allowEmbeddedMedia: true))
        ->toThrow(UnsafeRichTextException::class)
        ->and(fn () => $renderer->assertValid('<div data-artist-video-id="12">nested content</div>', allowEmbeddedMedia: true))
        ->toThrow(UnsafeRichTextException::class);
});

it('preserves the native video placeholder through the canonical HTML sanitizer', function (): void {
    $html = RichContentRenderer::make('<div data-artist-video-id="87"></div>')
        ->plugins([RichTextEditorPlugin::make(publicRendering: true)])
        ->toHtml();

    expect($html)->toContain('<div data-artist-video-id="87"></div>');
});
