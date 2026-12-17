<?php

use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationVersionService;
use App\Models\AuditEvent;
use App\Models\BlogPost;
use App\Models\JournalEntryMedia;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

it('defaults older Blog galleries to their original image sequence and saves an authored presentation', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');

    $section = app(SiteSectionEditorialService::class)
        ->createJournal('Journal for gallery layouts', 'gallery-layout-posts', JournalTemplate::Blog->value);

    $editor = app(BlogEditorialService::class);
    $post = $editor->createDraft([
        'site_section_id' => $section->getKey(),
        'title' => 'Painting studies',
        'slug' => 'painting-studies',
        'body' => 'Original article content',
    ]);

    expect($post->fresh()->galleryPresentation())->toBe('sequence');

    $editor->update($post, [
        ...$post->fresh()->attributesToArray(),
        'gallery_presentation' => 'mosaic',
    ]);

    expect(BlogPost::query()->findOrFail($post->getKey())->galleryPresentation())->toBe('mosaic');

    $editor->update($post, [
        ...$post->fresh()->attributesToArray(),
        'gallery_presentation' => 'grid',
    ]);
    expect($post->fresh()->galleryPresentation())->toBe('grid');

    $editor->update($post, [
        ...$post->fresh()->attributesToArray(),
        'gallery_presentation' => 'slideshow',
    ]);

    expect($post->fresh()->galleryPresentation())->toBe('slideshow');

    expect(fn () => $editor->update($post, [
        ...$post->fresh()->attributesToArray(),
        'gallery_presentation' => 'unknown',
    ]))->toThrow(ValidationException::class);

    // Invalid edits leave the last authored presentation intact.
    expect($post->fresh()->galleryPresentation())->toBe('slideshow');
});

it('keeps an authored Blog gallery presentation in Working until Commit and restores it when changes are discarded', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $section = app(SiteSectionEditorialService::class)
        ->createJournal('Publication gallery', 'publication-gallery', JournalTemplate::Blog->value);

    $editor = app(BlogEditorialService::class);
    $post = $editor->createDraft([
        'site_section_id' => $section->getKey(),
        'title' => 'Publication image sequence',
        'slug' => 'publication-image-sequence',
        'body' => 'Gallery presentation needs an explicit publication.',
    ]);
    $editor->update($post, [
        ...$post->fresh()->attributesToArray(),
        'gallery_presentation' => 'grid',
    ]);

    $publication = app(PublicationService::class);
    expect($publication->commit($actor))->not->toBeNull();

    $committedPresentation = static fn (): ?string => DB::table('committed.blog_posts')
        ->where('id', $post->getKey())->value('gallery_presentation');

    expect($committedPresentation())->toBe('grid')
        ->and($publication->hasPendingChanges())->toBeFalse();

    $editor->update($post, [
        ...$post->fresh()->attributesToArray(),
        'gallery_presentation' => 'slideshow',
    ]);

    expect($post->fresh()->galleryPresentation())->toBe('slideshow')
        ->and($committedPresentation())->toBe('grid')
        ->and($publication->hasPendingChanges())->toBeTrue();

    app(PublicationVersionService::class)->resetStagedChanges($actor);

    expect($post->fresh()->galleryPresentation())->toBe('grid')
        ->and($committedPresentation())->toBe('grid')
        ->and($publication->hasPendingChanges())->toBeFalse();

    $editor->update($post, [
        ...$post->fresh()->attributesToArray(),
        'gallery_presentation' => 'mosaic',
    ]);
    expect($publication->commit($actor))->not->toBeNull();

    expect($committedPresentation())->toBe('mosaic')
        ->and($publication->hasPendingChanges())->toBeFalse();
});

it('records Blog creation and deletion for retained module and ordinary Journal owners', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $sections = app(SiteSectionEditorialService::class);
    $page = $sections->createCustomPage('Retained Blog module', 'retained-blog-module');
    $module = $page->customPageSetting()->firstOrFail()->modules()->create(['type' => 'blog']);
    $section = $sections->createJournal('Ordinary Blog owner', 'ordinary-blog-owner', JournalTemplate::Blog->value);
    $editor = app(BlogEditorialService::class);
    $local = $editor->createDraft(['custom_page_module_id' => $module->id, 'title' => 'Local post']);
    $ordinary = $editor->createDraft(['site_section_id' => $section->id, 'title' => 'Ordinary post']);
    expect($local->site_section_id)->toBeNull()
        ->and($local->custom_page_module_id)->toBe($module->id)
        ->and($ordinary->site_section_id)->toBe($section->id)
        ->and($ordinary->custom_page_module_id)->toBeNull();

    foreach ([$local, $ordinary] as $post) {
        $auditFor = static fn () => AuditEvent::query()->where('entity_type', 'blog_post')
            ->where('entity_id', $post->id)->orderBy('id')->get();
        $events = $auditFor();
        expect($events->pluck('action')->all())->toBe(['blog_post.created']);
        if ($post->site_section_id === null) {
            expect((array) $events->sole()->metadata)->not->toHaveKey('site_section_id');
        } else {
            expect($events->sole()->metadata['site_section_id'])->toBe($section->id);
        }

        $published = $editor->publish($post);
        $before = $published->fresh()->getAttributes();
        $beforeEvents = $auditFor()->modelKeys();
        expect(fn () => $editor->delete($published))->toThrow(ValidationException::class);
        expect($post->fresh()->getAttributes())->toBe($before)
            ->and($auditFor()->modelKeys())->toBe($beforeEvents);

        $editor->delete($editor->unpublish($published));
        expect($post->fresh())->toBeNull();
        $events = $auditFor();
        expect($events->pluck('action')->all())->toBe([
            'blog_post.created', 'blog_post.published', 'blog_post.unpublished', 'blog_post.deleted',
        ]);
        if ($post->site_section_id === null) {
            expect((array) $events->last()->metadata)->not->toHaveKey('site_section_id');
        } else {
            expect($events->last()->metadata['site_section_id'])->toBe($section->id);
        }
    }
});

it('commits bodyless Blog entries for both owners while still requiring ready media', function (): void {
    Storage::fake('bodyless-blog-media');
    config(['media.disk' => 'bodyless-blog-media']);
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $sections = app(SiteSectionEditorialService::class);
    $page = $sections->createCustomPage('Bodyless Blog module', 'bodyless-blog-module');
    $module = $page->customPageSetting()->firstOrFail()->modules()->create(['type' => 'blog']);
    $section = $sections->createJournal('Media-only Blog', 'media-only-blog', JournalTemplate::Blog->value);
    $editor = app(BlogEditorialService::class);

    $asset = MediaAsset::query()->create([
        'storage_key' => 'originals/bodyless-blog.jpg',
        'original_filename' => 'bodyless-blog.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => 14,
        'sha256' => hash('sha256', 'bodyless-image'),
        'state' => 'available',
        'alt_text' => 'Media-only post image',
    ]);
    Storage::disk(config('media.disk'))->put($asset->storage_key, 'bodyless-image');
    $thumbnail = testStoredImageThumbnail($asset);
    $local = $editor->createDraft(['custom_page_module_id' => $module->id, 'title' => 'No text']);
    $ordinary = $editor->createDraft([
        'site_section_id' => $section->id,
        'title' => 'Only an image',
        'cover_media_asset_id' => $asset->id,
    ]);

    $thumbnail->update(['state' => 'stale']);
    $before = $ordinary->fresh()->getAttributes();
    $auditIds = static fn () => AuditEvent::query()->where('entity_type', 'blog_post')
        ->where('entity_id', $ordinary->id)->orderBy('id')->pluck('id')->all();
    $beforeAudits = $auditIds();
    expect(fn () => $editor->publish($ordinary))->toThrow(ValidationException::class, 'Journal media requires ALT text');
    expect($ordinary->fresh()->getAttributes())->toBe($before)
        ->and($auditIds())->toBe($beforeAudits);
    $thumbnail->update(['state' => 'available']);
    $ordinary = $editor->schedule($ordinary, now()->addDay());
    expect($ordinary->body)->toBeNull()
        ->and($ordinary->state)->toBe('scheduled')
        ->and($ordinary->scheduled_at)->not->toBeNull();

    foreach ([$local, $ordinary] as $entry) {
        $published = $editor->publish($entry);
        expect($published->body)->toBeNull()
            ->and($published->state)->toBe('published')
            ->and($published->published_at)->not->toBeNull()
            ->and($published->scheduled_at)->toBeNull();
    }
    expect(app(PublicationService::class)->commit($actor))->not->toBeNull();
    foreach ([$local, $ordinary] as $entry) {
        $committed = DB::table('committed.blog_posts')->where('id', $entry->id)->sole();
        expect($committed->body)->toBeNull()
            ->and($committed->state)->toBe('published')
            ->and($committed->published_at)->not->toBeNull()
            ->and($committed->site_section_id)->toBe($entry->site_section_id)
            ->and($committed->custom_page_module_id)->toBe($entry->custom_page_module_id);
    }
    expect(DB::table('committed.journal_entry_media')->where('blog_post_id', $ordinary->id)
        ->where('role', JournalEntryMedia::ROLE_COVER)->sole()->media_asset_id)->toBe($asset->id);
});

it('validates explicit Blog cover placement and scale without resetting omitted values', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $section = app(SiteSectionEditorialService::class)->createJournal('Cover choices', 'cover-choices', JournalTemplate::Blog->value);
    $editor = app(BlogEditorialService::class);
    $post = $editor->createDraft(['site_section_id' => $section->id, 'title' => 'Cover']);
    expect($post->coverAlignment())->toBe('left')->and($post->coverScalePercent())->toBe(100);
    foreach (['left', 'center', 'right', 'float-left', 'float-right'] as $placement) {
        $post = $editor->update($post, [
            ...$post->attributesToArray(), 'cover_alignment' => $placement, 'cover_scale_percent' => 125,
        ]);
        expect($post->coverAlignment())->toBe($placement)->and($post->coverScalePercent())->toBe(125);
    }
    foreach ([
        ['cover_alignment' => 'automatic'], ['cover_alignment' => 'unknown'],
        ['cover_scale_percent' => 24], ['cover_scale_percent' => 201], ['cover_scale_percent' => 75.5],
    ] as $invalid) {
        expect(fn () => $editor->update($post, [...$post->attributesToArray(), ...$invalid]))
            ->toThrow(ValidationException::class);
    }
    $post = $editor->update($post, [
        'title' => 'Renamed cover', 'position' => $post->position, 'state' => $post->state,
    ]);
    expect($post->coverAlignment())->toBe('float-right')->and($post->coverScalePercent())->toBe(125);
});

it('keeps schedule mutations atomic, rejects ineligible dates and does not audit an unchanged schedule', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $section = app(SiteSectionEditorialService::class)->createJournal('Schedule checks', 'schedule-checks', 'blog');
    $service = app(BlogEditorialService::class);
    $future = now()->addDays(2)->startOfMinute();
    $post = $service->createDraft([
        'site_section_id' => $section->id, 'title' => 'Scheduled article', 'publication_schedule' => $future,
    ]);
    expect($post->state)->toBe('scheduled')->and($post->scheduled_at->equalTo($future))->toBeTrue();
    $audits = \App\Models\AuditEvent::query()->count();
    $service->update($post, [...$post->attributesToArray(), 'publication_schedule' => $future]);
    expect(\App\Models\AuditEvent::query()->count())->toBe($audits);
    expect(fn () => $service->update($post, [
        ...$post->attributesToArray(), 'title' => 'Must roll back', 'publication_schedule' => now()->subDay(),
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect($post->fresh()->title)->toBe('Scheduled article')
        ->and($post->fresh()->scheduled_at->equalTo($future))->toBeTrue();
    expect(fn () => $service->createDraft([
        'site_section_id' => $section->id, 'title' => 'Invalid planned article', 'publication_schedule' => now()->subDay(),
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(\App\Models\BlogPost::query()->where('site_section_id', $section->id)->count())->toBe(1);

    $post = $service->update($post->fresh(), [...$post->fresh()->attributesToArray(), 'publication_schedule' => null]);
    expect($post->state)->toBe('draft')->and($post->scheduled_at)->toBeNull();
    $post = $service->publish($post);
    expect(fn () => $service->update($post, [
        ...$post->attributesToArray(), 'publication_schedule' => $future,
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect($post->fresh()->state)->toBe('published');
});
