<?php

use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationVersionService;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\HistoricalPublicationFixture;

it('projects pre-cover Blog snapshots with explicit defaults without rewriting immutable history', function (): void {
    HistoricalPublicationFixture::before('2026_12_15_000001_add_blog_cover_presentation');
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $section = app(SiteSectionEditorialService::class)->createJournal('Cover history', 'cover-history', JournalTemplate::Blog->value);
    $editor = app(BlogEditorialService::class);
    // Insert the historical row without the current model's new-column defaults.
    $entryId = DB::table('public.blog_posts')->insertGetId([
        'site_section_id' => $section->id,
        'title' => 'Original cover entry',
        'state' => 'published',
        'position' => 1,
        'published_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $entry = BlogPost::query()->findOrFail($entryId);

    $publication = app(PublicationService::class);
    $versions = app(PublicationVersionService::class);
    $before = $publication->commit($actor, 'Before Blog cover presentation');
    expect($before)->not->toBeNull();
    $hash = $before->snapshot_hash;

    HistoricalPublicationFixture::current();
    app(PublicationSchemaGuard::class)->assertParity();
    foreach (['public', 'committed'] as $schema) {
        $row = DB::table($schema.'.blog_posts')->where('id', $entry->id)->sole();
        expect($row->cover_alignment)->toBe('left')->and($row->cover_scale_percent)->toBe(100)
            ->and($row->image_viewer_enabled)->toBeFalse()->and($row->video_controls_enabled)->toBeNull()
            ->and($row->excerpt_enabled)->toBeTrue()->and($row->text_enabled)->toBeTrue()->and($row->gallery_enabled)->toBeTrue();
    }
    expect($versions->isRestorable($before->fresh()))->toBeTrue();
    $entry = $editor->update($entry->fresh(), [
        ...$entry->fresh()->attributesToArray(), 'cover_alignment' => 'center', 'cover_scale_percent' => 150,
        'excerpt_enabled' => false, 'text_enabled' => false, 'gallery_enabled' => false,
    ]);
    expect($publication->commit($actor))->not->toBeNull();
    $versions->stageVersion($before->fresh(), $actor);
    expect($entry->fresh()->coverAlignment())->toBe('left')
        ->and($entry->fresh()->coverScalePercent())->toBe(100)
        ->and($entry->fresh()->image_viewer_enabled)->toBeFalse()
        ->and($entry->fresh()->video_controls_enabled)->toBeNull()
        ->and($entry->fresh()->excerpt_enabled)->toBeTrue()
        ->and($entry->fresh()->text_enabled)->toBeTrue()
        ->and($entry->fresh()->gallery_enabled)->toBeTrue()
        ->and(DB::table('committed.blog_posts')->where('id', $entry->id)->value('cover_alignment'))->toBe('center')
        ->and($before->fresh()->snapshot_hash)->toBe($hash);
});
