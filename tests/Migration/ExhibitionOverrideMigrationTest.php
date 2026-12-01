<?php

use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationService;
use App\Models\Exhibition;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('preserves independent authored exhibition overrides during forward migration', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    foreach (['public', 'committed'] as $schema) {
        DB::statement("ALTER TABLE {$schema}.exhibitions DROP COLUMN override_details_enabled, DROP COLUMN override_defaults_enabled");
    }
    app(PublicationSchemaGuard::class)->assertParity(['exhibitions']);

    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Historical overrides', 'historical-overrides', JournalTemplate::Exhibitions->value,
    );
    $entry = Exhibition::query()->create([
        'site_section_id' => $section->id,
        'title' => 'Recorded exhibition',
        'state' => 'draft',
        'venue' => 'Committed venue',
        'show_venue' => false,
        'image_viewer_enabled' => true,
    ]);
    $checkpoint = app(PublicationService::class)->commit(auth()->user(), 'Recorded exhibition overrides');
    expect($checkpoint)->not->toBeNull();
    $history = DB::table('publication_version_rows')
        ->where('publication_checkpoint_id', $checkpoint->id)
        ->where('table_name', 'exhibitions')->where('row_key', (string) $entry->id);
    $hashBefore = $checkpoint->snapshot_hash;
    $payloadBefore = $history->value('payload');
    expect($payloadBefore)->not->toBeNull();

    DB::table('public.exhibitions')->where('id', $entry->id)->update([
        'venue' => 'Working venue',
        'show_venue' => true,
        'image_viewer_enabled' => false,
    ]);

    $migration = require database_path('migrations/2026_12_01_000010_add_exhibition_override_panels.php');
    $migration->up();
    app(PublicationSchemaGuard::class)->assertParity();

    foreach ([
        'public' => ['Working venue', true, false],
        'committed' => ['Committed venue', false, true],
    ] as $schema => [$venue, $showVenue, $imageViewer]) {
        $row = DB::table("{$schema}.exhibitions")->where('id', $entry->id)->first();
        expect($row->override_details_enabled)->toBeTrue()
            ->and($row->override_defaults_enabled)->toBeTrue()
            ->and($row->venue)->toBe($venue)
            ->and($row->show_venue)->toBe($showVenue)
            ->and($row->image_viewer_enabled)->toBe($imageViewer);
    }

    $new = Exhibition::query()->create([
        'site_section_id' => $section->id,
        'title' => 'New exhibition',
        'state' => 'draft',
    ])->refresh();
    expect($new->override_details_enabled)->toBeFalse()
        ->and($new->override_defaults_enabled)->toBeFalse()
        ->and($checkpoint->fresh()->snapshot_hash)->toBe($hashBefore)
        ->and($history->value('payload'))->toBe($payloadBefore);
});
