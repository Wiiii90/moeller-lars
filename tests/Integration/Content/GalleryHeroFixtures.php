<?php

use App\Domain\Content\GalleryHeroConfigurationService;
use App\Domain\Content\SiteSectionEditorialService;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\GalleryHeroSetting;
use App\Models\MediaAsset;
use App\Models\MediaVariant;

function heroDomainSettings(array $configuration = []): GalleryHeroSetting
{
    $section = app(SiteSectionEditorialService::class)->createHeroGallery(
        'Hero test page',
        'hero-domain-'.fake()->unique()->uuid(),
    );
    $settings = GalleryHeroSetting::forSection($section);
    app(GalleryHeroConfigurationService::class)->updateArtworkSettings($settings, $configuration);

    return $settings->fresh();
}

function heroDomainCategory(string $name = 'Hero source'): ArtworkCategory
{
    $category = new ArtworkCategory;
    $category->fill([
        'slug' => 'hero-source-'.fake()->unique()->uuid(),
        'name' => $name,
    ]);
    $category->save();
    testGallerySection($category, ['state' => 'published']);

    return $category;
}

function heroDomainArtwork(ArtworkCategory $category, string $title, int $position = 0): Artwork
{
    $artwork = new Artwork;
    $artwork->fill([
        'artwork_category_id' => $category->getKey(),
        'slug' => 'hero-artwork-'.fake()->unique()->uuid(),
        'title' => $title,
        'state' => 'published',
        'position' => $position,
        'year' => 2026 - $position,
    ]);
    $artwork->save();

    // Hero candidates need one renderable primary image, including ALT and
    // the canonical thumbnail. These domain tests only read media metadata.
    $asset = MediaAsset::query()->create([
        'storage_key' => 'originals/hero-domain-'.$artwork->getKey().'.jpg',
        'original_filename' => 'hero-domain.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => 4,
        'sha256' => hash('sha256', 'hero-original-'.$artwork->getKey()),
        'state' => 'available',
        'alt_text' => $title,
        'width' => 2,
        'height' => 2,
    ]);
    MediaVariant::query()->create([
        'media_asset_id' => $asset->getKey(),
        'variant_kind' => 'thumbnail',
        'storage_key' => 'variants/hero-domain-'.$artwork->getKey().'.webp',
        'mime_type' => 'image/webp',
        'byte_size' => 4,
        'sha256' => hash('sha256', 'hero-thumbnail-'.$artwork->getKey()),
        'state' => 'available',
        'width' => 2,
        'height' => 2,
    ]);
    $artwork->artworkMedia()->create([
        'media_asset_id' => $asset->getKey(),
        'role' => 'primary',
        'position' => 0,
    ]);

    return $artwork;
}

function heroDummyMembers(Artwork ...$artworks): array
{
    return array_map(
        static fn (Artwork $artwork): array => ['artwork_id' => (int) $artwork->getKey(), 'enabled' => true],
        $artworks,
    );
}

function heroArtworkKeys(Artwork ...$artworks): array
{
    return array_map(static fn (Artwork $artwork): string => 'artwork:'.$artwork->getKey(), $artworks);
}
