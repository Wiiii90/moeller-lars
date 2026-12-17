<?php

use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationVersionService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('projects pre-cover Blog snapshots with explicit defaults without rewriting immutable history', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $section = app(SiteSectionEditorialService::class)->createJournal('Cover history', 'cover-history', JournalTemplate::Blog->value);
    $editor = app(BlogEditorialService::class);
    $entry = $editor->publish($editor->createDraft(['site_section_id' => $section->id, 'title' => 'Original cover entry']));

    // Reconstruct the exact pre-migration table signature in the isolated
    // migration test transaction; do not make a destructive production down().
    foreach (['public', 'committed'] as $schema) {
        DB::statement("UPDATE {$schema}.blog_posts SET image_viewer_enabled = false WHERE image_viewer_enabled IS NULL");
        DB::statement("ALTER TABLE {$schema}.blog_posts DROP COLUMN cover_alignment, DROP COLUMN cover_scale_percent,
            DROP COLUMN video_controls_enabled, DROP COLUMN excerpt_enabled, DROP COLUMN text_enabled, DROP COLUMN gallery_enabled,
            ALTER COLUMN image_viewer_enabled SET NOT NULL, ALTER COLUMN image_viewer_enabled SET DEFAULT false");
    }
    $publication = app(PublicationService::class);
    $versions = app(PublicationVersionService::class);
    $before = $publication->commit($actor, 'Before Blog cover presentation');
    expect($before)->not->toBeNull();
    $hash = $before->snapshot_hash;

    $migration = require database_path('migrations/2026_12_15_000001_add_blog_cover_presentation.php');
    $migration->up();
    $mediaDefaults = require database_path('migrations/2026_12_15_070600_add_blog_media_default_overrides.php');
    $mediaDefaults->up();
    $visibility = require database_path('migrations/2026_12_15_100000_add_blog_section_visibility.php');
    $visibility->up();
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
