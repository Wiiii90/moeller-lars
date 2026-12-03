<?php

namespace App\Domain\Media;

use App\Models\MediaAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MediaIntegrityService
{
    /** @return list<string> */
    public function issues(MediaAsset $asset): array
    {
        $fresh = $asset->fresh(['variants']);
        if (! $fresh instanceof MediaAsset) {
            return ['original_missing'];
        }

        // A logically deleted original can legitimately remain while
        // Publication still owns it. Verify retained bytes without reporting
        // their presence as a zombie; missing deleted bytes can be normal.
        $deleted = $fresh->getAttribute('state') === 'deleted';
        $disk = Storage::disk(config('media.disk'));
        $issues = [];
        $originalKey = (string) $fresh->getAttribute('storage_key');
        if (! $deleted || $this->exists($disk, $originalKey)) {
            $issues = [...$issues, ...$this->checkFile($disk, $originalKey, $fresh->getAttributes(), 'original')];
        }

        foreach ($fresh->getRelationValue('variants') as $variant) {
            $id = (int) $variant->getKey();
            $key = 'variant:'.$id.':';
            $state = (string) $variant->getAttribute('state');
            $variantKey = (string) $variant->getAttribute('storage_key');
            if ($state === 'deleted' || $deleted) {
                // Retained variant files still need a valid checksum, but
                // their absence alone does not imply a broken active preview.
                if ($this->exists($disk, $variantKey)) {
                    $issues = [...$issues, ...$this->checkFile($disk, $variantKey, $variant->getAttributes(), $key)];
                }

                continue;
            }
            if ($state === 'stale' && ! $this->exists($disk, $variantKey)) {
                continue;
            }
            $issues = [...$issues, ...$this->checkFile($disk, $variantKey, $variant->getAttributes(), $key)];
            if (
                $state === 'available'
                && in_array((string) $variant->getAttribute('variant_kind'), [
                    MediaIngestService::THUMBNAIL_KIND,
                    MediaIngestService::VIDEO_POSTER_KIND,
                ], true)
            ) {
                if ($variant->getAttribute('mime_type') !== 'image/webp') {
                    $issues[] = $key.'public_thumbnail_mime_invalid';
                }
                $width = $variant->getAttribute('width');
                $height = $variant->getAttribute('height');
                if (! is_int($width) || ! is_int($height) || $width <= 0 || $height <= 0 || max($width, $height) > MediaIngestService::THUMBNAIL_MAX_EDGE) {
                    $issues[] = $key.'public_thumbnail_dimensions_invalid';
                }
            }
        }

        $mime = (string) $fresh->getAttribute('mime_type');
        if ($fresh->getAttribute('state') === 'available' && MediaTypePolicy::isImage($mime)
            && MediaPreviewVariant::imageThumbnail($fresh) === null) {
            $issues[] = 'required_image_thumbnail_unavailable';
        }
        if ($fresh->getAttribute('state') === 'available' && MediaTypePolicy::isVideo($mime)
            && MediaPreviewVariant::videoPoster($fresh) === null) {
            $issues[] = 'required_video_poster_unavailable';
        }

        return array_values(array_unique($issues));
    }

    /**
     * Read-only evidence for all retained originals, variants and selected
     * rights files, including historical-only bytes. Identical expectations
     * are checked once, even when many checkpoints share the same file.
     *
     * @return array{ok:bool, expectations:int, required:int, verified:int, optional_missing:int, manifest_sha256:string, failures:list<array{key:string,issues:list<string>}>}
     */
    public function retainedEvidence(): array
    {
        $disk = Storage::disk(config('media.disk'));
        $manifest = hash_init('sha256');
        $expectations = $required = $verified = $optionalMissing = 0;
        $failures = [];

        $rows = DB::cursor(<<<'SQL'
            WITH retained AS (
                SELECT storage_key, sha256, byte_size::text, mime_type,
                    state IS DISTINCT FROM 'deleted' AS required, false AS missing_owner
                FROM public.media_assets
                UNION ALL
                SELECT storage_key, sha256, byte_size::text, mime_type,
                    state IS DISTINCT FROM 'deleted', false
                FROM committed.media_assets
                UNION ALL
                SELECT variant.storage_key, variant.sha256, variant.byte_size::text, variant.mime_type,
                    variant.state NOT IN ('deleted', 'stale') AND asset.state IS DISTINCT FROM 'deleted',
                    asset.id IS NULL
                FROM public.media_variants variant
                LEFT JOIN public.media_assets asset ON asset.id = variant.media_asset_id
                UNION ALL
                SELECT variant.storage_key, variant.sha256, variant.byte_size::text, variant.mime_type,
                    variant.state NOT IN ('deleted', 'stale') AND asset.state IS DISTINCT FROM 'deleted',
                    asset.id IS NULL
                FROM committed.media_variants variant
                LEFT JOIN committed.media_assets asset ON asset.id = variant.media_asset_id
                UNION ALL
                SELECT payload->>'storage_key', payload->>'sha256', payload->>'byte_size', payload->>'mime_type',
                    payload->>'state' IS DISTINCT FROM 'deleted', false
                FROM public.publication_version_rows WHERE table_name = 'media_assets'
                UNION ALL
                SELECT variant.payload->>'storage_key', variant.payload->>'sha256',
                    variant.payload->>'byte_size', variant.payload->>'mime_type',
                    COALESCE(variant.payload->>'state' NOT IN ('deleted', 'stale'), true)
                        AND asset.payload->>'state' IS DISTINCT FROM 'deleted',
                    asset.row_key IS NULL
                FROM public.publication_version_rows variant
                LEFT JOIN public.publication_version_rows asset
                    ON asset.publication_checkpoint_id = variant.publication_checkpoint_id
                    AND asset.table_name = 'media_assets'
                    AND asset.row_key = variant.payload->>'media_asset_id'
                WHERE variant.table_name = 'media_variants'
                UNION ALL
                SELECT artifact.storage_key, artifact.sha256, artifact.byte_size::text, artifact.mime_type,
                    true, (artifact.id IS NULL
                        OR artifact.media_asset_id IS DISTINCT FROM selection.media_asset_id
                        OR artifact.role IS DISTINCT FROM selection.role
                        OR (selection.role = 'original' AND selection.source_id IS DISTINCT FROM selection.media_asset_id))
                FROM public.media_rights_artifact_selections selection
                LEFT JOIN public.media_rights_artifacts artifact ON artifact.id = selection.media_rights_artifact_id
            )
            SELECT storage_key, sha256, byte_size, mime_type,
                bool_or(COALESCE(required, true)) AS required, bool_or(missing_owner) AS missing_owner
            FROM retained
            GROUP BY storage_key, sha256, byte_size, mime_type
            ORDER BY storage_key COLLATE "C", sha256 COLLATE "C", byte_size COLLATE "C", mime_type COLLATE "C"
            SQL);

        foreach ($rows as $row) {
            $expectations++;
            $key = (string) $row->storage_key;
            $needed = (bool) $row->required;
            $required += (int) $needed;
            $record = (array) $row;
            hash_update($manifest, json_encode($record, JSON_THROW_ON_ERROR)."\n");

            // Never normalize a corrupt historical key into a different file.
            $issues = [];
            if ($row->missing_owner) {
                $issues[] = 'retained_owner_invalid';
            }
            if ((! str_starts_with($key, 'originals/') && ! str_starts_with($key, 'variants/'))
                || str_contains($key, '\\') || preg_match('/[\x00-\x1f\x7f]/', $key)
                || array_intersect(explode('/', $key), ['', '.', '..']) !== []) {
                $issues[] = 'retained_key_invalid';
            }
            if (! preg_match('/^[a-f0-9]{64}$/D', (string) $row->sha256)
                || ! ctype_digit((string) $row->byte_size)
                || ! is_string($row->mime_type) || $row->mime_type === '') {
                $issues[] = 'retained_metadata_invalid';
            }

            if ($issues === []) {
                if (! $needed && ! $this->exists($disk, $key)) {
                    $optionalMissing++;

                    continue;
                }
                $issues = $this->checkFile($disk, $key, $record, 'retained:');
            }
            if ($issues === []) {
                $verified++;
            } else {
                $failures[] = ['key' => $key, 'issues' => $issues];
            }
        }

        return [
            'ok' => $failures === [],
            'expectations' => $expectations,
            'required' => $required,
            'verified' => $verified,
            'optional_missing' => $optionalMissing,
            'manifest_sha256' => hash_final($manifest),
            'failures' => $failures,
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return list<string>
     */
    private function checkFile(mixed $disk, string $key, array $record, string $prefix): array
    {
        if (! $this->exists($disk, $key)) {
            return [$prefix === 'original' ? 'original_missing' : $prefix.'missing'];
        }

        $issues = [];
        $readableError = $prefix === 'original' ? 'original_unreadable' : $prefix.'unreadable';
        try {
            $size = $disk->size($key);
            $stream = $disk->readStream($key);
            if (! is_resource($stream)) {
                return [$readableError];
            }
            try {
                $hash = hash_init('sha256');
                $hashed = hash_update_stream($hash, $stream);
                if ($hashed !== (int) $size) {
                    return [$readableError];
                }
                $sha256 = hash_final($hash);
            } finally {
                fclose($stream);
            }
            $mime = $this->mimeFromPath($disk->path($key));
        } catch (Throwable) {
            return [$readableError];
        }

        if ($size !== (int) $record['byte_size']) {
            $issues[] = $prefix === 'original' ? 'original_size_mismatch' : $prefix.'size_mismatch';
        }
        if (! hash_equals((string) $record['sha256'], $sha256)) {
            $issues[] = $prefix === 'original' ? 'original_checksum_mismatch' : $prefix.'checksum_mismatch';
        }
        if ($mime !== (string) $record['mime_type']) {
            $issues[] = $prefix === 'original' ? 'original_mime_mismatch' : $prefix.'mime_mismatch';
        }

        return $issues;
    }

    private function exists(mixed $disk, string $key): bool
    {
        try {
            return $key !== '' && $disk->exists($key);
        } catch (Throwable) {
            return false;
        }
    }

    private function mimeFromPath(string $path): ?string
    {
        $info = finfo_open(FILEINFO_MIME_TYPE);
        if ($info === false) {
            return null;
        }
        try {
            $mime = finfo_file($info, $path);
        } finally {
            finfo_close($info);
        }

        return is_string($mime) ? $mime : null;
    }
}
