<?php

use App\Domain\Media\MediaCapacityService;
use App\Domain\Media\MediaIngestService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('storage-capacity-mutation-test');
    config([
        'media.disk' => 'storage-capacity-mutation-test',
        'media.quota_bytes' => 5_000_000_000,
    ]);
    app(MediaCapacityService::class)->forgetCachedSnapshot();
});

it('refreshes the warmed capacity snapshot after a successful ingest', function (): void {
    $capacity = app(MediaCapacityService::class);
    $before = $capacity->refreshCachedSnapshot();

    expect($before['authoritative_bytes'])->toBe(0)
        ->and($before['generated_bytes'])->toBe(0);

    $asset = app(MediaIngestService::class)->ingest(
        UploadedFile::fake()->image('fresh-storage.jpg', 32, 32),
    );

    $after = $capacity->cachedSnapshotIfAvailable();

    expect($after)->toBeArray()
        ->and($after['measurement_available'])->toBeTrue()
        ->and($after['authoritative_bytes'])->toBe((int) $asset->getAttribute('byte_size'))
        ->and($after['generated_bytes'])->toBeGreaterThan(0)
        ->and($after['authoritative_file_bytes'])->toHaveKey((string) $asset->getAttribute('storage_key'));
});

it('requires a valid configured and measured allowance only for the explicit readiness gate', function (): void {
    expect(Artisan::call('media:measure-capacity', ['--require-ready' => true]))->toBe(0);
    $snapshot = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    expect($snapshot['measurement_available'])->toBeTrue()
        ->and($snapshot['quota_bytes'])->toBe(5_000_000_000);

    config(['media.quota_bytes' => null]);
    expect(Artisan::call('media:measure-capacity'))->toBe(0)
        ->and(Artisan::call('media:measure-capacity', ['--require-ready' => true]))->toBe(1);

    config(['media.quota_bytes' => 'invalid']);
    expect(Artisan::call('media:measure-capacity', ['--require-ready' => true]))->toBe(1);
});
