<?php

namespace App\Domain\Media;

use App\Domain\Admin\AdminAuditService;
use App\Domain\Admin\AdminUndoContext;
use App\Domain\Artwork\ArtworkDraftService;
use App\Domain\Content\CustomPageEditorialService;
use App\Domain\Content\ExternalLinks;
use App\Domain\Content\GalleryHeroConfigurationService;
use App\Domain\Content\JournalEntryMediaService;
use App\Domain\Content\RichTextMediaReference;
use App\Domain\Content\TextConstants;
use App\Domain\Publication\PublicationMediaCleanupService;
use App\Domain\Publication\PublicationSnapshot;
use App\Jobs\PrepareMediaRightsImage;
use App\Models\Artwork;
use App\Models\ArtworkMedia;
use App\Models\CustomPageSetting;
use App\Models\GalleryHeroSetting;
use App\Models\MediaAsset;
use App\Models\PublicContentSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MediaAssetEditorialService
{
    public function __construct(
        private readonly AdminAuditService $adminAuditService,
        private readonly AdminUndoContext $undoContext,
        private readonly MediaReferenceQuery $referenceQuery,
        private readonly ArtworkDraftService $artworkDrafts,
        private readonly JournalEntryMediaService $journalMedia,
        private readonly CustomPageEditorialService $customPages,
        private readonly PublicationMediaCleanupService $publicationMediaCleanup,
    ) {}

    /** Initial, editable Storage description derived from the filename.
     * This is not image recognition or an author-supplied ALT override.
     */
    public static function defaultAltTextFromFilename(string $filename): string
    {
        $stem = trim((string) pathinfo(basename(str_replace('\\', '/', $filename)), PATHINFO_FILENAME));
        $label = trim((string) preg_replace('/[_-]+/u', ' ', $stem));

        return mb_substr($label !== '' ? $label : 'Uploaded media', 0, 500);
    }

    public function updateMetadata(MediaAsset $asset, array $data): MediaAsset
    {
        $actor = $this->adminAuditService->requireActor();
        $fresh = $asset->fresh();
        if (! $fresh instanceof MediaAsset || $fresh->getAttribute('state') === 'deleted') {
            throw ValidationException::withMessages(['media' => 'Deleted media cannot be edited.']);
        }

        $allowed = ['alt_text', 'credit', 'copyright_notice', 'copyright_notice_mode', 'file_creator', 'file_rights_holder', 'rights_usage_terms', 'license_inquiry_url'];
        if (array_diff(array_keys($data), $allowed) !== []) {
            throw ValidationException::withMessages(['media' => 'Only media editorial metadata can be changed.']);
        }

        $values = [];
        if (array_key_exists('alt_text', $data)) {
            $values['alt_text'] = $this->plainText($data['alt_text'], 500, false);
        }
        if (array_key_exists('credit', $data)) {
            $values['credit'] = $this->plainText($data['credit'], 240, true);
        }
        foreach (['file_creator' => 240, 'file_rights_holder' => 240, 'rights_usage_terms' => null] as $field => $maxLength) {
            if (array_key_exists($field, $data)) {
                $values[$field] = $this->plainText($data[$field], $maxLength, true);
            }
        }
        if (array_key_exists('license_inquiry_url', $data)) {
            $url = $this->plainText($data['license_inquiry_url'], 2048, true);
            if ($url !== null && (filter_var($url, FILTER_VALIDATE_URL) === false
                || parse_url($url, PHP_URL_SCHEME) !== 'https'
                || ! is_string(parse_url($url, PHP_URL_HOST)))) {
                throw ValidationException::withMessages([
                    'license_inquiry_url' => 'Enter a valid HTTPS license or rights inquiry URL.',
                ]);
            }
            $values['license_inquiry_url'] = $url;
        }
        if (array_key_exists('copyright_notice_mode', $data)) {
            $mode = $data['copyright_notice_mode'];
            if (! is_string($mode) || ! in_array($mode, MediaAsset::COPYRIGHT_MODES, true)) {
                throw ValidationException::withMessages([
                    'copyright_notice_mode' => 'Choose whether copyright is inherited, overridden, or omitted.',
                ]);
            }
            $values['copyright_notice_mode'] = $mode;
            $values['copyright_notice'] = $mode === MediaAsset::COPYRIGHT_OVERRIDE
                ? $this->plainText($data['copyright_notice'] ?? null, 500, true)
                : null;
        } elseif (array_key_exists('copyright_notice', $data)) {
            $notice = $this->plainText($data['copyright_notice'], 500, true);
            $values['copyright_notice'] = $notice;
            $values['copyright_notice_mode'] = $notice === null
                ? MediaAsset::COPYRIGHT_INHERIT
                : MediaAsset::COPYRIGHT_OVERRIDE;
        }

        return DB::transaction(function () use ($fresh, $values, $actor): MediaAsset {
            $fresh->fill($values);
            if ($fresh->isDirty()) {
                $rightsChanged = array_intersect(array_keys($fresh->getDirty()), [
                    'credit', 'copyright_notice', 'copyright_notice_mode', 'file_creator',
                    'file_rights_holder', 'rights_usage_terms', 'license_inquiry_url',
                ]) !== [];
                $fresh->save();
                $this->adminAuditService->record($actor, 'media.metadata_updated', 'media_asset', $fresh->getKey());
                if ($rightsChanged && config('media.rights_preparation_enabled', false) === true) {
                    PrepareMediaRightsImage::dispatch((int) $fresh->getKey())->afterCommit();
                }
            }

            return $fresh;
        });
    }

    public function updatePrimaryAltOverride(Artwork $artwork, ?string $altTextOverride): ArtworkMedia
    {
        $actor = $this->adminAuditService->requireActor();
        $freshArtwork = $artwork->fresh();
        if (! $freshArtwork instanceof Artwork) {
            throw ValidationException::withMessages(['media' => 'Artwork media could not be found.']);
        }

        $usage = ArtworkMedia::query()
            ->where('artwork_id', $freshArtwork->getKey())
            ->where('role', 'primary')
            ->with('mediaAsset')
            ->first();
        if (! $usage instanceof ArtworkMedia) {
            throw ValidationException::withMessages(['media' => 'A primary media asset is required.']);
        }

        $mediaAsset = $usage->getRelationValue('mediaAsset');
        if (! $mediaAsset instanceof MediaAsset || $mediaAsset->getAttribute('state') === 'deleted') {
            throw ValidationException::withMessages(['media' => 'The primary media asset is unavailable.']);
        }

        $value = $this->plainText($altTextOverride, 500, false);

        return DB::transaction(function () use ($usage, $value, $freshArtwork, $mediaAsset, $actor): ArtworkMedia {
            if ($usage->getAttribute('alt_text_override') === $value) {
                return $usage;
            }

            $usage->setAttribute('alt_text_override', $value);
            $usage->save();
            $this->adminAuditService->record(
                $actor,
                'artwork.primary_media_alt_updated',
                'artwork',
                $freshArtwork->getKey(),
                ['media_asset_id' => (int) $mediaAsset->getKey()],
            );

            return $usage;
        });
    }

    /**
     * All affected Working references and explicitly confirmed primary Artwork
     * deletions are reconciled in the canonical media transaction. Incomplete
     * Artworks stay in their Gallery as drafts unless selected for deletion.
     */
    public function delete(MediaAsset $asset, ?MediaDeletionOptions $options = null): bool
    {
        $options ??= new MediaDeletionOptions;
        $actor = $this->adminAuditService->requireActor();
        $assetId = (int) $asset->getKey();
        $keys = [];
        $deferCleanup = false;

        $changed = DB::transaction(function () use ($assetId, $actor, $options, &$keys, &$deferCleanup): bool {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);
            $deferCleanup = DB::table('committed.media_assets')
                ->where('id', $assetId)
                ->where('state', '<>', 'deleted')
                ->exists();
            /** @var MediaAsset|null $locked */
            $locked = MediaAsset::query()
                ->whereKey($assetId)
                ->with('variants')
                ->lockForUpdate()
                ->first();
            if (! $locked instanceof MediaAsset) {
                throw ValidationException::withMessages(['media' => 'Media could not be found.']);
            }

            $keys = $this->storageKeys($locked);
            if ($locked->getAttribute('state') === 'deleted') {
                if ($options->deleteArtworkIds !== []) {
                    throw ValidationException::withMessages(['media' => 'The original file has already been deleted. Reopen the deletion dialog.']);
                }

                return false;
            }

            // Immediate Stage Discard has no review dialog. A duplicate
            // Storage file may already belong to other content, which must
            // never be detached silently by a one-click action.
            if ($options->requireUnreferenced) {
                $this->referenceQuery->forgetContentReferences();
                if ($this->referenceQuery->isReferenced($locked)) {
                    throw ValidationException::withMessages([
                        'media' => 'This file is used elsewhere. It was not discarded. Remove its existing references in Storage before deleting it.',
                    ]);
                }
            }

            $deleteArtworkIds = array_values(array_unique(array_map('intval', $options->deleteArtworkIds)));
            if ($options->reviewedPrimaryArtworkIds !== null || $deleteArtworkIds !== []) {
                $currentPrimaryIds = ArtworkMedia::query()
                    ->where('media_asset_id', $assetId)
                    ->where('role', 'primary')
                    ->orderBy('artwork_id')
                    ->lockForUpdate()
                    ->pluck('artwork_id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                if ($options->reviewedPrimaryArtworkIds !== null) {
                    $reviewed = array_values(array_unique(array_map('intval', $options->reviewedPrimaryArtworkIds)));
                    sort($reviewed);
                    if ($reviewed !== $currentPrimaryIds) {
                        throw ValidationException::withMessages([
                            'media' => 'The primary Artwork references changed. Reopen Delete to review the affected Artworks.',
                        ]);
                    }
                }

                if (array_diff($deleteArtworkIds, $currentPrimaryIds)) {
                    throw ValidationException::withMessages([
                        'media' => 'A selected Artwork no longer uses this file as its primary media. Reopen Delete.',
                    ]);
                }
            }

            $this->undoContext->withoutReceipts(function () use ($locked, $actor, $deleteArtworkIds): void {
                if ($this->referenceQuery->isReferenced($locked)) {
                    $this->removeCanonicalReferences($locked, $actor, $deleteArtworkIds);
                    // A missing reference-detach path must never make a still
                    // used original eligible for physical cleanup.
                    $this->referenceQuery->forgetContentReferences();
                    if ($this->referenceQuery->isReferenced($locked)) {
                        throw ValidationException::withMessages([
                            'media' => 'This media is still referenced by site content. Its file was not deleted. Remove the remaining content references first.',
                        ]);
                    }
                }

                $locked->variants()->update(['state' => 'deleted']);
                $locked->setAttribute('state', 'deleted');
                $locked->save();
                $this->adminAuditService->record($actor, 'media.deleted', 'media_asset', $locked->getKey());
            });

            // Durable outbox inside the same transaction as the logical
            // deletion: a crash after commit cannot strand physical files.
            // Committed/history-owned files remain queued until safe.
            $this->publicationMediaCleanup->queue($assetId, $keys);

            return true;
        });

        if ($changed && ! $deferCleanup) {
            // Opportunistic immediate cleanup, with the durable outbox as
            // recovery if deletion fails or the process is interrupted.
            if ($this->publicationMediaCleanup->deleteNow($keys)) {
                // A retained historical checkpoint can postpone cleanup
                // even when the current Committed asset is deleted.
                $this->publicationMediaCleanup->acknowledgeRemoved($assetId, $keys);
            }
        }

        return $changed;
    }

    /** @param list<int> $deleteArtworkIds */
    private function removeCanonicalReferences(MediaAsset $asset, User $actor, array $deleteArtworkIds): void
    {
        $assetId = (int) $asset->getKey();

        /** @var EloquentCollection<int, ArtworkMedia> $artworkUsages */
        $artworkUsages = ArtworkMedia::query()
            ->where('media_asset_id', $assetId)
            ->orderBy('artwork_id')
            ->orderBy('position')
            ->lockForUpdate()
            ->get();

        foreach ($artworkUsages->groupBy('artwork_id') as $artworkId => $usages) {
            /** @var Artwork $artwork */
            $artwork = Artwork::query()->whereKey((int) $artworkId)->lockForUpdate()->firstOrFail();
            $removedPrimary = $usages->contains(
                static fn (ArtworkMedia $usage): bool => $usage->getAttribute('role') === 'primary',
            );

            if (in_array((int) $artworkId, $deleteArtworkIds, true)) {
                // The existing Artwork domain owns its deletion, audit and
                // Gallery position normalization. Other attached media stay
                // in Storage unless separately deleted.
                $this->artworkDrafts->delete($artwork);

                continue;
            }

            foreach ($usages as $usage) {
                $usage->delete();
            }
            $this->normalizeArtworkAdditionalPositions((int) $artworkId);

            $action = 'artwork.media_reference_removed';
            if ($removedPrimary && (string) $artwork->getAttribute('state') === 'published') {
                $artwork->forceFill(['state' => 'draft'])->save();
                $action = 'artwork.unpublished';
            }

            $this->adminAuditService->record(
                $actor,
                $action,
                'artwork',
                (int) $artwork->getKey(),
                ['media_asset_id' => $assetId],
            );

            // A draft with no primary image remains in its Gallery and keeps
            // its position. Public queries already exclude incomplete drafts.
        }

        $this->journalMedia->detachAsset($asset);

        /** @var EloquentCollection<int, PublicContentSetting> $settings */
        $settings = PublicContentSetting::query()
            ->where('favicon_media_asset_id', $assetId)
            ->lockForUpdate()
            ->get();
        foreach ($settings as $setting) {
            $setting->setAttribute('favicon_media_asset_id', null);
            $setting->save();
            $this->adminAuditService->record(
                $actor,
                'public_content_setting.favicon_removed',
                'public_content_setting',
                (int) $setting->getKey(),
                ['media_asset_id' => $assetId],
            );
        }

        foreach (PublicContentSetting::query()->whereNotNull('text_constants')->lockForUpdate()->get() as $setting) {
            $constants = $setting->getAttribute('text_constants');
            $retained = array_values(array_filter(
                $constants,
                static fn (array $row): bool => TextConstants::mediaAssetId($row) !== $assetId,
            ));
            if ($retained === $constants) {
                continue;
            }

            $setting->setAttribute('text_constants', $retained);
            $setting->save();
            $this->adminAuditService->record(
                $actor,
                'public_content_setting.media_constant_removed',
                'public_content_setting',
                (int) $setting->getKey(),
                ['media_asset_id' => $assetId],
            );
        }

        foreach (PublicContentSetting::query()->whereNotNull('external_links')->lockForUpdate()->get() as $setting) {
            $links = $setting->getAttribute('external_links');
            $updated = array_map(static function (array $row) use ($assetId): array {
                if (ExternalLinks::storageIconId($row) === $assetId) {
                    unset($row['icon_media_asset_id']);
                }

                return $row;
            }, $links);

            if ($updated !== $links) {
                $setting->setAttribute('external_links', $updated);
                $setting->save();
                $this->adminAuditService->record(
                    $actor,
                    'public_content_setting.external_link_icon_removed',
                    'public_content_setting',
                    (int) $setting->getKey(),
                    ['media_asset_id' => $assetId],
                );
            }
        }

        $this->removeCustomPageReferences($assetId);
        $this->removeGalleryHeroReferences($assetId);
    }

    private function removeCustomPageReferences(int $assetId): void
    {
        /** @var EloquentCollection<int, CustomPageSetting> $customPages */
        $customPages = CustomPageSetting::query()->orderBy('id')->lockForUpdate()->get();
        foreach ($customPages as $settings) {
            if (! $this->referenceQuery->customPageReferencesAsset($settings, $assetId)) {
                continue;
            }

            $blocks = $settings->components();
            for ($index = count($blocks) - 1; $index >= 0; $index--) {
                $block = $blocks[$index] ?? null;
                if (! is_array($block)) {
                    continue;
                }

                $result = $this->withoutMediaReference($block, $assetId);
                if ($result === null) {
                    $this->customPages->deleteBlock($settings, $index, (string) $block['type']);
                } elseif ($result !== $block) {
                    $this->customPages->updateBlock($settings, $index, (string) $block['type'], $result);
                }
            }
        }
    }

    private function removeGalleryHeroReferences(int $assetId): void
    {
        /** @var EloquentCollection<int, GalleryHeroSetting> $settingsRows */
        $settingsRows = GalleryHeroSetting::query()->orderBy('id')->lockForUpdate()->get();
        $editor = app(GalleryHeroConfigurationService::class);

        foreach ($settingsRows as $settings) {
            if (! $this->referenceQuery->galleryHeroReferencesAsset($settings, $assetId)) {
                continue;
            }

            $configuration = $editor->configuration($settings);
            foreach ($configuration['dummy_galleries'] as $gallery) {
                foreach ($gallery['members'] as $member) {
                    if ((int) ($member['media_asset_id'] ?? 0) !== $assetId) {
                        continue;
                    }
                    $editor->removeDummyMember($settings, (int) $gallery['id'], $editor::memberKey($member));
                }
            }
        }
    }

    /**
     * Canonical inverse of MediaReferenceQuery::componentMediaIds(). Leave
     * unrelated nested editorial content intact. Only a leaf Custom Page
     * Media components can be removed without discarding unrelated Rich Text
     * or Grid areas; content ownership remains in CustomPageSetting.
     *
     * @param  array<string,mixed>  $component
     * @return array<string,mixed>|null
     */
    private function withoutMediaReference(array $component, int $assetId): ?array
    {
        $type = $component['type'] ?? null;

        if (in_array($type, CustomPageSetting::MEDIA_COMPONENT_TYPES, true)
            && is_numeric($component['media_asset_id'] ?? null)
            && (int) $component['media_asset_id'] === $assetId) {
            return null;
        }

        if ($type === 'text') {
            $component['body'] = $this->removeRichTextReference($component['body'] ?? null, $assetId);
        }

        return $component;
    }

    private function removeRichTextReference(mixed $source, int $assetId): mixed
    {
        if (! is_string($source) || ! in_array($assetId, RichTextMediaReference::ids($source), true)) {
            return $source;
        }

        $clean = RichTextMediaReference::remove($source, $assetId);

        return $clean === '' ? null : $clean;
    }

    private function normalizeArtworkAdditionalPositions(int $artworkId): void
    {
        /** @var EloquentCollection<int, ArtworkMedia> $rows */
        $rows = ArtworkMedia::query()
            ->where('artwork_id', $artworkId)
            ->where('role', 'additional')
            ->orderBy('position')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        foreach ($rows as $index => $usage) {
            $position = $index + 1;
            if ((int) $usage->getAttribute('position') !== $position) {
                $usage->setAttribute('position', $position);
                $usage->save();
            }
        }
    }

    /** @return array<string> */
    private function storageKeys(MediaAsset $asset): array
    {
        $keys = [(string) $asset->getAttribute('storage_key')];
        foreach ($asset->getRelationValue('variants') as $variant) {
            $keys[] = (string) $variant->getAttribute('storage_key');
        }

        return array_values(array_unique(array_filter($keys, static fn (string $key): bool => $key !== '')));
    }

    private function plainText(mixed $value, ?int $maxLength, bool $emptyToNull): ?string
    {
        if ($value !== null && ! is_string($value)) {
            throw ValidationException::withMessages(['media' => 'Media metadata must be plain text.']);
        }
        if ($value === null) {
            return null;
        }
        if ($maxLength !== null && mb_strlen($value) > $maxLength) {
            throw ValidationException::withMessages(['media' => 'Media metadata exceeds its maximum length.']);
        }

        $value = trim($value);

        return $emptyToNull && $value === '' ? null : $value;
    }
}
