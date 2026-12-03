<?php

use App\Domain\Media\MediaRightsWorkingPreparation;
use App\Domain\Publication\MediaRightsPublicationSelections;
use App\Jobs\PrepareMediaRightsBatch;
use App\Jobs\PrepareMediaRightsImage;
use App\Models\MediaAsset;
use App\Models\MediaRightsArtifact;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

it('refuses offline image preparation unless separately enabled', function (): void {
    $service = app(MediaRightsWorkingPreparation::class);

    config()->set('media.rights_preparation_enabled', false);
    config()->set('media.rights_delivery_enabled', false);
    expect(fn () => $service->prepare(101))
        ->toThrow(RuntimeException::class, 'authorized separately');

    config()->set('media.rights_delivery_enabled', true);
    expect(fn () => $service->prepare(101))
        ->toThrow(RuntimeException::class, 'authorized separately');

    expect(MediaRightsArtifact::query()->count())->toBe(0);
});

it('does not create files or selections for an ineligible Working image', function (): void {
    config()->set('media.rights_preparation_enabled', true);
    config()->set('media.rights_delivery_enabled', false);

    expect(app(MediaRightsWorkingPreparation::class)->prepare(999999999))->toBeFalse()
        ->and(MediaRightsArtifact::query()->count())->toBe(0);
    expect(DB::table('media_rights_artifact_selections')->count())->toBe(0);
});

it('prepares and reuses an immutable rights pair through the image job without publishing it', function (): void {
    Storage::fake('rights-preparation-job');
    config([
        'media.disk' => 'rights-preparation-job',
        'media.quota_bytes' => 5_000_000_000,
        'media.rights_preparation_enabled' => false,
        'media.rights_delivery_enabled' => false,
    ]);
    $disk = Storage::disk(config('media.disk'));
    $sourceKey = 'originals/rights-job.jpg';
    $source = UploadedFile::fake()->image('rights-job.jpg', 32, 24)->getContent();
    $disk->put($sourceKey, $source);
    $asset = MediaAsset::query()->create([
        'storage_key' => $sourceKey,
        'original_filename' => 'rights-job.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => strlen($source),
        'sha256' => hash('sha256', $source),
        'state' => 'available',
        'width' => 32,
        'height' => 24,
        'alt_text' => 'Rights preparation fixture',
        'file_creator' => 'Job test photographer',
        'copyright_notice_mode' => MediaAsset::COPYRIGHT_NONE,
    ]);
    $variant = testStoredImageThumbnail($asset);
    $thumbnailKey = $variant->storage_key;
    $thumbnailBytes = $disk->get($thumbnailKey);

    $job = new PrepareMediaRightsImage((int) $asset->getKey());
    $service = app(MediaRightsWorkingPreparation::class);
    $selections = app(MediaRightsPublicationSelections::class);
    expect($job->connection)->toBe('database')
        ->and($job->queue)->toBe('media-rights');

    $job->handle($service);
    expect(MediaRightsArtifact::query()->count())->toBe(0);

    config()->set('media.rights_preparation_enabled', true);
    $job->handle($service);
    $original = $selections->selectedForWorking($asset->fresh());
    $thumbnail = $selections->selectedForWorking($variant->fresh());
    expect($original)->toBeInstanceOf(MediaRightsArtifact::class)
        ->and($thumbnail)->toBeInstanceOf(MediaRightsArtifact::class)
        ->and($original->role)->toBe('original')
        ->and($thumbnail->role)->toBe('thumbnail')
        ->and($selections->workingAssetReadiness($asset->fresh())['state'])->toBe('ready')
        ->and($selections->selectedForPublic($asset))->toBeNull()
        ->and($selections->selectedForPublic($variant))->toBeNull()
        ->and(MediaRightsArtifact::query()->count())->toBe(2);

    $workingRows = static fn (): array => DB::table('media_rights_artifact_selections')
        ->where('scope_key', 'working')->orderBy('role')->pluck('media_rights_artifact_id')->all();
    $before = $workingRows();
    expect($before)->toBe([$original->getKey(), $thumbnail->getKey()]);
    $job->handle($service);
    expect($workingRows())->toBe($before)
        ->and(MediaRightsArtifact::query()->count())->toBe(2)
        ->and($disk->allFiles('variants/rights-staging'))->toBe([]);

    // A duplicate job must verify existing bytes, never overwrite a damaged
    // immutable file or partially change the selected pair.
    $key = $thumbnail->storage_key;
    $preparedBytes = $disk->get($key);
    $damaged = str_repeat('x', strlen($preparedBytes));
    $disk->put($key, $damaged);
    expect(fn () => $job->handle($service))->toThrow(
        RuntimeException::class, 'Previously staged rights artifact is missing or corrupt.',
    );
    expect($workingRows())->toBe($before)
        ->and(MediaRightsArtifact::query()->count())->toBe(2)
        ->and($disk->get($key))->toBe($damaged)
        ->and($disk->get($sourceKey))->toBe($source)
        ->and($disk->get($thumbnailKey))->toBe($thumbnailBytes)
        ->and($disk->allFiles('variants/rights-staging'))->toBe([]);

    $disk->put($key, $preparedBytes);
    $job->handle($service);
    expect($workingRows())->toBe($before)
        ->and($selections->workingAssetReadiness($asset->fresh())['state'])->toBe('ready');
});

it('queues only available image rights in resumable bounded batches after explicit authorization', function (): void {
    Queue::fake();
    config()->set('media.rights_preparation_enabled', false);

    (new PrepareMediaRightsBatch)->handle();
    Queue::assertNothingPushed();

    $ids = [];
    foreach (range(1, 21) as $index) {
        $asset = MediaAsset::query()->create([
            'storage_key' => 'originals/rights-queue-'.$index.'.jpg',
            'original_filename' => 'rights-queue-'.$index.'.jpg',
            'mime_type' => 'image/jpeg',
            'byte_size' => 16,
            'sha256' => hash('sha256', 'image-'.$index),
            'state' => 'available',
        ]);
        $ids[] = (int) $asset->getKey();
    }

    MediaAsset::query()->create([
        'storage_key' => 'originals/rights-queue-video.mp4',
        'original_filename' => 'rights-queue-video.mp4',
        'mime_type' => 'video/mp4',
        'byte_size' => 16,
        'sha256' => hash('sha256', 'queue-video'),
        'state' => 'available',
    ]);

    config()->set('media.rights_preparation_enabled', true);
    (new PrepareMediaRightsBatch)->handle();

    Queue::assertPushed(PrepareMediaRightsImage::class, 20);
    Queue::assertPushed(PrepareMediaRightsImage::class,
        fn (PrepareMediaRightsImage $job): bool => $job->mediaAssetId === $ids[0]);
    Queue::assertPushed(PrepareMediaRightsBatch::class, 1);
    Queue::assertPushed(PrepareMediaRightsBatch::class,
        fn (PrepareMediaRightsBatch $job): bool => $job->afterId === $ids[19]);

    (new PrepareMediaRightsBatch($ids[19]))->handle();
    Queue::assertPushed(PrepareMediaRightsImage::class, 21);
    Queue::assertPushed(PrepareMediaRightsImage::class,
        fn (PrepareMediaRightsImage $job): bool => $job->mediaAssetId === $ids[20]);
    Queue::assertPushed(PrepareMediaRightsBatch::class, 1);
    expect(MediaRightsArtifact::query()->count())->toBe(0);
});
