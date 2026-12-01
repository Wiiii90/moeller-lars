<?php

namespace App\Domain\Media;

use App\Domain\Content\RichTextMediaReference;
use App\Domain\Content\SiteSectionType;
use App\Models\BlogPost;
use App\Models\CustomPageSetting;
use App\Models\Exhibition;
use App\Models\GalleryHeroSetting;
use App\Models\JournalEntryMedia;
use App\Models\MediaAsset;
use App\Models\SiteSection;
use Illuminate\Database\Eloquent\Builder;

final class MediaReferenceQuery
{
    /** @var list<string> */
    private const CANONICAL_RELATIONS = ['artworks', 'journalEntryMedia', 'siteIdentitySettings'];

    /** @var list<int>|null */
    private ?array $directContentMediaIds = null;

    /** @param Builder<MediaAsset> $query */
    public function apply(Builder $query, bool $referenced): void
    {
        $directContentIds = $this->directContentMediaIds();

        if (! $referenced) {
            foreach (self::CANONICAL_RELATIONS as $relation) {
                $query->whereDoesntHave($relation);
            }
            if ($directContentIds !== []) {
                $query->whereNotIn('media_assets.id', $directContentIds);
            }

            return;
        }

        $query->where(function (Builder $references) use ($directContentIds): void {
            foreach (self::CANONICAL_RELATIONS as $index => $relation) {
                $index === 0
                    ? $references->whereHas($relation)
                    : $references->orWhereHas($relation);
            }
            if ($directContentIds !== []) {
                $references->orWhereIn('media_assets.id', $directContentIds);
            }
        });
    }

    /**
     * Resolve the referenced subset of the supplied asset IDs in one query.
     *
     * @param  list<int>  $assetIds
     * @return list<int>
     */
    public function referencedIds(array $assetIds): array
    {
        $assetIds = array_values(array_unique(array_filter(
            array_map('intval', $assetIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($assetIds === []) {
            return [];
        }

        /** @var Builder<MediaAsset> $query */
        $query = MediaAsset::query()->whereIn('id', $assetIds);
        $this->apply($query, true);

        return $query->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    public function isReferenced(MediaAsset $asset): bool
    {
        /** @var Builder<MediaAsset> $query */
        $query = MediaAsset::query()->whereKey($asset->getKey());
        $this->apply($query, true);

        return $query->exists();
    }

    /** @return list<int> */
    public function mediaIdsForCustomPage(CustomPageSetting $settings): array
    {
        return $this->componentMediaIds($settings->components());
    }

    /**
     * The unique media set for retention or public eligibility.
     *
     * @param  list<mixed>  $components
     * @return list<int>
     */
    public function componentMediaIds(array $components, bool $publishedOnly = false): array
    {
        return array_values(array_unique(array_merge(
            ...array_values($this->componentMediaIdsByIndex($components, $publishedOnly)),
        )));
    }

    /**
     * One canonical reader for direct media and Rich Text references across
     * Custom Page and Home components. Preserve the document index for each
     * source component, even when several components share the same asset.
     * Layout areas are ownership, not duplicate sources or publication records.
     *
     * @param  list<mixed>  $components
     * @return array<int,list<int>>
     */
    public function componentMediaIdsByIndex(array $components, bool $publishedOnly = false): array
    {
        $references = [];
        $ownerByArea = [];
        $layouts = [];
        foreach ($components as $component) {
            if (! is_array($component) || ($component['type'] ?? null) !== 'layout') {
                continue;
            }
            $layouts[$component['id']] = $component;
            foreach ($component['areas'] ?? [] as $area) {
                if (is_array($area) && is_string($area['id'] ?? null)) {
                    $ownerByArea[$area['id']] = $component['id'];
                }
            }
        }
        $visibleArea = static function (string $areaId) use ($ownerByArea, $layouts): bool {
            $seen = [];
            $ownerId = $ownerByArea[$areaId] ?? null;
            while (is_string($ownerId) && isset($layouts[$ownerId])) {
                if (isset($seen[$ownerId]) || ! CustomPageSetting::componentPublished($layouts[$ownerId])) {
                    return false;
                }
                $seen[$ownerId] = true;
                $parent = $layouts[$ownerId]['layout_area_id'] ?? null;
                $ownerId = is_string($parent) ? ($ownerByArea[$parent] ?? null) : null;
            }

            return true;
        };
        foreach ($components as $index => $component) {
            if (! is_array($component) || ($publishedOnly && ! CustomPageSetting::componentPublished($component))) {
                continue;
            }
            $areaId = $component['layout_area_id'] ?? null;
            if ($publishedOnly && is_string($areaId) && ! $visibleArea($areaId)) {
                continue;
            }

            $type = $component['type'] ?? null;
            if (in_array($type, CustomPageSetting::MEDIA_COMPONENT_TYPES, true)) {
                $mediaId = $component['media_asset_id'] ?? null;
                if (is_numeric($mediaId) && (int) $mediaId > 0) {
                    $references[$index] = [(int) $mediaId];
                }
            } elseif ($type === 'text' && is_string($component['body'] ?? null)) {
                $ids = RichTextMediaReference::ids($component['body']);
                if ($ids !== []) {
                    $references[$index] = $ids;
                }
            }
        }

        return $references;
    }

    /** Refresh content-derived references after an in-transaction content mutation. */
    public function forgetContentReferences(): void
    {
        $this->directContentMediaIds = null;
    }

    public function customPageReferencesAsset(CustomPageSetting $settings, int $mediaAssetId): bool
    {
        return in_array($mediaAssetId, $this->mediaIdsForCustomPage($settings), true);
    }

    /** @return list<int> */
    public function mediaIdsForJournalSection(SiteSection $section): array
    {
        if ($section->nodeType() !== SiteSectionType::Journal) {
            return [];
        }

        $sectionId = (int) $section->getKey();

        $blogEntries = BlogPost::query()->where('site_section_id', $sectionId);
        $blogEntryIds = (clone $blogEntries)->pluck('id')->all();
        $blogStructured = JournalEntryMedia::query()
            ->whereIn('blog_post_id', $blogEntryIds)
            ->pluck('media_asset_id')
            ->filter(static fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $blogRichText = $this->richTextIds(
            (clone $blogEntries)->whereNotNull('body')->pluck('body'),
        );

        $exhibitionEntries = Exhibition::query()->where('site_section_id', $sectionId);
        $exhibitionEntryIds = (clone $exhibitionEntries)->pluck('id')->all();
        $exhibitionStructured = JournalEntryMedia::query()
            ->whereIn('exhibition_id', $exhibitionEntryIds)
            ->pluck('media_asset_id')
            ->filter(static fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $exhibitionRichText = $this->richTextIds(
            (clone $exhibitionEntries)->whereNotNull('description')->pluck('description'),
        );

        return array_values(array_unique(array_merge(
            $blogStructured,
            $blogRichText,
            $exhibitionStructured,
            $exhibitionRichText,
        )));
    }

    /** @param iterable<SiteSection> $sections
     * @return list<int>
     */
    public function mediaIdsForJournalSections(iterable $sections): array
    {
        $ids = [];
        foreach ($sections as $section) {
            $ids = array_merge($ids, $this->mediaIdsForJournalSection($section));
        }

        return array_values(array_unique($ids));
    }

    /**
     * Stored source profiles own media retention even while inactive. Public
     * delivery must instead use only the active profile and enabled Manual
     * selection, never another Source's private draft candidates.
     *
     * @return list<int>
     */
    public function galleryHeroMediaIds(GalleryHeroSetting $settings, bool $activeOnly = false): array
    {
        if ($activeOnly) {
            // Only the resolver knows the current eligible, size-limited Hero
            // group. Do not authorize disabled Manual candidates or items
            // beyond Semi-Automatic's configured source size.
            $group = app(\App\Domain\Content\GalleryHeroResolver::class)->resolve($settings)['group'];

            return $group
                ->filter(static fn (\App\Domain\Content\GalleryHeroCandidate $candidate): bool => $candidate->kind === 'media')
                ->map(static fn (\App\Domain\Content\GalleryHeroCandidate $candidate): int => (int) $candidate->record->getKey())
                ->unique()->values()->all();
        }

        $galleries = app(\App\Domain\Content\GalleryHeroConfigurationService::class)
            ->configuration($settings)['dummy_galleries'];
        $ids = [];
        foreach ($galleries as $gallery) {
            foreach ($gallery['members'] as $member) {
                if (isset($member['media_asset_id'])) {
                    $ids[] = (int) $member['media_asset_id'];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    public function galleryHeroReferencesAsset(GalleryHeroSetting $settings, int $mediaAssetId): bool
    {
        return in_array($mediaAssetId, $this->galleryHeroMediaIds($settings), true);
    }

    /** @return list<int> */
    private function directContentMediaIds(): array
    {
        if ($this->directContentMediaIds !== null) {
            return $this->directContentMediaIds;
        }

        $ids = [];
        foreach (CustomPageSetting::query()->get(['id', 'blocks']) as $settings) {
            $ids = array_merge($ids, $this->mediaIdsForCustomPage($settings));
        }

        $ids = array_merge($ids, $this->richTextIds(BlogPost::query()->whereNotNull('body')->pluck('body')));
        $ids = array_merge($ids, $this->richTextIds(Exhibition::query()->whereNotNull('description')->pluck('description')));

        foreach (GalleryHeroSetting::query()->get(['id', 'configuration']) as $settings) {
            $ids = array_merge($ids, $this->galleryHeroMediaIds($settings));
        }

        return $this->directContentMediaIds = array_values(array_unique($ids));
    }

    /** @param iterable<mixed> $values
     * @return list<int>
     */
    private function richTextIds(iterable $values): array
    {
        $ids = [];
        foreach ($values as $value) {
            if (is_string($value)) {
                $ids = array_merge($ids, RichTextMediaReference::ids($value));
            }
        }

        return array_values(array_unique($ids));
    }
}
