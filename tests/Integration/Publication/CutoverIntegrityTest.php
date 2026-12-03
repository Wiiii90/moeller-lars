<?php

use App\Domain\Content\SiteSectionEditorialService;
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
    $page = app(SiteSectionEditorialService::class)->createCustomPage('Cutover reference fixture', 'cutover-reference-fixture');
    $settings = $page->customPageSetting()->firstOrFail();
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

    // Use fresh builders: value() sets LIMIT 1 and PostgreSQL's limited
    // UPDATE changes that builder's selected columns to ctid.
    $workingSettings = static fn () => DB::table('public.custom_page_settings')->where('site_section_id', $page->id);
    $committedSettings = static fn () => DB::table('committed.custom_page_settings')->where('site_section_id', $page->id);
    expect($workingSettings()->count())->toBe(1)
        ->and($committedSettings()->count())->toBe(1)
        ->and($committedSettings()->value('id'))->toBe($settings->id);
    $workingBlocks = DB::selectOne(
        'SELECT blocks::text AS blocks FROM public.custom_page_settings WHERE id = ?', [$settings->id], false,
    )->blocks;
    $invalidBlocks = [[
        'id' => '00000000-0000-4000-8000-000000000001',
        'type' => 'image',
        'published' => false,
        'media_asset_id' => 987654,
    ]];
    expect($committedSettings()->where('id', $settings->id)->update([
        'blocks' => json_encode($invalidBlocks, JSON_THROW_ON_ERROR),
    ]))->toBe(1);
    // Read the exact persisted JSONB text on the same connection, not a
    // reused mutation builder or an implicitly selected first column.
    $stored = DB::selectOne(
        'SELECT blocks::text AS blocks FROM committed.custom_page_settings WHERE id = ?', [$settings->id], false,
    );
    expect($stored)->not->toBeNull();
    $storedBlocks = json_decode($stored->blocks, true, flags: JSON_THROW_ON_ERROR);
    expect($storedBlocks)->toHaveCount(1)
        ->and($storedBlocks[0])->toHaveCount(4)
        ->and($storedBlocks[0]['id'])->toBe($invalidBlocks[0]['id'])
        ->and($storedBlocks[0]['type'])->toBe('image')
        ->and($storedBlocks[0]['published'])->toBeFalse()
        ->and($storedBlocks[0]['media_asset_id'])->toBe(987654)
        ->and(DB::selectOne(
            'SELECT blocks::text AS blocks FROM public.custom_page_settings WHERE id = ?', [$settings->id], false,
        )->blocks)->toBe($workingBlocks);

    $referenceEvidence = $service->inspect();
    $references = $referenceEvidence['current_references'];
    expect($referenceEvidence['ok'])->toBeFalse()
        ->and($referenceEvidence['tables']['public'])->toBe($before['tables']['public'])
        ->and($referenceEvidence['history'])->toBe($before['history'])
        ->and($references['public']['unavailable_stored_media_ids'])->toBe([])
        ->and($references['committed']['unavailable_stored_media_ids'])->toBe([987654]);
});

it('refuses cutover evidence without the explicit frozen-copy assertion', function (): void {
    $this->artisan('cutover:verify', ['database' => 'not-authorized'])
        ->expectsOutputToContain('independently isolated frozen PostgreSQL copy')
        ->assertExitCode(1);
});
