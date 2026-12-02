<?php

use App\Domain\Artwork\ArtworkPublicationService;
use App\Domain\Artwork\PublicArtworkQuery;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\ArtworkMedia;
use App\Models\AuditEvent;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
});

function editorialCategory(string $state = 'published'): ArtworkCategory
{
    $category = new ArtworkCategory;
    $category->fill([
        'slug' => 'test-category-'.fake()->unique()->uuid(),
        'name' => 'Test category',
    ]);
    $category->save();
    testGallerySection($category, ['state' => $state === 'published' ? 'published' : 'hidden']);

    return $category;
}

function editorialArtwork(ArtworkCategory $category, array $attributes = []): Artwork
{
    $artwork = new Artwork;
    $artwork->fill(array_merge([
        'artwork_category_id' => $category->getKey(),
        'slug' => fake()->unique()->slug(),
        'title' => 'Test artwork',
        'state' => 'draft',
        'position' => 0,
    ], $attributes));
    $artwork->save();

    return $artwork;
}

function editorialAsset(string $state = 'available', string $mime = 'image/jpeg'): MediaAsset
{
    $asset = new MediaAsset;
    $asset->fill([
        'storage_key' => 'originals/test-'.fake()->unique()->uuid.'.jpg',
        'original_filename' => $mime === 'video/mp4' ? 'test.mp4' : 'test.jpg',
        'mime_type' => $mime,
        'byte_size' => 3,
        'sha256' => str_repeat('a', 64),
        'state' => $state,
        'alt_text' => 'Test asset ALT',
        'width' => 2,
        'height' => 2,
    ]);
    $asset->save();

    return $asset;
}

function attachEditorialPrimary(Artwork $artwork, MediaAsset $asset): ArtworkMedia
{
    return ArtworkMedia::create([
        'artwork_id' => $artwork->getKey(),
        'media_asset_id' => $asset->getKey(),
        'role' => 'primary',
        'position' => 0,
    ]);
}

it('publishes only an artwork with a published gallery and one available primary asset', function (): void {
    $artwork = editorialArtwork(editorialCategory());
    $asset = editorialAsset();
    attachEditorialPrimary($artwork, $asset);
    testStoredImageThumbnail($asset);

    $published = app(ArtworkPublicationService::class)->publish($artwork);

    expect($published->state)->toBe('published')
        ->and($published->published_at)->not->toBeNull();
});

it('retains public Gallery visibility when the asset has a single canonical stored thumbnail', function (): void {
    $category = editorialCategory();
    $artwork = editorialArtwork($category);
    $asset = editorialAsset();
    attachEditorialPrimary($artwork, $asset);
    testStoredImageThumbnail($asset);

    app(ArtworkPublicationService::class)->publish($artwork);
    $public = app(PublicArtworkQuery::class)->publishedBySlug((string) $artwork->getAttribute('slug'));

    expect($public)->not->toBeNull()
        ->and($public?->getKey())->toBe($artwork->getKey());
});

it('retains the first publication timestamp and does not audit an unchanged publish', function (): void {
    $artwork = editorialArtwork(editorialCategory());
    $asset = editorialAsset();
    attachEditorialPrimary($artwork, $asset);
    testStoredImageThumbnail($asset);
    $service = app(ArtworkPublicationService::class);
    $published = $service->publish($artwork);
    $publishedAt = $published->published_at;
    $before = AuditEvent::query()->count();

    $result = $service->publish($artwork);

    expect($result->published_at->equalTo($publishedAt))->toBeTrue()
        ->and(AuditEvent::query()->count())->toBe($before);
});

it('rejects publication for the precise missing readiness prerequisite without changing state or Activity', function (string $case, string $problem): void {
    $category = editorialCategory($case === 'hidden' ? 'hidden' : 'published');
    $artwork = editorialArtwork($category);
    $mime = match ($case) {
        'video-poster' => 'video/mp4',
        'audio' => 'audio/mpeg',
        default => 'image/jpeg',
    };
    $asset = editorialAsset($case === 'unavailable' ? 'quarantined' : 'available', $mime);
    if ($case !== 'missing') {
        attachEditorialPrimary($artwork, $asset);
    }
    if ($case === 'missing-alt') {
        $asset->update(['alt_text' => null]);
    }
    if (! in_array($case, ['missing', 'missing-thumbnail', 'video-poster', 'audio'], true)) {
        $thumbnail = testStoredImageThumbnail($asset);
        if ($case === 'truncated-thumbnail') {
            Storage::disk(config('media.disk'))->put($thumbnail->storage_key, 'x');
        } elseif ($case === 'missing-thumbnail-file') {
            Storage::disk(config('media.disk'))->delete($thumbnail->storage_key);
        }
    }

    $service = app(ArtworkPublicationService::class);
    $loaded = $artwork->fresh(['artworkMedia.mediaAsset.variants']);
    expect($service->readiness($loaded, $case !== 'hidden')['publication_problem'])->toBe($problem)
        ->and($service->canPublish($artwork))->toBeFalse();
    $before = AuditEvent::query()->count();

    expect(fn () => $service->publish($artwork))->toThrow(ValidationException::class);
    expect($artwork->fresh()->state)->toBe('draft')
        ->and($artwork->fresh()->published_at)->toBeNull()
        ->and(AuditEvent::query()->count())->toBe($before);
})->with([
    'hidden Gallery with ready image' => ['hidden', 'Gallery must be published'],
    'missing primary' => ['missing', 'Primary media required'],
    'unavailable primary' => ['unavailable', 'Primary media unavailable'],
    'missing ALT' => ['missing-alt', 'ALT text required'],
    'missing thumbnail row' => ['missing-thumbnail', 'Thumbnail processing required'],
    'missing thumbnail bytes' => ['missing-thumbnail-file', 'Thumbnail processing required'],
    'truncated thumbnail bytes' => ['truncated-thumbnail', 'Thumbnail processing required'],
    'video without poster' => ['video-poster', 'Video poster processing required'],
    'unsupported audio' => ['audio', 'Primary media must be image or video'],
]);

it('publishes a video only when its canonical poster is stored and keeps the image-thumbnail kind distinct', function (): void {
    $artwork = editorialArtwork(editorialCategory());
    $video = editorialAsset(mime: 'video/mp4');
    attachEditorialPrimary($artwork, $video);
    $service = app(ArtworkPublicationService::class);
    expect($service->canPublish($artwork))->toBeFalse();

    $poster = testStoredVideoPoster($video);
    expect($service->canPublish($artwork))->toBeTrue()
        ->and($service->publish($artwork)->state)->toBe('published')
        ->and($video->variants()->where('variant_kind', 'thumbnail')->exists())->toBeFalse();
    Storage::disk(config('media.disk'))->assertExists($poster->storage_key);
});

it('unpublishes without erasing the historical publication timestamp', function (): void {
    $artwork = editorialArtwork(editorialCategory(), [
        'state' => 'published',
        'published_at' => now()->subDay(),
    ]);
    $publishedAt = $artwork->fresh()->published_at;

    $result = app(ArtworkPublicationService::class)->unpublish($artwork);

    expect($result->state)->toBe('draft')
        ->and($result->published_at->equalTo($publishedAt))->toBeTrue();
});

it('shares the verified preview with Gallery readiness without weakening the publication gate', function (): void {
    $artwork = editorialArtwork(editorialCategory());
    $asset = editorialAsset();
    attachEditorialPrimary($artwork, $asset);
    $variant = testStoredImageThumbnail($asset);
    $service = app(ArtworkPublicationService::class);
    $load = static fn (): Artwork => $artwork->fresh(['artworkMedia.mediaAsset.variants']);

    $ready = $service->readiness($load(), true, includePreview: true);
    expect($ready['preview']?->getKey())->toBe($variant->getKey())
        ->and($ready['media_problem'])->toBeNull()
        ->and($ready['publication_problem'])->toBeNull();

    $asset->update(['alt_text' => null]);
    $missingAlt = $service->readiness($load(), true, includePreview: true);
    expect($missingAlt['preview']?->getKey())->toBe($variant->getKey())
        ->and($missingAlt['media_problem'])->toBe('ALT text required')
        ->and($missingAlt['publication_problem'])->toBe('ALT text required')
        ->and($service->readiness($load(), true)['preview'])->toBeNull()
        ->and($service->canPublish($artwork))->toBeFalse();

    $asset->update(['alt_text' => 'Restored alternative text']);
    Storage::disk(config('media.disk'))->delete($variant->storage_key);
    $missingBytes = $service->readiness($load(), true, includePreview: true);
    expect($missingBytes['preview'])->toBeNull()
        ->and($missingBytes['media_problem'])->toBe('Thumbnail processing required')
        ->and($service->canPublish($artwork))->toBeFalse();
});
