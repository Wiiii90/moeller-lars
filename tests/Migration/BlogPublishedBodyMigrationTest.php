<?php

use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationVersionService;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('updates both Blog publication checks without changing existing snapshots and refuses destructive rollback', function (): void {
    // All DDL and data changes are inside the isolated migration test transaction.
    $migration = require database_path('migrations/2026_12_03_000001_allow_published_blog_without_body.php');
    $migration->down();

    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Blog constraint history', 'blog-constraint-history', JournalTemplate::Blog->value,
    );
    $editor = app(BlogEditorialService::class);
    $entry = $editor->publish($editor->createDraft([
        'site_section_id' => $section->id,
        'title' => 'Retained post',
        'body' => 'Authored text',
    ]));
    $publication = app(PublicationService::class);
    $versions = app(PublicationVersionService::class);
    $checkpoint = $publication->commit($actor, 'Before optional Blog body');
    expect($checkpoint)->not->toBeNull();
    $hash = $checkpoint->snapshot_hash;
    $schemaHash = $versions->schemaHash();
    $before = [
        'public' => $versions->snapshotHash('public'),
        'committed' => $versions->snapshotHash('committed'),
    ];

    foreach (['public', 'committed'] as $schema) {
        expect(fn () => DB::transaction(fn () => DB::table($schema.'.blog_posts')
            ->where('id', $entry->id)->update(['body' => null])))
            ->toThrow(QueryException::class, 'blog_posts_published_check');
    }

    $migration->up();
    app(PublicationSchemaGuard::class)->assertParity();
    expect($versions->schemaHash())->toBe($schemaHash)
        ->and($versions->snapshotHash('public'))->toBe($before['public'])
        ->and($versions->snapshotHash('committed'))->toBe($before['committed'])
        ->and($checkpoint->fresh()->snapshot_hash)->toBe($hash)
        ->and($versions->isRestorable($checkpoint->fresh()))->toBeTrue();

    foreach (['public', 'committed'] as $schema) {
        $row = static fn () => DB::table($schema.'.blog_posts')->where('id', $entry->id);
        expect($row()->update(['body' => null]))->toBe(1)
            ->and($row()->value('body'))->toBeNull();
        expect($row()->update(['body' => '   ']))->toBe(1)
            ->and($row()->value('body'))->toBe('   ');

        foreach ([
            ['title' => ' ', 'constraint' => 'blog_posts_published_check'],
            ['published_at' => null, 'constraint' => 'blog_posts_published_check'],
            ['state' => 'invalid', 'constraint' => 'blog_posts_state_check'],
            ['state' => 'scheduled', 'scheduled_at' => null, 'constraint' => 'blog_posts_scheduled_check'],
            ['position' => -1, 'constraint' => 'blog_posts_position_check'],
        ] as $invalid) {
            $constraint = $invalid['constraint'];
            unset($invalid['constraint']);
            expect(fn () => DB::transaction(fn () => $row()->update($invalid)))
                ->toThrow(QueryException::class, $constraint);
        }
        expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'published bodyless posts exist in '.$schema);
        expect($row()->value('body'))->toBe('   ');
        $row()->update(['body' => 'Authored text']);
    }

    // Rollback is possible while both current copies and immutable history
    // are still compatible with the previous contract.
    $migration->down();
    foreach (['public', 'committed'] as $schema) {
        expect(fn () => DB::transaction(fn () => DB::table($schema.'.blog_posts')
            ->where('id', $entry->id)->update(['body' => null])))
            ->toThrow(QueryException::class, 'blog_posts_published_check');
    }
    $migration->up();

    // A real later bodyless checkpoint remains restorable even after both
    // current schemas again contain text; rollback must preserve that history.
    $entry = $editor->update($entry, [...$entry->fresh()->attributesToArray(), 'body' => null]);
    $bodyless = $publication->commit($actor, 'Bodyless post');
    expect($bodyless)->not->toBeNull();
    $bodylessHash = $bodyless->snapshot_hash;
    $entry = $editor->update($entry, [...$entry->fresh()->attributesToArray(), 'body' => 'New text']);
    expect($publication->commit($actor, 'Restored text'))->not->toBeNull();
    $workingHash = $versions->snapshotHash('public');
    $committedHash = $versions->snapshotHash('committed');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'immutable history contains published bodyless posts');
    expect($versions->snapshotHash('public'))->toBe($workingHash)
        ->and($versions->snapshotHash('committed'))->toBe($committedHash)
        ->and($bodyless->fresh()->snapshot_hash)->toBe($bodylessHash)
        ->and($versions->isRestorable($bodyless->fresh()))->toBeTrue();

    $versions->stageVersion($bodyless->fresh(), $actor);
    expect($entry->fresh()->body)->toBeNull()
        ->and($entry->fresh()->state)->toBe('published')
        ->and(DB::table('committed.blog_posts')->where('id', $entry->id)->value('body'))->toBe('New text')
        ->and($bodyless->fresh()->snapshot_hash)->toBe($bodylessHash);
    app(PublicationSchemaGuard::class)->assertParity();
});
