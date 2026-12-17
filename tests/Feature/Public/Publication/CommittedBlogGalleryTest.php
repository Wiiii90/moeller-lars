<?php

use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\RegionalFormats;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Publication\PublicationService;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use App\Models\PublicContentSetting;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('serves a committed Blog gallery without visual captions while retaining authored media rights and keeps Working changes private', function (): void {
    Storage::fake('committed-blog-gallery-test');
    config(['media.disk' => 'committed-blog-gallery-test']);

    // The public Home gate is independent of Journal publication. Keep this
    // fixture focused on the Journal's real public routes.
    foreach (['public', 'committed'] as $schema) {
        DB::table($schema.'.site_sections')->where('is_home', true)->update(['public_site_gate' => false]);
    }

    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    PublicContentSetting::general()->update([
        'default_media_copyright_notice' => 'Inherited gallery rights notice',
    ]);

    $assets = [];
    foreach ([
        ['north', 'North study image', 'Photograph by North Studio', MediaAsset::COPYRIGHT_INHERIT, null],
        ['south', 'South study image', 'Photograph by South Studio', MediaAsset::COPYRIGHT_OVERRIDE, 'Individual gallery rights notice'],
    ] as [$name, $alt, $credit, $noticeMode, $notice]) {
        $originalKey = 'originals/blog-gallery-'.$name.'.jpg';
        $variantKey = 'variants/blog-gallery-'.$name.'.webp';
        $original = 'original-'.$name;
        $thumbnail = 'thumbnail-'.$name;
        Storage::disk(config('media.disk'))->put($originalKey, $original);
        Storage::disk(config('media.disk'))->put($variantKey, $thumbnail);

        $asset = MediaAsset::query()->create([
            'storage_key' => $originalKey,
            'original_filename' => 'blog-gallery-'.$name.'.jpg',
            'mime_type' => 'image/jpeg',
            'byte_size' => strlen($original),
            'sha256' => hash('sha256', $original),
            'state' => 'available',
            'alt_text' => $alt,
            'credit' => $credit,
            'copyright_notice_mode' => $noticeMode,
            'copyright_notice' => $notice,
            'width' => 100,
            'height' => 100,
        ]);
        MediaVariant::query()->create([
            'media_asset_id' => $asset->getKey(),
            'variant_kind' => 'thumbnail',
            'storage_key' => $variantKey,
            'mime_type' => 'image/webp',
            'byte_size' => strlen($thumbnail),
            'sha256' => hash('sha256', $thumbnail),
            'state' => 'available',
            'width' => 50,
            'height' => 50,
        ]);
        $assets[] = $asset;
    }

    $sections = app(SiteSectionEditorialService::class);
    $section = $sections->createJournal('Gallery Journal', 'gallery-journal-public', JournalTemplate::Blog->value);
    $sections->updatePlacement($section, 'published', null);

    $editor = app(BlogEditorialService::class);
    $post = $editor->createDraft([
        'site_section_id' => $section->getKey(),
        'title' => 'Gallery publication story',
        'body' => 'Two photographed works with individually authored credits.',
    ]);
    expect($post->fresh()->slug)->toBeNull();
    $editor->update($post, [
        ...$post->fresh()->only(['title', 'state', 'position', 'published_at']),
        'gallery_presentation' => 'grid',
        'cover_media_asset_id' => $assets[0]->getKey(),
        'gallery_images' => [
            ['media_asset_id' => $assets[0]->getKey()],
            ['media_asset_id' => $assets[1]->getKey()],
        ],
    ]);
    $editor->publish($post);

    $publicUrl = route('journal.show', ['section' => $section->slug, 'slug' => $post->getKey()]);
    $previewUrl = route('preview.journal.show', ['section' => $section->slug, 'slug' => $post->getKey()]);
    $indexUrl = route('site.section', ['section' => $section->slug]);
    $variantUrl = route('media.variant', ['mediaVariant' => $assets[1]->variants()->firstOrFail()->getKey()]);

    // Anonymous visitors cannot see Working pages or media. An admin can
    // inspect the same content through the protected Preview route.
    Auth::guard('web')->logout();
    $this->get($publicUrl)->assertNotFound();
    $this->get($variantUrl)->assertNotFound();
    $this->actingAs($actor, 'web');
    $this->get($previewUrl)
        ->assertOk()
        ->assertSee('Gallery publication story')
        ->assertSee('journal-entry-gallery--grid', false)
        ->assertDontSee('Photograph by North Studio')
        ->assertDontSee('Photograph by South Studio')
        ->assertDontSee('Inherited gallery rights notice')
        ->assertDontSee('Individual gallery rights notice');

    $publication = app(PublicationService::class);
    expect($publication->commit($actor))->not->toBeNull();
    foreach ($assets as $asset) {
        expect($asset->fresh()->credit)->toBe($asset->credit)
            ->and(DB::table('committed.media_assets')->where('id', $asset->id)->value('credit'))->toBe($asset->credit);
    }
    Auth::guard('web')->logout();

    $this->get($indexUrl)
        ->assertOk()
        ->assertSee('blog-cover--left blog-cover--scale-100', false)
        ->assertSee('Gallery publication story')
        ->assertDontSee('Photograph by North Studio')
        ->assertDontSee('Inherited gallery rights notice');

    $this->get($publicUrl)
        ->assertOk()
        ->assertSee('journal-entry-gallery--grid', false)
        ->assertSeeInOrder(['North study image', 'South study image'])
        ->assertDontSee('Photograph by North Studio')
        ->assertDontSee('Photograph by South Studio')
        ->assertDontSee('Inherited gallery rights notice')
        ->assertDontSee('Individual gallery rights notice')
        ->assertDontSee('data-journal-slide-next', false);
    $this->get($variantUrl)->assertOk()->assertHeader('Content-Type', 'image/webp');

    // Changing the presentation stages only Working. Public visitors keep
    // seeing the grid until the separate, explicit Commit.
    $this->actingAs($actor, 'web');
    $editor->update($post, [
        ...$post->fresh()->only(['title', 'state', 'position', 'published_at']),
        'gallery_presentation' => 'slideshow',
        'cover_alignment' => 'float-right',
        'cover_scale_percent' => 75,
        'image_viewer_enabled' => true,
    ]);

    $this->get($previewUrl)
        ->assertOk()
        ->assertSee('blog-cover--float-right blog-cover--scale-75', false)
        ->assertSee('--blog-cover-scale: 0.75', false)
        ->assertSee('data-artwork-viewer-sequence', false)
        ->assertSee('data-artwork-viewer-trigger', false)
        ->assertSee('data-journal-slide-next', false)
        ->assertSee('1 / 2');
    Auth::guard('web')->logout();
    $this->get($publicUrl)
        ->assertOk()
        ->assertSee('blog-cover--left blog-cover--scale-100', false)
        ->assertDontSee('blog-cover--float-right', false)
        ->assertDontSee('data-artwork-viewer-sequence', false)
        ->assertSee('journal-entry-gallery--grid', false)
        ->assertDontSee('data-journal-slide-next', false);

    $this->actingAs($actor, 'web');
    expect($publication->commit($actor))->not->toBeNull();
    Auth::guard('web')->logout();

    $this->get($indexUrl)->assertOk()
        ->assertSee('blog-cover--float-right blog-cover--scale-75', false);
    $this->get($publicUrl)
        ->assertOk()
        ->assertSee('blog-cover--float-right blog-cover--scale-75', false)
        ->assertSee('data-artwork-viewer-sequence', false)
        ->assertSee('data-artwork-viewer-trigger', false)
        ->assertSee('data-journal-slideshow', false)
        ->assertSee('data-journal-slide-next', false)
        ->assertSee('1 / 2')
        ->assertDontSee('Photograph by North Studio')
        ->assertDontSee('Photograph by South Studio')
        ->assertDontSee('Inherited gallery rights notice')
        ->assertDontSee('Individual gallery rights notice');

    // Disabling text and Gallery never detaches their stored media, but
    // the public read boundary must follow the committed visibility.
    $this->actingAs($actor, 'web');
    $editor->update($post->fresh(), [
        ...$post->fresh()->only(['title', 'state', 'position', 'published_at']),
        'text_enabled' => false,
        'gallery_enabled' => false,
    ]);
    $this->get($previewUrl)->assertOk()
        ->assertDontSee('blog-post__body', false)
        ->assertDontSee('blog-post__gallery', false);
    expect($post->fresh()->body)->toContain('Two photographed works')
        ->and($post->fresh()->mediaUsages()->where('role', 'gallery')->count())->toBe(2);
    Auth::guard('web')->logout();
    $this->get($publicUrl)->assertOk()->assertSee('blog-post__gallery', false);
    $this->get($variantUrl)->assertOk();
    $this->actingAs($actor, 'web');
    expect($publication->commit($actor))->not->toBeNull();
    Auth::guard('web')->logout();
    $this->get($publicUrl)->assertOk()
        ->assertDontSee('blog-post__body', false)
        ->assertDontSee('blog-post__gallery', false)
        ->assertSee('blog-post__cover-mount', false);
    $this->get($variantUrl)->assertNotFound();

});

it('uses numeric Blog entry identity while redirecting retained legacy slugs within the correct journal and publication boundary', function (): void {
    foreach (['public', 'committed'] as $schema) {
        DB::table($schema.'.site_sections')->where('is_home', true)->update(['public_site_gate' => false]);
    }

    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $sections = app(SiteSectionEditorialService::class);
    $first = $sections->createJournal('Canonical Journal', 'canonical-journal', JournalTemplate::Blog->value);
    $second = $sections->createJournal('Other Journal', 'other-journal', JournalTemplate::Blog->value);
    $sections->updatePlacement($first, 'published', null);
    $sections->updatePlacement($second, 'published', null);
    $editor = app(BlogEditorialService::class);
    $entry = $editor->createDraft([
        'site_section_id' => $first->getKey(),
        'title' => 'Retained legacy article',
        'body' => 'Article with a retained historical URL.',
    ]);
    expect($entry->fresh()->slug)->toBeNull();
    // Import a historical URL without making new editorial writes depend on slugs.
    $entry->forceFill(['slug' => 'retained-legacy-article'])->save();
    $editor->publish($entry);

    $canonical = route('journal.show', ['section' => $first->slug, 'slug' => $entry->getKey()]);
    $legacy = route('journal.show', ['section' => $first->slug, 'slug' => 'retained-legacy-article']);
    $previewCanonical = route('preview.journal.show', ['section' => $first->slug, 'slug' => $entry->getKey()]);
    $previewLegacy = route('preview.journal.show', ['section' => $first->slug, 'slug' => 'retained-legacy-article']);
    $wrongJournal = route('journal.show', ['section' => $second->slug, 'slug' => $entry->getKey()]);
    $wrongLegacyJournal = route('journal.show', ['section' => $second->slug, 'slug' => 'retained-legacy-article']);

    $this->get($previewCanonical)->assertOk()->assertSee('Retained legacy article');
    $this->get($previewLegacy)->assertStatus(301)->assertRedirect($previewCanonical);
    Auth::guard('web')->logout();
    $this->get($canonical)->assertNotFound();
    $this->get($legacy)->assertNotFound();

    $this->actingAs($actor, 'web');
    expect(app(PublicationService::class)->commit($actor))->not->toBeNull();
    Auth::guard('web')->logout();
    $this->get($canonical)->assertOk()->assertSee('Retained legacy article');
    $this->get($legacy)->assertStatus(301)->assertRedirect($canonical);
    $this->get($wrongJournal)->assertNotFound();
    $this->get($wrongLegacyJournal)->assertNotFound();
});

it('automatically exposes a committed scheduled Blog at its planned instant and renders that article date', function (): void {
    foreach (['public', 'committed'] as $schema) {
        DB::table($schema.'.site_sections')->where('is_home', true)->update(['public_site_gate' => false]);
    }
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $sections = app(SiteSectionEditorialService::class);
    $section = $sections->createJournal('Scheduled Journal', 'scheduled-journal-public', JournalTemplate::Blog->value);
    $sections->updatePlacement($section, 'published', null);
    $editor = app(BlogEditorialService::class);
    $post = $editor->publish($editor->createDraft(['site_section_id' => $section->id, 'title' => 'Planned publication']));
    $post = $editor->unpublish($post);
    $date = now()->addDays(3)->startOfMinute();
    $post = $editor->schedule($post, $date);
    expect(app(PublicationService::class)->commit($actor))->not->toBeNull();
    $path = route('journal.show', ['section' => $section->slug, 'slug' => $post->id]);
    Auth::guard('web')->logout();
    $this->get($path)->assertNotFound();
    $this->travelTo($date->copy()->addMinute());
    try {
        $day = $date->copy()->setTimezone(RegionalFormats::publicTimeZone());
        $this->get($path)->assertOk()
            ->assertSee('datetime="'.$day->format('Y-m-d').'"', false)
            ->assertSee('Planned publication');
        $this->get(route('site.section', ['section' => $section->slug]))->assertOk()
            ->assertSee('datetime="'.$day->format('Y-m-d').'"', false);
        expect(DB::table('committed.blog_posts')->where('id', $post->id)->value('state'))->toBe('scheduled');
    } finally {
        $this->travelBack();
    }
});
