<?php

use App\Domain\Content\SafeLinkPolicy;
use App\Domain\Content\SafeRichTextRenderer;
use App\Domain\Content\UnsafeRichTextException;
use App\Domain\Media\PublicMedia;

function contentRenderer(): SafeRichTextRenderer
{
    return new SafeRichTextRenderer(
        new SafeLinkPolicy,
        Mockery::mock(PublicMedia::class),
    );
}

it('escapes raw text while preserving the supported rich-text subset', function (): void {
    $html = contentRenderer()->render('plain < text & value **strong** [link](https://example.com)')->toHtml();

    expect(str_contains($html, 'plain &lt; text &amp; value'))->toBeTrue();
    expect(str_contains($html, '<strong>strong</strong>'))->toBeTrue();
    expect(str_contains($html, 'href="https://example.com"'))->toBeTrue();
});

it('rejects executable raw HTML', function (): void {
    expect(fn () => contentRenderer()->render('<script>alert(1)</script>'))
        ->toThrow(UnsafeRichTextException::class);
});

it('rejects unsafe link targets', function (): void {
    foreach (['javascript:alert(1)', 'data:text/html,test', '/relative'] as $url) {
        expect(fn () => contentRenderer()->render('[unsafe]('.$url.')'))
            ->toThrow(UnsafeRichTextException::class);
    }
});

it('never turns malformed unsafe Markdown into an anchor', function (): void {
    $html = contentRenderer()->render('[broken](javascript:alert(1)')->toHtml();

    expect(str_contains($html, '<a'))->toBeFalse();
    expect(str_contains($html, 'href='))->toBeFalse();
});

it('sanitizes supported visual editor content without interpreting it as Markdown', function (): void {
    $html = contentRenderer()->render('<p><strong>Selected text</strong></p>')->toHtml();
    expect($html)->toContain('<strong>Selected text</strong>');
});

it('rejects scripts and unsafe links inside visual editor paragraphs', function (): void {
    expect(fn () => contentRenderer()->render('<p>Text<script>alert(1)</script></p>'))
        ->toThrow(UnsafeRichTextException::class);
    expect(fn () => contentRenderer()->render('<p><a href="javascript:alert(1)">Link</a></p>'))
        ->toThrow(UnsafeRichTextException::class);
});

it('renders safe email links in visual rich text', function (): void {
    $html = contentRenderer()->render('<p><a href="mailto:artist@example.com">Email</a></p>')->toHtml();
    expect(html_entity_decode($html, ENT_QUOTES | ENT_HTML5))->toContain('href="mailto:artist@example.com"');
});

it('keeps visual tables, line spacing, safe links and text color data through public rendering', function (): void {
    $source = '<p data-artist-line-spacing="2.0">An <a href="https://example.org/notes">authored link</a>'
        .' with <span class="color" data-color="#136ab9">colored words</span></p>'
        .'<table><tbody><tr><th>Year</th><th>Work</th></tr>'
        .'<tr><td>2025</td><td>Painting</td></tr></tbody></table>';

    $html = contentRenderer()->render($source)->toHtml();

    expect($html)->toContain('<table')
        ->toContain('2025')
        ->toContain('Painting')
        ->toContain('href="https://example.org/notes"')
        ->toContain('data-artist-line-spacing="2.0"')
        ->toContain('data-color="#136ab9"');
});

it('preserves canonical spacing without carrying over pasted presentation styles', function (): void {
    $html = contentRenderer()->render(
        '<p style="line-height: 1"><span class="Apple-style-span">Unmarked pasted text</span><br>Another line</p>'
        .'<p data-artist-line-spacing="1.15">An explicitly compact paragraph</p>',
    )->toHtml();

    expect($html)->toMatch('~<p>Unmarked pasted text<br\s*/?>Another line</p>~')
        ->toContain('<p data-artist-line-spacing="1.15">An explicitly compact paragraph</p>')
        ->not->toContain('Apple-style-span', 'line-height: 1');
});

it('rejects executable links in visual tables without replacing valid authored links', function (): void {
    $unsafe = '<table><tbody><tr><td><a href="javascript:alert(1)">unsafe</a></td></tr></tbody></table>';

    expect(fn () => contentRenderer()->render($unsafe))->toThrow(UnsafeRichTextException::class);
    $html = contentRenderer()->render('<p><a href="mailto:studio@example.org">Mail</a></p>')->toHtml();
    expect(html_entity_decode($html, ENT_QUOTES | ENT_HTML5))
        ->toContain('href="mailto:studio@example.org"');
});

it('publishes a catalogued social icon with an accessible name and its ordinary safe link', function (): void {
    $source = '<p><a href="https://example.test/artist"><span data-artist-social-icon="instagram" aria-label="Untrusted label"></span></a>'
        .' <a href="https://example.test/studio"><span data-artist-social-icon="youtube" data-artist-icon-decorative="true"></span> Studio videos</a></p>';

    $html = contentRenderer()->render($source)->toHtml();

    expect($html)->toContain('href="https://example.test/artist"')
        ->toContain('data-artist-social-icon="instagram"', 'role="img"', 'aria-label="Instagram"')
        ->not->toContain('Untrusted label')
        ->toContain('data-artist-social-icon="youtube"', 'aria-hidden="true"', 'Studio videos')
        ->not->toContain('aria-label="YouTube"', '<svg', '<img');
    expect(fn () => contentRenderer()->assertValid('<p><a href="javascript:alert(1)"><span data-artist-social-icon="instagram"></span></a></p>'))
        ->toThrow(UnsafeRichTextException::class);
});

it('publishes a standalone social icon without adding a link', function (): void {
    $html = contentRenderer()->render('<p><span data-artist-social-icon="instagram"></span></p>')->toHtml();

    expect($html)->toContain('data-artist-social-icon="instagram"', 'aria-label="Instagram"')
        ->not->toContain('<a ');
});

it('does not render a user-supplied social icon key', function (): void {
    $html = contentRenderer()->render('<p><span data-artist-social-icon="not-a-platform"></span>Kept text</p>')->toHtml();

    expect($html)->toContain('Kept text')->not->toContain('not-a-platform', 'data-artist-social-icon');
});

it('retains the brand color choice without allowing arbitrary color values', function (): void {
    $html = contentRenderer()->render('<p>'
        .'<a href="https://example.test/artist"><span data-artist-social-icon="instagram" data-artist-icon-color="brand"></span> Studio</a>'
        .'<span data-artist-social-icon="linkedin" data-artist-icon-color="unexpected"></span>'
        .'</p>')->toHtml();

    expect($html)->toContain('href="https://example.test/artist"', 'data-artist-icon-color="brand"', 'aria-label="Instagram"', 'Studio')
        ->toContain('data-artist-social-icon="linkedin"')
        ->not->toContain('unexpected', 'style=');
    expect(substr_count($html, 'data-artist-icon-color'))->toBe(1);
});
