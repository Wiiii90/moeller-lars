<?php

namespace App\Domain\Media;

use App\Domain\Content\ExternalLinks;
use App\Domain\Content\GalleryHeroCandidate;
use App\Domain\Content\GalleryHeroConfigurationService;
use App\Domain\Content\GalleryHeroResolver;
use App\Domain\Content\RichTextMediaReference;
use App\Domain\Content\SiteSectionType;
use App\Domain\Content\TextConstants;
use App\Models\BlogPost;
use App\Models\CustomPageSetting;
use App\Models\Exhibition;
use App\Models\GalleryHeroSetting;
use App\Models\JournalEntryMedia;
use App\Models\MediaAsset;
use App\Models\PublicContentSetting;
use App\Models\SiteSection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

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

    /**
     * Offline integrity evidence for canonical stored references, including
     * hidden/inactive content. Unlike referencedIds(), this also detects a
     * missing or logically deleted asset row. Use a fresh instance per scope.
     *
     * @return list<int>
     */
    public function unavailableStoredReferenceIds(): array
    {
        $ids = $this->directContentMediaIds();
        foreach ([
            ['artwork_media', 'media_asset_id'],
            ['journal_entry_media', 'media_asset_id'],
            ['public_content_settings', 'favicon_media_asset_id'],
        ] as [$table, $column]) {
            foreach (DB::table($table)->whereNotNull($column)->distinct()->pluck($column) as $id) {
                $ids[] = (int) $id;
            }
        }
        $ids = array_values(array_unique($ids));
        $available = MediaAsset::query()->whereIn('id', $ids)
            ->where('state', 'available')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        $unavailable = array_values(array_diff($ids, $available));
        sort($unavailable, SORT_NUMERIC);

        return $unavailable;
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
        $visibleArea = null;
        if ($publishedOnly) {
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
        }
        foreach ($components as $index => $component) {
            if (! is_array($component) || ($publishedOnly && ! CustomPageSetting::componentPublished($component))) {
                continue;
            }
            $areaId = $component['layout_area_id'] ?? null;
            if ($visibleArea !== null && is_string($areaId) && ! $visibleArea($areaId)) {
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

    /**
     * Retain both entry types, regardless of the currently selected template.
     *
     * @param  iterable<SiteSection>  $sections
     * @return list<int>
     */
    public function mediaIdsForJournalSections(iterable $sections): array
    {
        $sectionIds = [];
        foreach ($sections as $section) {
            if ($section->nodeType() === SiteSectionType::Journal) {
                $sectionIds[] = (int) $section->getKey();
            }
        }
        $sectionIds = array_values(array_unique($sectionIds));
        if ($sectionIds === []) {
            return [];
        }

        $ids = JournalEntryMedia::query()
            ->whereIn('blog_post_id', BlogPost::query()->whereIn('site_section_id', $sectionIds)->select('id'))
            ->orWhereIn('exhibition_id', Exhibition::query()->whereIn('site_section_id', $sectionIds)->select('id'))
            ->pluck('media_asset_id')
            ->filter(static fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        foreach ($this->journalRichTextReferences($sectionIds) as $reference) {
            foreach ($reference['media_ids'] as $mediaId) {
                $ids[] = $mediaId;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * All stored Journal rich-text sources, including retained inactive and
     * module-owned entries. A supplied section set restricts only ownership.
     *
     * @param  list<int>|null  $sectionIds
     * @return iterable<array{entry:BlogPost|Exhibition,media_ids:list<int>}>
     */
    public function journalRichTextReferences(?array $sectionIds = null): iterable
    {
        if ($sectionIds === []) {
            return;
        }

        foreach ([BlogPost::class => 'body', Exhibition::class => 'description'] as $model => $field) {
            $entries = $model::query()->whereNotNull($field);
            if ($sectionIds !== null) {
                $entries->whereIn('site_section_id', $sectionIds);
            }

            foreach ($entries->select(['id', 'site_section_id', 'title', $field])->cursor() as $entry) {
                $source = $entry->getAttribute($field);
                $mediaIds = is_string($source) ? RichTextMediaReference::ids($source) : [];
                if ($mediaIds !== []) {
                    yield ['entry' => $entry, 'media_ids' => $mediaIds];
                }
            }
        }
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
            $group = app(GalleryHeroResolver::class)->resolve($settings)['group'];

            return $group
                ->filter(static fn (GalleryHeroCandidate $candidate): bool => $candidate->kind === 'media')
                ->map(static fn (GalleryHeroCandidate $candidate): int => (int) $candidate->record->getKey())
                ->unique()->values()->all();
        }

        $galleries = app(GalleryHeroConfigurationService::class)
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

        foreach ($this->journalRichTextReferences() as $reference) {
            foreach ($reference['media_ids'] as $mediaId) {
                $ids[] = $mediaId;
            }
        }

        foreach (GalleryHeroSetting::query()->get(['id', 'configuration']) as $settings) {
            $ids = array_merge($ids, $this->galleryHeroMediaIds($settings));
        }

        foreach (PublicContentSetting::query()->get(['id', 'text_constants', 'external_links']) as $settings) {
            foreach ($settings->getAttribute('external_links') ?? [] as $row) {
                if (is_array($row) && ($id = ExternalLinks::storageIconId($row)) !== null) {
                    $ids[] = $id;
                }
            }
            foreach ($settings->getAttribute('text_constants') ?? [] as $row) {
                if (is_array($row) && ($id = TextConstants::mediaAssetId($row)) !== null) {
                    $ids[] = $id;
                }
            }
        }

        return $this->directContentMediaIds = array_values(array_unique($ids));
    }
}
