<?php

namespace Database\Seeders;

use App\Domain\Media\PublicMedia;
use App\Domain\Publication\PublicationService;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\ArtworkMedia;
use App\Models\BlogPost;
use App\Models\ContactMessage;
use App\Models\CustomPageSetting;
use App\Models\Exhibition;
use App\Models\ExhibitionOrganizerPreset;
use App\Models\ExhibitionVenuePreset;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use App\Models\SiteSection;
use App\Models\User;
use App\Support\LocalPreviewDatabaseGuard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class BrowserProfilingSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') || env('MOELLER_LARS_BROWSER_PROFILE') !== '1') {
            throw new RuntimeException('Browser profiling fixtures may only be created in the explicit disposable testing context.');
        }

        // Match the Pest guard: fixtures may never touch the persistent local preview.
        LocalPreviewDatabaseGuard::assertDisposableTestContext();

        $email = trim((string) env('PLAYWRIGHT_ADMIN_EMAIL'));
        $password = (string) env('PLAYWRIGHT_ADMIN_PASSWORD');

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($password) < 16) {
            throw new RuntimeException('Valid synthetic Playwright admin credentials are required.');
        }

        $admin = new User;
        $admin->forceFill([
            'name' => 'Playwright Admin',
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Hash::make($password),
            'is_admin' => true,
        ]);
        $admin->save();

        // Required browser interaction fixtures: never silently skip selection tests.
        $media = [];
        foreach (['committed', 'unreferenced', 'workingOnly'] as $index => $name) {
            $media[$name] = $this->syntheticMedia($name, $index);
        }
        $publicSettings = [];
        foreach ([1, 2] as $number) {
            $section = SiteSection::query()->create([
                'type' => SiteSection::TYPE_CUSTOM,
                'template' => null,
                'title' => 'Browser fixture page '.$number,
                'navigation_label' => 'Browser fixture page '.$number,
                'slug' => 'browser-fixture-page-'.$number,
                'state' => 'hidden',
                'position' => 1000 + $number * 10,
                'parent_id' => null,
                'artwork_category_id' => null,
            ]);
            $section->customPageSetting()->create(['blocks' => []]);

            ContactMessage::query()->create([
                'sender_name' => 'Browser fixture '.$number,
                'sender_email' => 'fixture-'.$number.'@example.test',
                'message' => 'Disposable fixture for dashboard selection',
                'mail_delivery_status' => ContactMessage::DELIVERY_PENDING,
            ]);
        }

        // A committed public pair is necessary for genuine SPA navigation,
        // History back/forward and content-swap browser tests. Keep the two
        // editorial draft fixtures above unchanged for the filter tests.
        foreach ([1, 2] as $number) {
            $section = SiteSection::query()->create([
                'type' => SiteSection::TYPE_CUSTOM,
                'template' => null,
                'title' => 'Browser public SPA '.$number,
                'navigation_label' => 'Browser public SPA '.$number,
                'slug' => 'browser-public-spa-'.$number,
                'state' => 'published',
                'position' => 1100 + $number * 10,
                'parent_id' => null,
                'artwork_category_id' => null,
            ]);
            $publicSettings[$number] = $section->customPageSetting()->create([
                'blocks' => [[
                    'type' => 'text',
                    'published' => true,
                    'name' => 'Public SPA content '.$number,
                    'heading_enabled' => true,
                    // One committed Rich Text layout fixture uses the same canonical
                    // media already exercised by the public original/thumbnail tests.
                    'body' => $number === 2
                        ? '<p data-artist-line-spacing="2.0">An <span class="color" data-color="#245889">authored</span> caption example.</p>'
                            .'<p><img data-id="'.$media['committed']['id'].'" alt="Browser caption illustration"'
                            .' data-artist-placement="float-left" data-artist-caption="Synthetic studio caption"></p>'
                            .'<p>Text beside the floated image on wide screens.</p>'
                        : null,
                ], [
                    'type' => 'image',
                    'published' => true,
                    'media_asset_id' => $media['committed']['id'],
                    'image_decorative' => false,
                    'image_scale_percent' => $number === 1 ? 50 : 75,
                ]],
            ]);
        }

        $category = ArtworkCategory::query()->create([
            'name' => 'Browser Gallery', 'slug' => 'browser-gallery',
            // Disposable fixture opts in. Production Galleries default off.
            'artwork_pages_enabled' => true,
            'media_viewer_enabled' => true,
            'viewer_navigation_enabled' => true,
            'viewer_navigation_cyclic' => true,
            'edge_navigation_mode' => 'cyclic',
        ]);
        SiteSection::query()->create([
            'type' => SiteSection::TYPE_GALLERY, 'template' => 'standard', 'title' => 'Browser Gallery',
            'navigation_label' => 'Browser Gallery', 'slug' => 'browser-gallery',
            'state' => 'published', 'position' => 1200, 'parent_id' => null,
            'artwork_category_id' => $category->id,
        ]);
        $media['gallery'] = ['url' => '/browser-gallery', 'artworks' => []];
        foreach ([1, 2] as $number) {
            $fixture = $this->syntheticMedia('viewer-'.$number, $number - 1,
                $number === 1 ? 1600 : 1200,
                $number === 1 ? 1200 : 1600);
            $artwork = Artwork::query()->create([
                'artwork_category_id' => $category->id, 'slug' => 'browser-artwork-'.$number,
                'title' => 'Browser Artwork '.$number, 'state' => 'published',
                'position' => $number * 10, 'year' => 2026, 'published_at' => now(),
                'description' => $number === 1
                    ? 'A long artwork description for checking the landscape gallery detail layout at different viewport widths. The narrative and its divider must use the full available artwork track without clipping or affecting other pages.'
                    : null,
            ]);
            ArtworkMedia::query()->create([
                'artwork_id' => $artwork->id, 'media_asset_id' => $fixture['id'],
                'role' => 'primary', 'position' => 10,
            ]);
            $media['gallery']['artworks'][] = $fixture + ['title' => $artwork->title, 'url' => route('artworks.show', $artwork->slug, false)];
        }

        // Independent editorial ordering fixtures: never reorder the public viewer pair.
        $sortGallery = ArtworkCategory::query()->create(['name' => 'Browser Sort Gallery', 'slug' => 'browser-sort-gallery']);
        SiteSection::query()->create([
            'type' => SiteSection::TYPE_GALLERY, 'template' => 'standard', 'title' => 'Browser Sort Gallery',
            'navigation_label' => 'Browser Sort Gallery', 'slug' => 'browser-sort-gallery',
            'state' => 'published', 'position' => 1210, 'parent_id' => null,
            'artwork_category_id' => $sortGallery->id,
        ]);
        $sortMedia = $this->syntheticMedia('gallery-sort', 0);
        foreach ([1, 2, 3] as $number) {
            $artwork = Artwork::query()->create([
                'artwork_category_id' => $sortGallery->id, 'slug' => 'browser-sort-artwork-'.$number,
                'title' => 'Browser Sort Artwork '.$number, 'state' => 'published',
                'position' => $number - 1, 'year' => 2026, 'published_at' => now(),
            ]);
            ArtworkMedia::query()->create([
                'artwork_id' => $artwork->id, 'media_asset_id' => $sortMedia['id'],
                'role' => 'primary', 'position' => 10,
            ]);
        }

        // Twenty-six is the smallest sequence exceeding the 25-row browser view.
        foreach (['blog' => BlogPost::class, 'exhibitions' => Exhibition::class] as $template => $entryClass) {
            $section = SiteSection::query()->create([
                'type' => SiteSection::TYPE_JOURNAL, 'template' => $template,
                'title' => 'Browser Sort '.$template, 'navigation_label' => 'Browser Sort '.$template,
                'slug' => 'browser-sort-'.$template, 'state' => 'published',
                'position' => $template === 'blog' ? 1220 : 1230, 'parent_id' => null,
            ]);
            $section->journalSetting()->create(['listing_title' => $section->title]);
            foreach (range(1, 26) as $position) {
                $entry = $entryClass::query()->create([
                    'site_section_id' => $section->id,
                    'title' => 'Browser '.$template.' entry '.$position, 'state' => 'published',
                    'published_at' => now(),
                    ...($template === 'blog'
                        ? ['position' => $position, 'body' => 'Synthetic Journal ordering content.']
                        : ['starts_on' => '2020-01-01', 'ends_on' => '2020-01-02']),
                ]);

                if ($entry instanceof BlogPost && $position === 24) {
                    $entry->mediaUsages()->create([
                        'media_asset_id' => $media['gallery']['artworks'][0]['id'],
                        'role' => \App\Models\JournalEntryMedia::ROLE_COVER,
                        'position' => 0,
                    ]);
                }
                if ($entry instanceof BlogPost && $position === 26) {
                    // A long real Blog detail exercises cover, embedded media and
                    // gallery triggers without changing the existing list order.
                    $paragraph = '<p>Synthetic Journal ordering content. A long reading passage checks that the original scroll and focus survive the media Viewer.</p>';
                    $entry->update([
                        'excerpt' => 'Synthetic Journal ordering content.',
                        'body' => str_repeat($paragraph, 12)
                            .'<p><img data-id="'.$media['committed']['id'].'" alt="Browser committed media" data-artist-placement="center"></p>'
                            .str_repeat($paragraph, 12),
                        'gallery_presentation' => 'slideshow',
                        'image_viewer_enabled' => true,
                        'cover_alignment' => 'float-right',
                        'cover_scale_percent' => 75,
                    ]);
                    $entry->mediaUsages()->create([
                        'media_asset_id' => $media['gallery']['artworks'][0]['id'],
                        'role' => \App\Models\JournalEntryMedia::ROLE_COVER,
                        'position' => 0,
                    ]);
                    foreach ([$media['gallery']['artworks'][1], $sortMedia] as $index => $fixture) {
                        $entry->mediaUsages()->create([
                            'media_asset_id' => $fixture['id'],
                            'role' => \App\Models\JournalEntryMedia::ROLE_GALLERY,
                            'position' => $index,
                        ]);
                    }
                }
                if ($entry instanceof Exhibition && $position === 25) {
                    // Real committed map markup; browser tests intercept only
                    // external tiles and exercise the locally served runtime.
                    $entry->update([
                        'city' => 'Hamburg',
                        'country' => 'Germany',
                        'map_enabled' => true,
                        'latitude' => 53.5486,
                        'longitude' => 9.9611,
                        'geocoded_at' => now(),
                    ]);
                }

                // The last Exhibition is below the fold on a genuine long page.
                // Reuse existing public test media without changing chronological order.
                if ($entry instanceof Exhibition && $position === 26) {
                    $entry->update([
                        'gallery_enabled' => true,
                        'gallery_presentation' => 'carousel',
                        'override_defaults_enabled' => true,
                        'image_viewer_enabled' => true,
                    ]);
                    foreach ([$media['gallery']['artworks'][0], $media['gallery']['artworks'][1], $sortMedia] as $index => $fixture) {
                        $entry->mediaUsages()->create([
                            'media_asset_id' => $fixture['id'],
                            'role' => \App\Models\JournalEntryMedia::ROLE_GALLERY,
                            'position' => $index,
                        ]);
                    }
                }
            }
        }

        // One independent unpublished page for the shared native hierarchy test.
        $componentOrdering = SiteSection::query()->create([
            'type' => SiteSection::TYPE_CUSTOM, 'template' => null,
            'title' => 'Browser component ordering', 'navigation_label' => 'Browser component ordering',
            'slug' => 'browser-component-ordering', 'state' => 'hidden',
            'position' => 1250, 'parent_id' => null,
        ]);
        $componentOrdering->customPageSetting()->create(['blocks' => [
            CustomPageSetting::layoutBlock(true, columns: 1, name: 'First Layout'),
            ['type' => 'text', 'name' => 'Movable statement', 'published' => true, 'body' => '<p>Preserve this content</p>'],
            CustomPageSetting::layoutBlock(true, columns: 1, name: 'Second Layout'),
        ]]);
        $media['componentOrdering'] = ['id' => $componentOrdering->id];

        // Separate editor fixtures keep the interaction test independent of ordering.
        $editor = SiteSection::query()->create([
            'type' => SiteSection::TYPE_JOURNAL, 'template' => SiteSection::JOURNAL_TEMPLATE_EXHIBITIONS,
            'title' => 'Browser Exhibition editor', 'navigation_label' => 'Browser Exhibition editor',
            'slug' => 'browser-exhibition-editor', 'state' => 'hidden',
            'position' => 1240, 'parent_id' => null,
        ]);
        $editor->journalSetting()->create(['listing_title' => $editor->title]);
        ExhibitionOrganizerPreset::query()->create(['name' => 'Browser Organizer']);
        ExhibitionVenuePreset::query()->create(['name' => 'Browser Venue']);
        $media['exhibitionEditor'] = ['url' => '/admin/pages/journal/'.$editor->id];

        if (app(PublicationService::class)->commit($admin, 'Browser public SPA and Gallery fixtures') === null) {
            throw new RuntimeException('Browser SPA fixtures must be published before running public E2E tests.');
        }

        // Deliberately diverge Working from Committed in both directions:
        // removing a Working reference must not revoke LIVE media, while a
        // new Working-only reference must never publish another stored file.
        foreach ($publicSettings as $number => $settings) {
            $blocks = [$settings->components()[0]];
            if ($number === 2) {
                $blocks[] = [
                    'type' => 'image', 'published' => true,
                    'media_asset_id' => $media['workingOnly']['id'],
                    'image_decorative' => false,
                ];
            }
            $settings->update(['blocks' => $blocks]);
        }
        Storage::disk('local')->put('browser-public-media.json', json_encode($media, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function syntheticMedia(string $name, int $index, int $width = 64, int $height = 48): array
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 50 + $index * 50, 90, 150));
        imagefilledrectangle($image, (int) ($width / 8), (int) ($height / 8), (int) ($width * 5 / 8), (int) ($height * 5 / 8), imagecolorallocate($image, 210, 180, 80));
        ob_start();
        imagejpeg($image, null, 95);
        $original = ob_get_clean();
        $thumbnailWidth = min(320, (int) ($width / 2));
        $thumbnailHeight = (int) ($height * $thumbnailWidth / $width);
        $thumbnail = imagescale($image, $thumbnailWidth, $thumbnailHeight);
        ob_start();
        imagewebp($thumbnail, null, 100);
        $thumbBytes = ob_get_clean();
        imagedestroy($image);
        imagedestroy($thumbnail);
        if (! is_string($original) || ! is_string($thumbBytes) || $original === '' || $thumbBytes === '') {
            throw new RuntimeException('Synthetic browser media encoding failed.');
        }
        $disk = Storage::disk(config('media.disk'));
        $originalKey = 'browser-public-e2e/'.$name.'/original.jpg';
        $thumbnailKey = 'browser-public-e2e/'.$name.'/thumbnail.webp';
        if (! $disk->put($originalKey, $original) || ! $disk->put($thumbnailKey, $thumbBytes)) {
            throw new RuntimeException('Synthetic browser media could not be stored.');
        }
        $asset = MediaAsset::query()->create([
            'storage_key' => $originalKey, 'original_filename' => 'browser-'.$name.'.jpg',
            'mime_type' => 'image/jpeg', 'byte_size' => strlen($original),
            'sha256' => hash('sha256', $original), 'state' => 'available',
            'alt_text' => 'Browser '.$name.' media', 'width' => $width, 'height' => $height,
        ]);
        $variant = MediaVariant::query()->create([
            'media_asset_id' => $asset->id, 'variant_kind' => PublicMedia::THUMBNAIL_KIND,
            'storage_key' => $thumbnailKey, 'mime_type' => 'image/webp',
            'byte_size' => strlen($thumbBytes), 'sha256' => hash('sha256', $thumbBytes),
            'state' => 'available', 'width' => $thumbnailWidth, 'height' => $thumbnailHeight,
        ]);

        return [
            'id' => $asset->id,
            'original' => ['url' => route('media.original', $asset, false), 'sha256' => $asset->sha256,
                'byteSize' => $asset->byte_size, 'mime' => $asset->mime_type, 'width' => $width, 'height' => $height],
            'thumbnail' => ['url' => route('media.variant', $variant, false), 'sha256' => $variant->sha256,
                'byteSize' => $variant->byte_size, 'mime' => $variant->mime_type, 'width' => $thumbnailWidth, 'height' => $thumbnailHeight],
        ];
    }
}
