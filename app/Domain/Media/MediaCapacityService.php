<?php

namespace App\Domain\Media;

use App\Domain\Storage\SiteStorageDatabaseUsageService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class MediaCapacityService
{
    private const WARNING_RATIO = 0.85;

    public function __construct(
        private readonly SiteStorageDatabaseUsageService $databaseUsage,
    ) {}

    /**
     * @return array{
     *   configured:bool,
     *   configuration_valid:bool,
     *   measurement_available:bool,
     *   status:'unconfigured'|'healthy'|'near_capacity'|'full'|'unavailable',
     *   quota_bytes:int|null,
     *   authoritative_bytes:int|null,
     *   generated_bytes:int|null,
     *   staging_bytes:int|null,
     *   staging_files:int|null,
     *   other_private_bytes:int|null,
     *   other_private_files:int|null,
     *   reserved_upload_bytes:int|null,
     *   managed_bytes:int|null,
     *   database_bytes:int|null,
     *   site_used_bytes:int|null,
     *   reclaimable_bytes:int|null,
     *   remaining_bytes:int|null,
     *   site_used_ratio:float|null,
     *   authoritative_ratio:float|null,
     *   original_files:int|null,
     *   generated_files:int|null,
     *   authoritative_file_bytes:array<string,int>|null,
     *   database:array<string,mixed>|null
     * }
     */
    public function snapshot(): array
    {
        $quotaConfiguration = $this->quotaConfiguration();
        if (! $quotaConfiguration['valid']) {
            return $this->unavailableSnapshot(true, false, null);
        }

        $quota = $quotaConfiguration['bytes'];

        try {
            [$authoritativeBytes, $originalFiles, $authoritativeFiles] = $this->measurePrefix('originals', true);
            [$generatedBytes, $generatedFiles] = $this->measurePrefix('variants');
            [$stagingBytes, $stagingFiles] = $this->measurePrefix('incoming-media');
            [$privateBytes, $privateFiles] = $this->measurePrefix('');
            $otherPrivateBytes = max(0, $privateBytes - $authoritativeBytes - $generatedBytes - $stagingBytes);
            $otherPrivateFiles = max(0, $privateFiles - $originalFiles - $generatedFiles - $stagingFiles);
            $reservedUploadBytes = $this->measureUntransferredUploadReservations();
        } catch (Throwable) {
            return $this->unavailableSnapshot($quotaConfiguration['configured'], true, $quota);
        }

        $database = $this->databaseUsage->snapshot();
        if ($database['measurement_available'] !== true) {
            return $this->unavailableSnapshot($quotaConfiguration['configured'], true, $quota);
        }

        // Charge at least the real PostgreSQL database footprint, including
        // table/index overhead, not just the total logical row payload.
        $databaseBytes = max(
            0,
            (int) ($database['logical_bytes'] ?? 0),
            (int) ($database['physical_database_bytes'] ?? 0),
        );
        // Charge EVERY file on the private media volume, not merely the
        // familiar originals/variants/incoming-media prefixes.
        $siteUsedBytes = $privateBytes + $databaseBytes;
        $remaining = $quota === null ? null : max(0, $quota - $siteUsedBytes - $reservedUploadBytes);
        $ratio = $quota === null ? null : $siteUsedBytes / $quota;
        $status = 'healthy';

        if ($quota === null) {
            $status = 'unconfigured';
        } elseif ($siteUsedBytes >= $quota) {
            $status = 'full';
        } elseif ($ratio >= self::WARNING_RATIO) {
            $status = 'near_capacity';
        }

        return [
            'configured' => $quotaConfiguration['configured'],
            'configuration_valid' => true,
            'measurement_available' => true,
            'status' => $status,
            'quota_bytes' => $quota,
            'authoritative_bytes' => $authoritativeBytes,
            'generated_bytes' => $generatedBytes,
            'managed_bytes' => $privateBytes,
            'staging_bytes' => $stagingBytes,
            'staging_files' => $stagingFiles,
            'other_private_bytes' => $otherPrivateBytes,
            'other_private_files' => $otherPrivateFiles,
            'reserved_upload_bytes' => $reservedUploadBytes,
            'database_bytes' => $databaseBytes,
            'site_used_bytes' => $siteUsedBytes,
            'reclaimable_bytes' => 0,
            'remaining_bytes' => $remaining,
            'site_used_ratio' => $ratio,
            'authoritative_ratio' => $ratio,
            'original_files' => $originalFiles,
            'generated_files' => $generatedFiles,
            'authoritative_file_bytes' => $authoritativeFiles,
            'database' => $database,
        ];
    }

    /** @return array<string,mixed> */
    public function cachedSnapshot(): array
    {
        return Cache::rememberForever($this->displayCacheKey(), fn (): array => $this->snapshot());
    }

    /** @return array<string,mixed> */
    public function refreshCachedSnapshot(): array
    {
        $this->forgetCachedSnapshot();

        return $this->cachedSnapshot();
    }

    /**
     * Return the presentation snapshot only when another boundary has already
     * measured it. Normal admin navigation must never trigger a filesystem or
     * database-wide storage measurement on a cache miss.
     *
     * @return array<string,mixed>|null
     */
    public function cachedSnapshotIfAvailable(): ?array
    {
        $snapshot = Cache::get($this->displayCacheKey());

        return is_array($snapshot) ? $snapshot : null;
    }

    public function forgetCachedSnapshot(): void
    {
        Cache::forget($this->displayCacheKey());
    }

    public function warningThresholdPercent(): int
    {
        return (int) round(self::WARNING_RATIO * 100);
    }

    /**
     * Reserve both files before a canonical ingest; previously generated
     * derivatives already count toward measured usage and must not be
     * subtracted a second time.
     */
    public function assertCanStoreOriginal(int $bytes, int $incomingPreviewBytes = 0, bool $originalAlreadyStaged = false): void
    {
        if ($bytes <= 0 || $incomingPreviewBytes < 0) {
            throw ValidationException::withMessages(['media' => 'The uploaded media has an invalid size.']);
        }

        // A staged original already consumes site quota. Atomic rename from
        // incoming-media/ to originals/ does not add its bytes again.
        $this->assertCanStoreAdditionalBytes(($originalAlreadyStaged ? 0 : $bytes) + $incomingPreviewBytes);
    }

    /**
     * An offline re-derivation stages a new file but no new original.
     * Use the exact same authoritative admission gate as ordinary uploads.
     */
    public function assertCanStoreGenerated(int $bytes): void
    {
        if ($bytes <= 0) {
            throw ValidationException::withMessages(['media' => 'The generated media has an invalid size.']);
        }

        $this->assertCanStoreAdditionalBytes($bytes);
    }

    private function assertCanStoreAdditionalBytes(int $additionalBytes): void
    {
        $quotaConfiguration = $this->quotaConfiguration();
        if (! $quotaConfiguration['valid']) {
            throw ValidationException::withMessages(['media' => 'Storage allowance configuration could not be verified. Try the upload again later.']);
        }

        $quota = $quotaConfiguration['bytes'];
        if ($quota === null) {
            throw ValidationException::withMessages(['media' => 'The site storage allowance must be configured before saving media.']);
        }

        try {
            [$privateBytes] = $this->measurePrefix('');
            $reservedUploadBytes = $this->measureUntransferredUploadReservations();
        } catch (Throwable) {
            throw ValidationException::withMessages(['media' => 'Storage capacity could not be verified. Try the upload again later.']);
        }

        $database = $this->databaseUsage->snapshot();
        if ($database['measurement_available'] !== true) {
            throw ValidationException::withMessages(['media' => 'Storage capacity could not be verified. Try the upload again later.']);
        }

        $siteUsedBytes = $privateBytes
            + max(
                0,
                (int) ($database['logical_bytes'] ?? 0),
                (int) ($database['physical_database_bytes'] ?? 0),
            );

        // Reserved untransferred bytes protect concurrent resumable sessions
        // against ordinary media ingest or unrelated generated variants.
        if ($additionalBytes > $quota - $siteUsedBytes - $reservedUploadBytes) {
            throw ValidationException::withMessages(['media' => 'The site storage allowance is full. Remove reclaimable storage or ask the operator to increase the allowance before uploading.']);
        }
    }

    /**
     * The generated staging file is already included in the variants/ quota
     * measurement; validate its real size without reserving it twice.
     */
    public function assertWithinAllowance(): void
    {
        $snapshot = $this->snapshot();
        if ($snapshot['configuration_valid'] !== true
            || $snapshot['measurement_available'] !== true) {
            throw ValidationException::withMessages(['media' => 'Storage capacity could not be verified.']);
        }

        if ($snapshot['quota_bytes'] !== null
            && $snapshot['site_used_bytes'] > $snapshot['quota_bytes']) {
            throw ValidationException::withMessages(['media' => 'Staged media exceeds the site storage allowance.']);
        }
    }

    /**
     * A cheap upper bound for preflight checks, not admission to Storage.
     * Actual writes still require measured capacity and valid configuration.
     */
    public function configuredQuotaBytes(): ?int
    {
        return $this->quotaConfiguration()['bytes'];
    }

    /** @return array{configured:bool,valid:bool,bytes:int|null} */
    private function quotaConfiguration(): array
    {
        $configured = config('media.quota_bytes');
        if ($configured === null || $configured === '') {
            return ['configured' => false, 'valid' => true, 'bytes' => null];
        }

        if (is_int($configured)) {
            return $configured > 0
                ? ['configured' => true, 'valid' => true, 'bytes' => $configured]
                : ['configured' => true, 'valid' => false, 'bytes' => null];
        }

        if (is_string($configured) && preg_match('/^[1-9][0-9]*$/D', $configured) === 1) {
            $quota = filter_var($configured, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (is_int($quota)) {
                return ['configured' => true, 'valid' => true, 'bytes' => $quota];
            }
        }

        return ['configured' => true, 'valid' => false, 'bytes' => null];
    }

    /** @return array<string,mixed> */
    private function unavailableSnapshot(bool $configured, bool $configurationValid, ?int $quota): array
    {
        return [
            'configured' => $configured,
            'configuration_valid' => $configurationValid,
            'measurement_available' => false,
            'status' => 'unavailable',
            'quota_bytes' => $quota,
            'authoritative_bytes' => null,
            'generated_bytes' => null,
            'staging_bytes' => null,
            'staging_files' => null,
            'other_private_bytes' => null,
            'other_private_files' => null,
            'reserved_upload_bytes' => null,
            'managed_bytes' => null,
            'database_bytes' => null,
            'site_used_bytes' => null,
            'reclaimable_bytes' => null,
            'remaining_bytes' => null,
            'site_used_ratio' => null,
            'authoritative_ratio' => null,
            'original_files' => null,
            'generated_files' => null,
            'authoritative_file_bytes' => null,
            'database' => null,
        ];
    }

    private function displayCacheKey(): string
    {
        $configured = config('media.quota_bytes');
        $quotaToken = is_scalar($configured) || $configured === null
            ? var_export($configured, true)
            : get_debug_type($configured);

        return 'media-capacity:display:'.sha1((string) config('media.disk').'|'.$quotaToken);
    }

    /**
     * Count the not-yet-transferred portion of open sessions as reserved
     * capacity. The bytes already written under incoming-media/ are counted
     * separately as REAL physical staging bytes, never double-counted.
     * Inconsistent session metadata fails admission closed.
     */
    private function measureUntransferredUploadReservations(): int
    {
        $dir = storage_path('app/private/incoming-media');
        $reserved = 0;
        foreach (glob($dir.'/*.json') ?: [] as $manifest) {
            $id = basename($manifest, '.json');
            if (! Str::isUuid($id)) {
                continue;
            }
            $raw = @file_get_contents($manifest);
            $meta = is_string($raw) ? json_decode($raw, true) : null;
            if (! is_array($meta)) {
                throw new \RuntimeException('Upload staging manifest could not be measured.');
            }
            if (isset($meta['asset_id'])) {
                continue;
            }
            $total = $meta['size'] ?? null;
            $part = $dir.'/'.$id.'.part';
            $onDisk = @filesize($part);
            if (! is_int($total) || $total <= 0 || $onDisk === false || $onDisk > $total) {
                throw new \RuntimeException('Unfinished media reservation is inconsistent.');
            }
            $reserved += $total - $onDisk;
        }

        return $reserved;
    }

    /** @return array{int, int, array<string, int>} */
    private function measurePrefix(string $prefix, bool $captureFiles = false): array
    {
        $disk = Storage::disk((string) config('media.disk'));
        $bytes = 0;
        $files = 0;
        $fileBytes = [];

        foreach ($disk->allFiles($prefix) as $path) {
            $size = $disk->size($path);
            $bytes += $size;
            $files++;

            if ($captureFiles) {
                $fileBytes[$path] = $size;
            }
        }

        return [$bytes, $files, $fileBytes];
    }
}
