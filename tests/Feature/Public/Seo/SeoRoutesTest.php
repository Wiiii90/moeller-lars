<?php

use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Publication\PublicationService;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

it('exposes the canonical sitemap and keeps administration out of robots discovery', function (): void {
    config(['app.url' => 'https://artist.example.test']);

    $this->get('/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('User-agent: *', false)
        ->assertSee('Disallow: /admin', false)
        ->assertSee('Sitemap: https://artist.example.test/sitemap.xml', false);

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('https://artist.example.test', false)
        ->assertDontSee('/admin', false)
        ->assertDontSee('/preview', false);
});

it('lists only committed canonical numeric Journal entry routes, never drafts or legacy redirects', function (): void {
    config(['app.url' => 'https://artist.example.test']);
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');

    foreach (['public', 'committed'] as $schema) {
        DB::table($schema.'.site_sections')->where('is_home', true)->update(['public_site_gate' => false]);
    }
    $editor = app(SiteSectionEditorialService::class);
    $published = $editor->createJournal('Studio & archive', 'published-sitemap-journal', JournalTemplate::Blog->value);
    $editor->updatePlacement($published, 'published', null);
    $hidden = $editor->createJournal('Unpublished Journal', 'draft-sitemap-journal', JournalTemplate::Blog->value);
    $posts = app(BlogEditorialService::class);
    $create = static fn ($section, string $title) => $posts->createDraft([
        'site_section_id' => $section->id, 'title' => $title, 'body' => '<p>Editorial content</p>',
    ]);
    $numeric = $create($published, 'New article & archive');
    $legacy = $create($published, 'Imported article');
    $legacy->forceFill(['slug' => 'imported-old-slug'])->save();
    $draft = $create($published, 'Draft article');
    $hiddenEntry = $create($hidden, 'Hidden Journal article');
    foreach ([$numeric, $legacy, $hiddenEntry] as $entry) {
        $posts->publish($entry);
    }

    expect($numeric->fresh()->slug)->toBeNull();
    $root = 'https://artist.example.test/published-sitemap-journal';
    $urls = static function ($response): array {
        $response->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string($response->getContent());
        expect($xml)->not->toBeFalse();
        $xml->registerXPathNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        return array_map(static fn ($loc): string => (string) $loc, $xml->xpath('//sm:url/sm:loc'));
    };

    Auth::guard('web')->logout();
    expect($urls($this->get('/sitemap.xml')))->not->toContain($root, $root.'/'.$numeric->id);
    $this->actingAs($actor, 'web');
    expect(app(PublicationService::class)->commit($actor))->not->toBeNull();
    Auth::guard('web')->logout();

    $listed = $urls($this->get('/sitemap.xml'));
    expect($listed)->toContain($root, $root.'/'.$numeric->id, $root.'/'.$legacy->id)
        ->not->toContain($root.'/', $root.'/imported-old-slug', $root.'/'.$draft->id,
            'https://artist.example.test/draft-sitemap-journal',
            'https://artist.example.test/draft-sitemap-journal/'.$hiddenEntry->id);
    expect(array_values(array_unique($listed)))->toBe($listed);
    $this->get('/published-sitemap-journal')->assertOk()
        ->assertSee('<title>Studio &amp; archive - Lars Möller</title>', false);
    $this->get('/published-sitemap-journal/'.$numeric->id)->assertOk()
        ->assertSee('<title>New article &amp; archive - Lars Möller</title>', false);
    $this->get('/published-sitemap-journal/'.$legacy->id)->assertOk();
});
