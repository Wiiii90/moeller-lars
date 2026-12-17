<?php

namespace App\Domain\Media;

use App\Domain\Content\ExternalLinks;
use App\Domain\Content\GalleryHeroCandidate;
use App\Domain\Content\GalleryTemplate;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\PublicSiteChrome;
use App\Domain\Content\RichTextMediaReference;
use App\Domain\Content\SitePreviewContext;
use App\Domain\Content\SiteSectionType;
use App\Domain\Publication\MediaRightsPublicationSelections;
use App\Models\Artwork;
use App\Models\ArtworkMedia;
use App\Models\BlogPost;
use App\Models\CustomPageSetting;
use App\Models\Exhibition;
use App\Models\GalleryHeroSetting;
use App\Models\JournalEntryMedia;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use App\Models\PublicContentSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use LogicException;

class PublicMedia
{
    public const THUMBNAIL_KIND = 'thumbnail';

    public function __construct(
        private readonly SitePreviewContext $preview,
        private readonly MediaRightsPublicationSelections $rightsSelections,
        private readonly MediaReferenceQuery $referenceQuery,
    ) {}

    public function isPublicAsset(MediaAsset $asset): bool
    {
        if ($asset->getAttribute('state') !== 'available') {
            return false;
        }

        if (PublicContentSetting::query()->where('favicon_media_asset_id', $asset->getKey())->exists()) {
            return true;
        }

        if (ArtworkMedia::query()
            ->where('media_asset_id', $asset->getKey())
            ->where('role', 'primary')
            ->whereHas('artwork', fn ($query) => $query
                ->where('state', 'published')
                ->whereHas('category.siteSection', fn ($section) => $section->where('state', 'published')))
            ->exists()) {
            return true;
        }

        if ($this->publishedCustomPageReferencesAsset((int) $asset->getKey())) {
            return true;
        }

        if ($this->activeGalleryHeroReferencesAsset((int) $asset->getKey())) {
            return true;
        }

        if ($this->publishedJournalRichTextReferencesAsset((int) $asset->getKey())) {
            return true;
        }

        return JournalEntryMedia::query()
            ->where('media_asset_id', $asset->getKey())
            ->where(function ($usage): void {
                $usage->where(function ($blogUsage): void {
                    $blogUsage->whereHas('blogPost', function (Builder $posts): void {
                        (new BlogPost)->scopePubliclyVisible($posts)
                            ->whereHas('siteSection', fn ($section) => $section
                                ->where('type', SiteSectionType::Journal->value)
                                ->where('template', JournalTemplate::Blog->value)
                                ->where('state', 'published'));
                    })->where(function ($role): void {
                        $role->where('role', JournalEntryMedia::ROLE_COVER)
                            ->orWhere(function ($gallery): void {
                                $gallery->where('role', JournalEntryMedia::ROLE_GALLERY)
                                    ->whereHas('blogPost', fn ($posts) => $posts->where('gallery_enabled', true));
                            });
                    });
                })
                    ->orWhere(function ($exhibitionUsage): void {
                        $exhibitionUsage
                            ->whereHas('exhibition', fn ($entries) => $entries
                                ->where('state', 'published')
                                ->whereHas('siteSection', fn ($section) => $section
                                    ->where('type', SiteSectionType::Journal->value)
                                    ->where('template', JournalTemplate::Exhibitions->value)
                                    ->where('state', 'published')))
                            ->where(function ($role): void {
                                $role->where('role', JournalEntryMedia::ROLE_COVER)
                                    ->orWhere(function ($gallery): void {
                                        $gallery->where('role', JournalEntryMedia::ROLE_GALLERY)
                                            ->whereHas('exhibition', fn ($entries) => $entries->where('gallery_enabled', true));
                                    });
                            });
                    });
            })
            ->exists();
    }

    public function isPublicVariant(MediaVariant $variant): bool
    {
        if ($variant->getAttribute('state') !== 'available') {
            return false;
        }

        $asset = $variant->getRelationValue('mediaAsset');

        if (! $asset instanceof MediaAsset) {
            return false;
        }

        // An icon authorizes its canonical thumbnail, not its original or other variants.
        return $this->isPublicAsset($asset)
            || (MediaPreviewVariant::isImageThumbnail($variant)
                && $this->isFooterIconAsset($asset)
                && MediaPreviewVariant::imageThumbnail($asset)?->is($variant));
    }

    public function isFooterIconAsset(MediaAsset $asset): bool
    {
        if ($asset->getAttribute('state') !== 'available' || ! MediaTypePolicy::isImage((string) $asset->getAttribute('mime_type'))) {
            return false;
        }
        $settings = PublicContentSetting::general();

        return PublicSiteChrome::footerHasExternalLinks($settings) && array_any(
            $settings->external_links ?? [],
            static fn (array $row): bool => ExternalLinks::storageIconId($row) === (int) $asset->getKey(),
        );
    }

    public function primaryMedia(Artwork $artwork): ArtworkMedia
    {
        /** @var Collection<int, ArtworkMedia> $rows */
        $rows = $artwork->getRelationValue('artworkMedia');
        $primaries = $rows->filter(fn (ArtworkMedia $row): bool => $row->getAttribute('role') === 'primary')->values();

        if ($primaries->count() !== 1) {
            throw new LogicException('Published artwork must have exactly one primary media usage.');
        }

        return $primaries->first();
    }

    public function primaryAsset(Artwork $artwork): MediaAsset
    {
        $asset = $this->primaryMedia($artwork)->getRelationValue('mediaAsset');
        if (! $asset instanceof MediaAsset) {
            throw new LogicException('Published artwork requires an available primary media asset.');
        }

        $this->assertAvailable($asset);

        return $asset;
    }

    public function isVideo(Artwork $artwork): bool
    {
        return MediaTypePolicy::isVideo((string) $this->primaryAsset($artwork)->getAttribute('mime_type'));
    }

    public function isImage(Artwork $artwork): bool
    {
        return MediaTypePolicy::isImage((string) $this->primaryAsset($artwork)->getAttribute('mime_type'));
    }

    public function kind(Artwork $artwork): string
    {
        return MediaTypePolicy::kind((string) $this->primaryAsset($artwork)->getAttribute('mime_type'));
    }

    public function mimeType(Artwork $artwork): string
    {
        return (string) $this->primaryAsset($artwork)->getAttribute('mime_type');
    }

    public function altText(Artwork $artwork): string
    {
        $usage = $this->primaryMedia($artwork);

        return $this->altTextForAsset($this->primaryAsset($artwork), $usage->getAttribute('alt_text_override'));
    }

    public function thumbnailVariant(Artwork $artwork): MediaVariant
    {
        if (! $this->isImage($artwork)) {
            throw new LogicException('Only image primary media has a public thumbnail variant.');
        }

        return $this->thumbnailVariantForAsset($this->primaryAsset($artwork));
    }

    public function thumbnailUrl(Artwork $artwork): string
    {
        return $this->variantUrl($this->thumbnailVariant($artwork));
    }

    public function originalUrl(Artwork $artwork): string
    {
        return $this->originalUrlForAsset($this->primaryAsset($artwork));
    }

    public function altTextForAsset(MediaAsset $asset, mixed $override = null): string
    {
        if ($override !== null) {
            if (! is_string($override) || trim($override) === '' || mb_strlen($override) > 500) {
                throw new LogicException('Media ALT override must be non-empty text of at most 500 characters when provided.');
            }

            return trim($override);
        }

        $alt = $asset->getAttribute('alt_text');
        if (! is_string($alt) || trim($alt) === '') {
            throw new LogicException('Public media requires explicit ALT text.');
        }

        return trim($alt);
    }

    public function thumbnailVariantForAsset(MediaAsset $asset): MediaVariant
    {
        $this->assertAvailable($asset);
        $variant = MediaPreviewVariant::imageThumbnail($asset);
        if (! $variant instanceof MediaVariant) {
            throw new LogicException('Public media requires exactly one available public thumbnail.');
        }

        return $variant;
    }

    /**
     * A missing poster is normal for legacy video assets. Never synthesize
     * a thumbnail from the original at request time or mutate the registry.
     */
    public function posterUrlForAsset(MediaAsset $asset): ?string
    {
        if (! MediaTypePolicy::isVideo((string) $asset->getAttribute('mime_type'))) {
            return null;
        }

        $this->assertAvailable($asset);
        $poster = MediaPreviewVariant::videoPoster($asset);

        return $poster instanceof MediaVariant ? $this->variantUrl($poster) : null;
    }

    public function thumbnailUrlForAsset(MediaAsset $asset): string
    {
        return $this->variantUrl($this->thumbnailVariantForAsset($asset));
    }

    public function variantUrl(MediaVariant $variant): string
    {
        $artifact = $this->preview->active()
            ? $this->rightsSelections->selectedForWorking($variant)
            : $this->rightsSelections->selectedForPublic($variant);
        $parameters = ['mediaVariant' => $variant];
        if ($artifact !== null) {
            $parameters['revision'] = $artifact->getAttribute('revision');
        }

        return route($this->preview->active() ? 'preview.media.variant' : 'media.variant', $parameters);
    }

    public function originalUrlForAsset(MediaAsset $asset): string
    {
        $this->assertAvailable($asset);

        $parameters = ['mediaAsset' => $asset];
        if (MediaTypePolicy::isImage((string) $asset->getAttribute('mime_type'))) {
            $artifact = $this->preview->active()
                ? $this->rightsSelections->selectedForWorking($asset)
                : $this->rightsSelections->selectedForPublic($asset);
            if ($artifact !== null) {
                $parameters['revision'] = $artifact->getAttribute('revision');
            }
        }

        return route($this->preview->active() ? 'preview.media.original' : 'media.original', $parameters);
    }

    private function publishedCustomPageReferencesAsset(int $mediaAssetId): bool
    {
        $settingsRows = CustomPageSetting::query()
            ->whereHas('siteSection', fn ($query) => $query
                ->where('type', SiteSectionType::CustomPage->value)
                ->where('state', 'published'))
            ->get(['id', 'blocks']);

        foreach ($settingsRows as $settings) {
            if (in_array($mediaAssetId, $this->referenceQuery->componentMediaIds($settings->components(), true), true)) {
                return true;
            }
        }

        return false;
    }

    private function activeGalleryHeroReferencesAsset(int $mediaAssetId): bool
    {
        $settings = GalleryHeroSetting::query()
            ->whereHas('siteSection', fn (Builder $section) => $section
                ->where('type', SiteSectionType::Gallery->value)
                ->where('template', GalleryTemplate::HeroArtworks->value)
                ->where('state', 'published'))
            ->get(['id', 'site_section_id', 'configuration']);

        foreach ($settings as $setting) {
            if (! in_array($mediaAssetId, $this->referenceQuery->galleryHeroMediaIds($setting, activeOnly: true), true)) {
                continue;
            }
            $asset = MediaAsset::query()->with('variants')->find($mediaAssetId);

            return $asset instanceof MediaAsset
                && GalleryHeroCandidate::mediaIsEligible($asset);
        }

        return false;
    }

    private function publishedJournalRichTextReferencesAsset(int $mediaAssetId): bool
    {
        $blogBodies = BlogPost::query()
            ->publiclyVisible()
            ->where('text_enabled', true)
            ->whereNotNull('body')
            ->whereHas('siteSection', fn ($section) => $section
                ->where('type', SiteSectionType::Journal->value)
                ->where('template', JournalTemplate::Blog->value)
                ->where('state', 'published'))
            ->pluck('body');

        foreach ($blogBodies as $body) {
            if (is_string($body) && in_array($mediaAssetId, RichTextMediaReference::ids($body), true)) {
                return true;
            }
        }

        $descriptions = Exhibition::query()
            ->where('state', 'published')
            ->where('description_enabled', true)
            ->whereNotNull('description')
            ->whereHas('siteSection', fn ($section) => $section
                ->where('type', SiteSectionType::Journal->value)
                ->where('template', JournalTemplate::Exhibitions->value)
                ->where('state', 'published'))
            ->pluck('description');

        foreach ($descriptions as $description) {
            if (is_string($description) && in_array($mediaAssetId, RichTextMediaReference::ids($description), true)) {
                return true;
            }
        }

        return false;
    }

    private function assertAvailable(MediaAsset $asset): void
    {
        if ($asset->getAttribute('state') !== 'available') {
            throw new LogicException('Public media requires an available media asset.');
        }
    }
}
