<?php

use App\Domain\Migration\CutoverIntegrityService;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('records all publication tables, actor and immutable history evidence without forcing approved drafts into LIVE', function (): void {
    Storage::fake('cutover-evidence');
    config()->set('media.disk', 'cutover-evidence');
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $publication = app(PublicationService::class);
    DB::table('public_content_settings')->update(['header_name_text' => 'Frozen LIVE']);
    $checkpoint = $publication->commit($actor, 'Frozen LIVE');
    expect($checkpoint)->not->toBeNull();
    DB::table('public_content_settings')->update(['header_name_text' => 'Approved Working draft']);

    $service = app(CutoverIntegrityService::class);
    $before = $service->inspect();
    expect(array_keys($before['tables']['public']))->toBe(PublicationSnapshot::TABLES)
        ->and(array_keys($before['tables']['committed']))->toBe(PublicationSnapshot::TABLES)
        ->and($before['live_matches_committed'])->toBeTrue()
        ->and($before['actor_evidence']['linked_actor_count'])->toBe(1)
        ->and($before['actor_evidence']['missing'])->toBe(0)
        ->and($before['live_checkpoint']['working_differences_by_table']['public_content_settings'])->toBe(1)
        ->and($before['tables']['public']['public_content_settings']['sha256'])
        ->not->toBe($before['tables']['committed']['public_content_settings']['sha256'])
        ->and($service->inspect())->toBe($before);

    // Directly corrupt only the disposable LIVE copy. A matching overall
    // table count must not hide changed values or lost content identity.
    DB::table('committed.public_content_settings')->update(['header_name_text' => 'Wrong LIVE']);
    $after = $service->inspect();
    expect($after['ok'])->toBeFalse()
        ->and($after['live_matches_committed'])->toBeFalse()
        ->and($after['live_checkpoint']['committed_differences_by_table']['public_content_settings'])->toBe(1)
        ->and($after['tables']['committed']['public_content_settings']['count'])
        ->toBe($before['tables']['committed']['public_content_settings']['count'])
        ->and($after['history'])->toBe($before['history'])
        ->and($after['actor_evidence'])->toBe($before['actor_evidence'])
        ->and($after['tables']['public'])->toBe($before['tables']['public']);

    $homeId = DB::table('committed.site_sections')->where('is_home', true)->value('id');
    DB::table('committed.custom_page_settings')->where('site_section_id', $homeId)->update([
        'blocks' => json_encode([['type' => 'image', 'published' => false, 'media_asset_id' => 987654]], JSON_THROW_ON_ERROR),
    ]);
    $references = $service->inspect()['current_references'];
    expect($references['public']['unavailable_stored_media_ids'])->toBe([])
        ->and($references['committed']['unavailable_stored_media_ids'])->toBe([987654]);
});

it('refuses cutover evidence without the explicit frozen-copy assertion', function (): void {
    $this->artisan('cutover:verify', ['database' => 'not-authorized'])
        ->expectsOutputToContain('independently isolated frozen PostgreSQL copy')
        ->assertExitCode(1);
});
