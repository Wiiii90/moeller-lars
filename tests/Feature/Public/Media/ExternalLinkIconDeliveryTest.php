<?php

use App\Domain\Admin\AdminSettingsService;
use App\Domain\Content\ExternalLinks;
use App\Domain\Media\MediaAssetEditorialService;
use App\Domain\Media\MediaReferenceQuery;
use App\Domain\Publication\PublicationService;
use App\Models\MediaAsset;
use App\Models\PublicContentSetting;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

it('uses a protected working icon in preview and publishes only the linked thumbnail', function (): void {
    Storage::fake('link-icon');
    config([
        'media.disk' => 'link-icon',
        'media.rights_preparation_enabled' => false,
        'media.rights_delivery_enabled' => false,
    ]);
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor);
    $bytes = 'original icon image bytes';
    Storage::disk('link-icon')->put('originals/link-icon.jpg', $bytes);
    $asset = MediaAsset::query()->create([
        'storage_key' => 'originals/link-icon.jpg', 'original_filename' => 'link-icon.jpg', 'mime_type' => 'image/jpeg',
        'byte_size' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'state' => 'available', 'width' => 80, 'height' => 80,
    ]);
    $thumbnail = testStoredImageThumbnail($asset);
    $unrelatedBytes = 'another unrelated icon file';
    Storage::disk('link-icon')->put('originals/another-icon.jpg', $unrelatedBytes);
    $unrelated = MediaAsset::query()->create([
        'storage_key' => 'originals/another-icon.jpg', 'original_filename' => 'another-icon.jpg', 'mime_type' => 'image/jpeg',
        'byte_size' => strlen($unrelatedBytes), 'sha256' => hash('sha256', $unrelatedBytes), 'state' => 'available', 'width' => 80, 'height' => 80,
    ]);
    $unrelatedThumbnail = testStoredImageThumbnail($unrelated);
    $id = (int) $asset->getKey();
    $links = [[
        'id' => '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8', 'name' => 'Gallery', 'url' => 'https://gallery.example.test/',
        'type' => 'external', 'icon_media_asset_id' => (string) $id, 'icon' => 'instagram',
    ]];
    $settings = app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'footer_enabled' => true, 'footer_show_contact_form' => false, 'external_links' => $links,
    ]);
    expect($settings->external_links[0]['icon_media_asset_id'])->toBe($id)
        ->and($settings->external_links[0]['icon'])->toBeNull()
        ->and(app(MediaReferenceQuery::class)->isReferenced($asset))->toBeTrue();
    expect(fn () => ExternalLinks::normalize([array_replace($links[0], ['icon_media_asset_id' => $id + 9999])]))
        ->toThrow(ValidationException::class);

    $previewVariant = route('preview.media.variant', $thumbnail);
    $publicVariant = route('media.variant', $thumbnail);
    $this->get(route('preview.home'))->assertOk()->assertSee($previewVariant, false);
    $this->get($previewVariant)->assertOk();
    $this->get($publicVariant)->assertNotFound();

    app(PublicationService::class)->commit($actor, 'Publish footer link icon');
    $this->get(route('home'))->assertOk()->assertSee($publicVariant, false);
    $this->get($publicVariant)->assertOk();
    $this->get(route('media.original', $asset))->assertNotFound();
    $this->get(route('media.variant', $unrelatedThumbnail))->assertNotFound();

    app(AdminSettingsService::class)->updatePublicContent($settings, ['footer_show_external_links' => false]);
    $this->get(route('preview.home'))->assertOk()->assertDontSee($previewVariant, false);
    $this->get($publicVariant)->assertOk();
    app(PublicationService::class)->commit($actor, 'Hide footer link icon');
    $this->get($publicVariant)->assertNotFound();
    expect(app(MediaReferenceQuery::class)->isReferenced($asset))->toBeTrue();

    app(AdminSettingsService::class)->updatePublicContent($settings, ['footer_show_external_links' => true]);
    app(PublicationService::class)->commit($actor, 'Restore footer link icon');
    $this->get($publicVariant)->assertOk();

    // Storage deletion detaches the working icon without deleting the link or
    // changing the already-published edition before a new Commit.
    expect(app(MediaAssetEditorialService::class)->delete($asset))->toBeTrue();
    $retained = PublicContentSetting::forScope(PublicContentSetting::SCOPE_GENERAL)->external_links;
    expect(array_column($retained, 'id'))->toBe([$links[0]['id']])
        ->and(array_key_exists('icon_media_asset_id', $retained[0]))->toBeFalse();
    $this->get($publicVariant)->assertOk();

    app(PublicationService::class)->commit($actor, 'Publish removal of link icon');
    $this->get(route('home'))->assertOk()->assertSee('Gallery')->assertDontSee($publicVariant, false);
    $this->get($publicVariant)->assertNotFound();
});
