<?php

use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Media\MediaRightsArtifactRevision;
use App\Domain\Publication\MediaRightsPublicationSelections;
use App\Domain\Publication\PublicationService;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\ArtworkMedia;
use App\Models\MediaAsset;
use App\Models\MediaRightsArtifact;
use App\Models\MediaVariant;
use App\Models\PublicationCheckpoint;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('renders selected rights thumbnail URLs and restricts original and thumbnail delivery to the authorized revision', function (): void {
    config()->set('media.rights_preparation_enabled', true);
    config()->set('media.rights_delivery_enabled', true);

    Storage::fake('artwork-detail-test');
    config(['media.disk' => 'artwork-detail-test']);
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');

    $category = ArtworkCategory::query()->create([
        'slug' => 'thumbnail-rights-gallery',
        'name' => 'Thumbnail rights gallery',
    ]);
    $section = testGallerySection($category);
    $artwork = Artwork::query()->create([
        'artwork_category_id' => $category->getKey(),
        'slug' => 'thumbnail-rights-artwork',
        'title' => 'Thumbnail rights artwork',
        'state' => 'published',
        'position' => 10,
        'year' => 2024,
    ]);

    $disk = Storage::disk(config('media.disk'));
    $originalBytes = 'original-bytes';
    $thumbnailBytes = 'thumbnail-bytes';
    $originalKey = 'originals/thumbnail-rights.jpg';
    $thumbnailKey = 'variants/thumbnail-rights.webp';
    $disk->put($originalKey, $originalBytes);
    $disk->put($thumbnailKey, $thumbnailBytes);

    $asset = MediaAsset::query()->create([
        'storage_key' => $originalKey,
        'original_filename' => 'thumbnail-rights.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => strlen($originalBytes),
        'sha256' => hash('sha256', $originalBytes),
        'state' => 'available',
        'alt_text' => 'Art image',
        'width' => 600,
        'height' => 900,
    ]);
    $variant = MediaVariant::query()->create([
        'media_asset_id' => $asset->getKey(),
        'variant_kind' => 'thumbnail',
        'state' => 'available',
        'storage_key' => $thumbnailKey,
        'mime_type' => 'image/webp',
        'byte_size' => strlen($thumbnailBytes),
        'sha256' => hash('sha256', $thumbnailBytes),
        'width' => 480,
        'height' => 720,
    ]);
    ArtworkMedia::query()->create([
        'artwork_id' => $artwork->getKey(),
        'media_asset_id' => $asset->getKey(),
        'role' => 'primary',
        'position' => 0,
    ]);
    $selections = app(MediaRightsPublicationSelections::class);
    $publication = app(PublicationService::class);

    $assertBlocked = function (string $reason) use ($publication, $actor, $artwork, $asset): void {
        $message = 'Image #'.$asset->getKey().' cannot be published with its current file rights: '.$reason.'.';
        $pending = $publication->pendingSummary();
        $checkpoints = PublicationCheckpoint::query()->count();

        expect($pending['total'])->toBeGreaterThan(0)
            ->and($publication->preflight($pending)['blockers'])->toBe([$message]);
        expect(fn () => $publication->commit($actor, 'Incomplete image rights'))
            ->toThrow(RuntimeException::class, $message);

        expect(PublicationCheckpoint::query()->count())->toBe($checkpoints)
            ->and(DB::table('committed.artworks')->where('id', $artwork->getKey())->exists())->toBeFalse()
            ->and(DB::table('committed.media_assets')->where('id', $asset->getKey())->exists())->toBeFalse()
            ->and($publication->pendingSummary())->toBe($pending);
    };

    // The gate must discover public images even with no Working selection.
    $assertBlocked('File rights not prepared');

    $prepare = function (MediaAsset $image) use ($disk, $variant, $selections): array {
        $artifacts = [];
        foreach ([
            ['original', $image, 'jpg'],
            ['thumbnail', $variant->fresh(), 'webp'],
        ] as [$role, $source, $extension]) {
            $revision = app(MediaRightsArtifactRevision::class)->forSource($image, $source);
            $key = 'variants/rights/'.$revision.'.'.$extension;
            $bytes = 'synthetic-rights-'.$revision;
            $disk->put($key, $bytes);
            $artifact = MediaRightsArtifact::query()->create([
                'media_asset_id' => $image->getKey(),
                'role' => $role,
                'revision' => $revision,
                'storage_key' => $key,
                'source_sha256' => $source->getAttribute('sha256'),
                'sha256' => hash('sha256', $bytes),
                'byte_size' => strlen($bytes),
                'mime_type' => $source->getAttribute('mime_type'),
                'created_at' => now(),
            ]);
            $selections->selectWorking($artifact, $role, (int) $source->getKey());
            $artifacts[$role] = $artifact;
        }

        return $artifacts;
    };
    $initial = $prepare($asset);
    $revision = $initial['thumbnail']->revision;
    expect($selections->workingAssetReadiness($asset)['state'])->toBe('ready');
    // A selected pair alone is insufficient if a prepared file has vanished.
    $preparedThumbnail = $initial['thumbnail'];
    $preparedKey = $preparedThumbnail->storage_key;
    $preparedBytes = $disk->get($preparedKey);
    $disk->delete($preparedKey);
    $assertBlocked('Prepared rights file missing');

    $disk->put($preparedKey, $preparedBytes);
    expect($publication->preflight()['status'])->toBe('ready');
    expect($publication->commit($actor, 'Artwork rights URL test'))->not->toBeNull();

    $publicUrl = route('media.variant', ['mediaVariant' => $variant, 'revision' => $revision]);
    $previewUrl = route('preview.media.variant', ['mediaVariant' => $variant, 'revision' => $revision]);
    $bareUrl = route('media.variant', ['mediaVariant' => $variant]);

    $this->get(route('preview.artworks.show', ['slug' => $artwork->slug]))
        ->assertOk()
        ->assertSee('src="'.$previewUrl.'"', false);
    $this->get($previewUrl)->assertOk()->assertHeader('Content-Type', 'image/webp');

    Auth::guard('web')->logout();
    $this->get(route('artworks.show', ['slug' => $artwork->slug]))
        ->assertOk()
        ->assertSee('src="'.$publicUrl.'"', false)
        ->assertDontSee('src="'.$bareUrl.'"', false);
    $this->get($bareUrl)->assertNotFound();
    $this->get($publicUrl)->assertOk()->assertHeader('Content-Type', 'image/webp');

    // Offline preparation and public delivery are independent. Disabling
    // delivery must keep the original public source paths working even
    // when the checkpoint already contains a complete prepared pair.
    config()->set('media.rights_delivery_enabled', false);
    $this->get(route('artworks.show', ['slug' => $artwork->slug]))
        ->assertOk()
        ->assertSee('src="'.$bareUrl.'"', false)
        ->assertDontSee('src="'.$publicUrl.'"', false);

    foreach ([
        ['original', 'media.original', 'mediaAsset', $asset, $originalKey],
        ['thumbnail', 'media.variant', 'mediaVariant', $variant, $thumbnailKey],
    ] as [$role, $route, $parameter, $source, $sourceKey]) {
        $parameters = [$parameter => $source];
        $this->get(route($route, $parameters))
            ->assertOk()
            ->assertHeader('X-Sendfile', $disk->path($sourceKey))
            ->assertHeader('ETag', '"'.$source->sha256.'"');
        $this->get(route($route, [
            ...$parameters, 'revision' => $initial[$role]->revision,
        ]))->assertNotFound();
    }

    $this->actingAs($actor, 'web');
    $this->get($previewUrl)
        ->assertOk()
        ->assertHeader('X-Sendfile', $disk->path($initial['thumbnail']->storage_key));
    config()->set('media.rights_delivery_enabled', true);

    // Prepare a second immutable pair without running the external writer.
    // The existing writer/integrity tests own actual image metadata.
    $this->actingAs($actor, 'web');
    $asset->update(['file_creator' => 'Second photographer']);
    $next = $prepare($asset->fresh());
    expect($selections->workingAssetReadiness($asset->fresh())['state'])->toBe('ready');

    $mediaUrls = [];
    foreach ([
        ['original', 'media.original', 'mediaAsset', $asset],
        ['thumbnail', 'media.variant', 'mediaVariant', $variant],
    ] as [$role, $route, $parameter, $source]) {
        $oldArtifact = $initial[$role];
        $newArtifact = $next[$role];
        expect($newArtifact->revision)->not->toBe($oldArtifact->revision);
        $oldParameters = [$parameter => $source, 'revision' => $oldArtifact->revision];
        $newParameters = [$parameter => $source, 'revision' => $newArtifact->revision];
        $oldPublic = route($route, $oldParameters);
        $newPublic = route($route, $newParameters);
        $newPreview = route('preview.'.$route, $newParameters);

        $this->get(route('preview.'.$route, $oldParameters))->assertNotFound();
        $this->get($newPreview)
            ->assertOk()
            ->assertHeader('X-Sendfile', $disk->path($newArtifact->storage_key))
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertHeaderMissing('tdm-reservation');

        $mediaUrls[] = [$oldPublic, $newPublic, $newPreview, $oldArtifact, $newArtifact];
    }
    Auth::guard('web')->logout();

    foreach ($mediaUrls as [$oldPublic, $newPublic, $newPreview, $oldArtifact, $newArtifact]) {
        $this->get($newPreview)->assertNotFound();
        $this->get($newPublic)->assertNotFound();
        $this->get($oldPublic)
            ->assertOk()
            ->assertHeader('X-Sendfile', $disk->path($oldArtifact->storage_key))
            ->assertHeader('ETag', '"'.$oldArtifact->sha256.'"');
    }

    $this->actingAs($actor, 'web');
    expect(app(PublicationService::class)->commit($actor, 'Publish updated file rights'))->not->toBeNull();
    Auth::guard('web')->logout();
    foreach ($mediaUrls as [$oldPublic, $newPublic, $newPreview, $oldArtifact, $newArtifact]) {
        $this->get($oldPublic)->assertNotFound();
        $this->get($newPublic)
            ->assertOk()
            ->assertHeader('X-Sendfile', $disk->path($newArtifact->storage_key))
            ->assertHeader('ETag', '"'.$newArtifact->sha256.'"')
            ->assertHeader('tdm-reservation', '1')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $disk->assertExists($oldArtifact->storage_key);
    }

    // A prepared file can disappear after a successful Commit. Neither
    // the public endpoint nor protected Preview may silently serve the raw
    // source or historical revision instead of the selected rights file.
    $missingArtifact = $next['thumbnail'];
    $missingKey = $missingArtifact->storage_key;
    $missingBytes = $disk->get($missingKey);
    $disk->delete($missingKey);
    $currentParameters = ['mediaVariant' => $variant, 'revision' => $missingArtifact->revision];
    $currentUrl = route('media.variant', $currentParameters);
    $this->get($currentUrl)->assertNotFound()->assertHeaderMissing('X-Sendfile');
    $this->get($bareUrl)->assertNotFound();
    $this->get($publicUrl)->assertNotFound();
    $disk->assertExists($thumbnailKey);

    $this->actingAs($actor, 'web');
    $this->get(route('preview.media.variant', $currentParameters))->assertNotFound();
    $disk->put($missingKey, $missingBytes);
    Auth::guard('web')->logout();
    $this->get($currentUrl)
        ->assertOk()
        ->assertHeader('X-Sendfile', $disk->path($missingKey))
        ->assertHeader('ETag', '"'.$missingArtifact->sha256.'"');

    // Having a selected artifact is not itself a public media reference.
    $this->actingAs($actor, 'web');
    app(SiteSectionEditorialService::class)->updatePlacement(
        $section, 'hidden', null,
    );
    expect(app(PublicationService::class)->commit($actor, 'Hide rights-bearing artwork Gallery'))->not->toBeNull();
    Auth::guard('web')->logout();
    foreach ($mediaUrls as [$oldPublic, $newPublic, $newPreview, $oldArtifact, $newArtifact]) {
        $this->get($newPublic)->assertNotFound();
        $disk->assertExists($newArtifact->storage_key);
    }
    expect($disk->get($originalKey))->toBe($originalBytes)
        ->and($disk->get($thumbnailKey))->toBe($thumbnailBytes);
});
