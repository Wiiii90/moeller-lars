<?php

namespace App\Filament\Support;

use App\Domain\Media\MediaCapacityService;
use App\Domain\Media\MediaReferenceQuery;
use App\Domain\Media\MediaStorageBreakdown;
use App\Domain\Media\MediaStorageUnits;
use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

final class StorageWorkspaceOverview
{
    public function __construct(
        private readonly MediaCapacityService $capacityService,
        private readonly MediaReferenceCatalog $catalog,
        private readonly MediaReferenceQuery $referenceQuery,
        private readonly MediaStorageBreakdown $breakdown,
    ) {}

    /**
     * @return array{
     *   capacity:array<string,mixed>,
     *   breakdown:list<array<string,mixed>>,
     *   attention:array<string,mixed>
     * }
     */
    public function snapshot(bool $measure = false): array
    {
        $snapshot = $measure
            ? $this->capacityService->cachedSnapshot()
            : $this->capacityService->cachedSnapshotIfAvailable();

        if (! is_array($snapshot)) {
            return [
                'capacity' => $this->unmeasuredCapacity(),
                'breakdown' => [],
                'attention' => [
                    'targets' => [],
                    'capacity_segments' => [],
                ],
            ];
        }

        $analysis = $this->analyze($this->authoritativeFiles($snapshot));
        $breakdown = array_map(function (array $row): array {
            $row['display_bytes'] = MediaStorageUnits::formatBytes((int) $row['bytes']);
            $row['usage_filter'] = $this->usageFilterForArea((string) ($row['key'] ?? ''));

            return $row;
        }, $this->analysisRows($analysis, 'breakdown'));

        $targets = array_map(function (array $row): array {
            $row['display_bytes'] = MediaStorageUnits::formatBytes($row['bytes']);

            return $row;
        }, $this->analysisRows($analysis, 'target_breakdown'));

        $attention = is_array($analysis['attention'] ?? null) ? $analysis['attention'] : [];
        foreach (['largest_file', 'largest_area', 'largest_gallery', 'largest_unreferenced'] as $key) {
            if (is_array($attention[$key] ?? null)) {
                $attention[$key]['display_bytes'] = MediaStorageUnits::formatBytes(
                    (int) ($attention[$key]['bytes'] ?? 0),
                );
            }
        }

        $attention['unreferenced_display_bytes'] = MediaStorageUnits::formatBytes(
            (int) ($attention['unreferenced_bytes'] ?? 0),
        );
        $attention['targets'] = $targets;
        $attention['capacity_segments'] = $this->capacitySegments($snapshot);

        $uncatalogued = collect($breakdown)->first(
            static fn (array $row): bool => ($row['key'] ?? null) === 'uncatalogued',
        );
        $attention['uncatalogued_files'] = is_array($uncatalogued) ? (int) ($uncatalogued['files'] ?? 0) : 0;
        $attention['uncatalogued_display_bytes'] = is_array($uncatalogued)
            ? (string) $uncatalogued['display_bytes']
            : '0 B';

        return [
            'capacity' => $this->capacity($snapshot),
            'breakdown' => $breakdown,
            'attention' => $attention,
        ];
    }

    /** @param array<string,mixed> $snapshot @return array<string,mixed> */
    private function capacity(array $snapshot): array
    {
        $ratioValue = $snapshot['site_used_ratio'] ?? $snapshot['authoritative_ratio'] ?? null;
        $ratio = is_numeric($ratioValue) ? (float) $ratioValue : null;
        $configurationValid = (bool) ($snapshot['configuration_valid'] ?? false);
        $configured = (bool) ($snapshot['configured'] ?? false);
        $measurementAvailable = (bool) ($snapshot['measurement_available'] ?? false);
        $status = (string) ($snapshot['status'] ?? 'unavailable');
        $allowance = $configured && $configurationValid
            ? MediaStorageUnits::formatBytes($snapshot['quota_bytes'] ?? null)
            : '—';
        $remaining = $configured && $measurementAvailable
            ? MediaStorageUnits::formatBytes($snapshot['remaining_bytes'] ?? null)
            : '—';

        return [
            'configured' => $configured,
            'configuration_valid' => $configurationValid,
            'measurement_available' => $measurementAvailable,
            'status' => $status,
            'status_tone' => match ($status) {
                'healthy' => 'success',
                'near_capacity' => 'warning',
                'full', 'unavailable' => 'danger',
                default => 'neutral',
            },
            'status_label' => match ($status) {
                'full' => 'Allowance full',
                'near_capacity' => 'Near capacity',
                'healthy' => 'Storage healthy',
                'unavailable' => $configurationValid ? 'Measurement unavailable' : 'Allowance unavailable',
                default => 'Allowance not configured',
            },
            'percent' => $configured && $measurementAvailable && $ratio !== null
                ? round(min(1, max(0, $ratio)) * 100, 1)
                : null,
            'site_used' => MediaStorageUnits::formatBytes($snapshot['site_used_bytes'] ?? $snapshot['authoritative_bytes'] ?? null),
            'authoritative' => MediaStorageUnits::formatBytes($snapshot['authoritative_bytes'] ?? null),
            'generated' => MediaStorageUnits::formatBytes($snapshot['generated_bytes'] ?? null),
            'remaining' => $remaining,
            'allowance' => $allowance,
            'remaining_detail' => match (true) {
                ! $configurationValid => 'Allowance unavailable',
                ! $configured => 'No allowance configured',
                ! $measurementAvailable => 'Measurement unavailable',
                default => 'of '.$allowance.' allowance',
            },
            'warning_threshold' => $this->capacityService->warningThresholdPercent().'%',
        ];
    }

    /** @return array<string,mixed> */
    private function unmeasuredCapacity(): array
    {
        return [
            'configured' => false,
            'configuration_valid' => true,
            'measurement_available' => false,
            'status' => 'not_measured',
            'status_tone' => 'neutral',
            'status_label' => 'Measurement needed',
            'percent' => null,
            'site_used' => '—',
            'authoritative' => '—',
            'generated' => '—',
            'remaining' => '—',
            'allowance' => '—',
            'remaining_detail' => 'Awaiting measurement',
            'warning_threshold' => $this->capacityService->warningThresholdPercent().'%',
        ];
    }

    /** @param array<string,int> $authoritativeFiles @return array<string,mixed> */
    private function analyze(array $authoritativeFiles): array
    {
        /** @var EloquentCollection<int, MediaAsset> $assets */
        $assets = new EloquentCollection;
        if ($authoritativeFiles !== []) {
            $query = MediaAsset::query()->whereIn('storage_key', array_keys($authoritativeFiles));
            $this->catalog->eagerLoad($query);
            $assets = $query->get();
        }

        $referencesByAssetId = $this->referencesByAssetId($assets);
        $referencedIds = $this->referenceQuery->referencedIds(
            $assets->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all(),
        );

        return $this->breakdown->analyze(
            $authoritativeFiles,
            $assets,
            $referencesByAssetId,
            $referencedIds,
        );
    }

    /**
     * Add Storage-specific area/target metadata to the canonical concrete
     * reference rows without changing the shared Files reference payload.
     *
     * @return list<array{area:string,area_label:string,target_key:string,target_label:string,type:string,label:string,url:?string}>
     */
    private function storageReferences(MediaAsset $asset): array
    {
        $rows = [];

        foreach ($this->catalog->references($asset) as $reference) {
            $type = trim($reference['type']);
            $label = trim($reference['label']);
            $url = $reference['url'];
            [$area, $areaLabel, $targetLabel] = $this->context($type, $label);

            $rows[] = [
                'area' => $area,
                'area_label' => $areaLabel,
                'target_key' => 'reference:'.sha1(implode('|', [$area, $type, $targetLabel, $url ?? ''])),
                'target_label' => $targetLabel,
                'type' => $type,
                'label' => $label,
                'url' => $url,
            ];
        }

        $unique = [];
        foreach ($rows as $row) {
            $unique[implode('|', [$row['target_key'], $row['type'], $row['label'], $row['url'] ?? ''])] = $row;
        }

        return array_values($unique);
    }

    /**
     * @param  EloquentCollection<int, MediaAsset>  $assets
     * @return array<int, list<array{area:string,area_label:string,target_key:string,target_label:string,type:string,label:string,url:?string}>>
     */
    private function referencesByAssetId(EloquentCollection $assets): array
    {
        $references = [];
        foreach ($assets as $asset) {
            $references[(int) $asset->getKey()] = $this->storageReferences($asset);
        }

        return $references;
    }

    /** @return array{0:string,1:string,2:string} */
    private function context(string $type, string $label): array
    {
        if (str_starts_with($type, 'Gallery:')) {
            $gallery = trim(substr($type, strlen('Gallery:')));

            return ['galleries', 'Galleries', $gallery !== '' ? $gallery : 'Gallery'];
        }

        if (str_starts_with($type, 'Journal:')) {
            $journalType = trim(substr($type, strlen('Journal:')));
            $entry = $this->referenceSubject($label);
            $prefix = $journalType === 'Exhibitions' ? 'Exhibition' : ($journalType === 'Blog' ? 'Blog post' : $journalType);

            return ['journal', 'Journal', trim($prefix.' · '.$entry, ' ·')];
        }

        if (str_starts_with($type, 'Custom Page:')) {
            $page = trim(substr($type, strlen('Custom Page:')));

            return ['custom-pages', 'Custom pages', $page !== '' ? $page : 'Custom page'];
        }

        if ($type === 'CV') {
            return ['cv', 'CV', $this->referenceSubject($label) ?: 'CV'];
        }

        if (str_starts_with($type, 'Home:')) {
            $template = trim(substr($type, strlen('Home:')));

            return ['home', 'Home', $template === '' ? 'Home' : 'Home · '.$template];
        }

        if ($type === 'Site identity') {
            return ['site-identity', 'Site identity', 'Site identity'];
        }

        return ['referenced', $type !== '' ? $type : 'Referenced', $this->referenceSubject($label) ?: ($type !== '' ? $type : 'Referenced')];
    }

    private function referenceSubject(string $label): string
    {
        $parts = preg_split('/\s+—\s+/u', $label, 2);
        $subject = is_array($parts) ? trim((string) ($parts[0] ?? '')) : trim($label);

        return $subject;
    }

    /** @param array<string,mixed> $snapshot @return array<string,int> */
    private function authoritativeFiles(array $snapshot): array
    {
        $value = $snapshot['authoritative_file_bytes'] ?? null;
        if (! is_array($value)) {
            return [];
        }

        $files = [];
        foreach ($value as $path => $bytes) {
            if (is_string($path) && is_int($bytes) && $bytes >= 0) {
                $files[$path] = $bytes;
            }
        }

        return $files;
    }

    /** @param array<string,mixed> $analysis @return list<array<string,mixed>> */
    private function analysisRows(array $analysis, string $key): array
    {
        $value = $analysis[$key] ?? null;
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, 'is_array'));
    }

    /** @param array<string,mixed> $snapshot @return list<array<string,mixed>> */
    private function capacitySegments(array $snapshot): array
    {
        $rows = [
            [
                'key' => 'originals',
                'label' => 'Original media',
                'area' => 'originals',
                'area_label' => 'Original media',
                'bytes' => max(0, (int) ($snapshot['authoritative_bytes'] ?? 0)),
                'files' => max(0, (int) ($snapshot['original_files'] ?? 0)),
            ],
            [
                'key' => 'generated',
                'label' => 'Generated variants',
                'area' => 'generated',
                'area_label' => 'Generated variants',
                'bytes' => max(0, (int) ($snapshot['generated_bytes'] ?? 0)),
                'files' => max(0, (int) ($snapshot['generated_files'] ?? 0)),
            ],
            [
                'key' => 'staging',
                'label' => 'Unfinished uploads',
                'area' => 'staging',
                'area_label' => 'Unfinished uploads',
                'bytes' => max(0, (int) ($snapshot['staging_bytes'] ?? 0)),
                'files' => max(0, (int) ($snapshot['staging_files'] ?? 0)),
            ],
            [
                'key' => 'other-private',
                'label' => 'Other private files',
                'area' => 'application',
                'area_label' => 'Other private files',
                'bytes' => max(0, (int) ($snapshot['other_private_bytes'] ?? 0)),
                'files' => max(0, (int) ($snapshot['other_private_files'] ?? 0)),
            ],
            [
                'key' => 'application',
                'label' => 'Application data',
                'area' => 'application',
                'area_label' => 'Application data',
                'bytes' => max(0, (int) ($snapshot['database_bytes'] ?? 0)),
                'files' => 0,
            ],
        ];

        $rows = array_values(array_filter(
            $rows,
            static fn (array $row): bool => $row['bytes'] > 0,
        ));

        return array_map(static function (array $row): array {
            $row['display_bytes'] = MediaStorageUnits::formatBytes($row['bytes']);

            return $row;
        }, $rows);
    }

    private function usageFilterForArea(string $area): ?string
    {
        return match ($area) {
            'galleries' => 'kind:gallery',
            'journal' => 'kind:journal',
            'custom-pages' => 'kind:custom',
            'home' => 'home',
            'cv' => 'cv',
            'site-identity' => 'site-identity',
            'unassigned' => 'unreferenced',
            default => null,
        };
    }
}
