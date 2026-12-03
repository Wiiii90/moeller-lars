<?php

use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationSnapshot;
use App\Domain\Publication\PublicationVersionService;
use App\Models\AuditEvent;
use App\Models\PublicationCheckpoint;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/PublicationVersionFixtures.php';

it('creates immutable SHA-256 commits with retained restorable snapshots', function (): void {
    $actor = User::factory()->admin()->create();
    $publication = app(PublicationService::class);

    publicationVersionSetDisclaimer('Version A');
    $checkpoint = $publication->commit($actor, 'Version A');

    expect($checkpoint)->toBeInstanceOf(PublicationCheckpoint::class)
        ->and((string) $checkpoint->getAttribute('hash'))->toMatch('/^[a-f0-9]{64}$/')
        ->and((string) $checkpoint->getAttribute('snapshot_hash'))->toMatch('/^[a-f0-9]{64}$/')
        ->and((string) $checkpoint->getAttribute('schema_hash'))->toMatch('/^[a-f0-9]{64}$/')
        ->and((bool) $checkpoint->getAttribute('snapshot_available'))->toBeTrue()
        ->and((string) $checkpoint->getAttribute('operation'))->toBe('commit')
        ->and(DB::table('publication_version_rows')->where('publication_checkpoint_id', $checkpoint->getKey())->count())->toBeGreaterThan(0)
        ->and(publicationVersionDisclaimer('committed'))->toBe('Version A')
        ->and(app(PublicationVersionService::class)->isRestorable($checkpoint))->toBeTrue();
});

it('detects LIVE checkpoint divergence in any publication table without modifying Working or history', function (): void {
    $actor = User::factory()->admin()->create();
    publicationVersionSetDisclaimer('Approved LIVE legal text');
    $checkpoint = app(PublicationService::class)->commit($actor, 'Approved state');
    expect($checkpoint)->not->toBeNull();

    $versions = app(PublicationVersionService::class);
    $expected = array_fill_keys(PublicationSnapshot::TABLES, 0);
    $original = $checkpoint->getAttributes();
    $before = $versions->verifyCheckpointReadOnly($checkpoint);
    expect($before['committed_differences_by_table'])->toBe($expected)
        ->and($before['working_differences_by_table'])->toBe($expected)
        ->and($before['differences_from_working'])->toBe(0);

    DB::table('committed.public_content_settings')
        ->where('id', publicationVersionSettingId())->update(['legal_disclaimer' => 'Unexpected LIVE divergence']);
    $expected['public_content_settings'] = 1;
    $after = $versions->verifyCheckpointReadOnly($checkpoint);
    expect($after['committed_differences_by_table'])->toBe($expected)
        ->and($after['differences_from_working'])->toBe(0)
        ->and(publicationVersionDisclaimer())->toBe('Approved LIVE legal text')
        ->and($checkpoint->fresh()->getAttributes())->toBe($original);
});

it('fails closed when a current-schema checkpoint has extra unhashed table rows', function (): void {
    $actor = User::factory()->admin()->create();
    publicationVersionSetDisclaimer('Protected known tables');
    $checkpoint = app(PublicationService::class)->commit($actor, 'Known snapshot');
    expect($checkpoint)->not->toBeNull();

    DB::table('publication_version_rows')->insert([
        'publication_checkpoint_id' => $checkpoint->id,
        'table_name' => 'unknown_extra_table',
        'row_key' => '1',
        'payload' => '{"id":1}',
    ]);
    $versions = app(PublicationVersionService::class);
    expect($versions->isRestorable($checkpoint->fresh()))->toBeFalse()
        ->and(fn () => $versions->verifyCheckpointReadOnly($checkpoint->fresh()))->toThrow(ValidationException::class)
        ->and(publicationVersionDisclaimer())->toBe('Protected known tables');
});

it('keeps publication commit history permanent at the database boundary', function (): void {
    $actor = User::factory()->admin()->create();
    publicationVersionSetDisclaimer('History must remain permanent');
    $checkpoint = app(PublicationService::class)->commit($actor, 'Protected history');
    expect($checkpoint)->toBeInstanceOf(PublicationCheckpoint::class);
    $pdo = DB::connection()->getPdo();
    $pdo->exec('SAVEPOINT publication_history_guard');

    try {
        expect(fn () => DB::table('publication_checkpoints')->where('id', $checkpoint->getKey())->delete())
            ->toThrow(QueryException::class);
    } finally {
        $pdo->exec('ROLLBACK TO SAVEPOINT publication_history_guard');
    }

    expect(PublicationCheckpoint::query()->whereKey($checkpoint->getKey())->exists())->toBeTrue();

    // Shared history payloads are immutable even when a checkpoint's manifest
    // references the same stored object as another historical record.
    $manifest = DB::table('publication_version_row_manifests')
        ->where('publication_checkpoint_id', $checkpoint->id)->orderBy('id')->first();
    expect($manifest)->not->toBeNull();
    $payload = DB::table('history_payloads')->where('id', $manifest->payload_id);
    $original = DB::selectOne('SELECT payload::text AS value FROM history_payloads WHERE id = ?', [$manifest->payload_id])->value;
    expect(fn () => DB::transaction(fn () => $payload->update(['payload' => '{"tampered":true}'])))
        ->toThrow(QueryException::class, 'History payloads are immutable.');
    expect(DB::selectOne('SELECT payload::text AS value FROM history_payloads WHERE id = ?', [$manifest->payload_id])->value)->toBe($original)
        ->and(app(PublicationVersionService::class)->isRestorable($checkpoint->fresh()))->toBeTrue();
});

it('rejects incompatible checkpoint schemas without recognized source-era transitions', function (): void {
    $actor = User::factory()->admin()->create();
    publicationVersionSetDisclaimer('Protected checkpoint');
    $checkpoint = app(PublicationService::class)->commit($actor, 'Current schema');
    expect($checkpoint)->not->toBeNull();
    $checkpoint->forceFill(['schema_hash' => str_repeat('0', 64)])->save();

    $versions = app(PublicationVersionService::class);
    $before = publicationVersionDisclaimer();
    expect($versions->isRestorable($checkpoint->fresh()))->toBeFalse();
    expect(fn () => $versions->verifyCheckpointReadOnly($checkpoint->fresh()))
        ->toThrow(ValidationException::class);
    expect(fn () => $versions->stageVersion($checkpoint->fresh(), $actor))
        ->toThrow(ValidationException::class);
    expect(publicationVersionDisclaimer())->toBe($before);
});

it('refuses an intact-schema checkpoint whose original checksum is wrong before staging', function (): void {
    $actor = User::factory()->admin()->create();
    publicationVersionSetDisclaimer('Immutable original');
    $checkpoint = app(PublicationService::class)->commit($actor, 'Hash protected');
    expect($checkpoint)->not->toBeNull();
    $versions = app(PublicationVersionService::class);
    $checkpoint->forceFill(['snapshot_hash' => str_repeat('0', 64)])->save();

    $previous = publicationVersionDisclaimer();
    $auditCount = AuditEvent::query()->count();
    expect($versions->isRestorable($checkpoint->fresh()))->toBeFalse();
    expect(fn () => $versions->verifyCheckpointReadOnly($checkpoint->fresh()))
        ->toThrow(ValidationException::class);
    expect(fn () => $versions->stageVersion($checkpoint->fresh(), $actor))
        ->toThrow(ValidationException::class);
    expect(publicationVersionDisclaimer())->toBe($previous)
        ->and(AuditEvent::query()->count())->toBe($auditCount);
});

it('preserves the original September backfilled checkpoint across later Home and CV retirement', function (): void {
    // This is the table order at the August introduction / September backfill,
    // deliberately not the mutable current PublicationSnapshot::TABLES.
    $historicalTables = [
        'artwork_categories', 'artworks', 'artwork_media', 'media_assets', 'media_variants',
        'site_sections', 'custom_page_settings', 'journal_settings', 'journal_entry_media',
        'home_presentation_settings', 'cv_entries', 'exhibitions', 'exhibition_media',
        'blog_posts', 'public_content_settings', 'redirects',
    ];
    $initial = PublicationCheckpoint::query()->where('operation', 'initial')->orderBy('id')->firstOrFail();
    expect((bool) $initial->snapshot_available)->toBeTrue();
    $rows = DB::table('publication_version_rows')->where('publication_checkpoint_id', $initial->id);
    expect((clone $rows)->where('table_name', 'home_presentation_settings')->exists())->toBeTrue();
    expect(array_diff((clone $rows)->distinct()->pluck('table_name')->all(), $historicalTables))->toBe([]);
    $hash = hash_init('sha256');
    foreach ($historicalTables as $table) {
        hash_update($hash, "table:{$table}\n");
        $payloads = (clone $rows)->where('table_name', $table)
            ->selectRaw('row_key, payload::text AS payload')->orderByRaw('row_key::bigint')->get();
        foreach ($payloads as $row) {
            hash_update($hash, $row->row_key."\n".$row->payload."\n");
        }
    }
    expect(hash_final($hash))->toBe((string) $initial->snapshot_hash);
    // Historical identity and checksum preservation do not imply that
    // every obsolete schema is safely restorable by today's runtime.
});
