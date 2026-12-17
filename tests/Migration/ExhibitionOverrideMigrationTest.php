<?php

use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationVersionService;
use App\Models\Exhibition;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\HistoricalPublicationFixture;

it('preserves independent authored exhibition overrides during forward migration', function (): void {
    HistoricalPublicationFixture::before('2026_12_01_000010_add_exhibition_override_panels');
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor);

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
    $checkpoint = app(PublicationService::class)->commit($actor, 'Recorded exhibition overrides');
    expect($checkpoint)->not->toBeNull();
    $history = DB::table('publication_version_rows')
        ->where('publication_checkpoint_id', $checkpoint->id)
        ->where('table_name', 'exhibitions')->where('row_key', (string) $entry->id);
    $checkpointHash = $checkpoint->hash;
    $hashBefore = $checkpoint->snapshot_hash;
    $payloadBefore = $history->value('payload');
    expect($payloadBefore)->not->toBeNull();

    DB::table('public.exhibitions')->where('id', $entry->id)->update([
        'venue' => 'Working venue',
        'show_venue' => true,
        'image_viewer_enabled' => false,
    ]);

    HistoricalPublicationFixture::through('2026_12_01_000010_add_exhibition_override_panels');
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

    HistoricalPublicationFixture::current();

    $versions = app(PublicationVersionService::class);
    expect($versions->isRestorable($checkpoint->fresh()))->toBeTrue();
    $review = $versions->verifyCheckpointReadOnly($checkpoint->fresh());
    expect($review['differences_from_working'])->toBeGreaterThan(0)
        ->and($entry->fresh()->venue)->toBe('Working venue');

    $versions->stageVersion($checkpoint->fresh(), $actor);
    $restored = $entry->fresh();
    expect($restored->venue)->toBe('Committed venue')
        ->and($restored->show_venue)->toBeFalse()
        ->and($restored->image_viewer_enabled)->toBeTrue()
        ->and($restored->override_details_enabled)->toBeTrue()
        ->and($restored->override_defaults_enabled)->toBeTrue()
        ->and($versions->verifyCheckpointReadOnly($checkpoint->fresh())['differences_from_working'])->toBe(0)
        ->and(Exhibition::query()->whereKey($new->id)->exists())->toBeFalse()
        ->and($checkpoint->fresh()->hash)->toBe($checkpointHash)
        ->and($checkpoint->fresh()->snapshot_hash)->toBe($hashBefore)
        ->and($history->value('payload'))->toBe($payloadBefore);
});
