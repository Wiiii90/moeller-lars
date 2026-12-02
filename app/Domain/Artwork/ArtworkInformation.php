<?php

namespace App\Domain\Artwork;

use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\MediaAsset;
use Illuminate\Validation\ValidationException;

/**
 * Canonical Artwork metadata visibility and display. Gallery and individual
 * Artwork have one fixed layout; Home Hero has its own explicit layout option.
 * Gallery values come from Artwork and MediaAsset; Hero may supply a separate
 * non-persistent display overlay without changing either source record.
 */
final class ArtworkInformation
{
    public const FIELDS = [
        'title' => 'Title',
        'date' => 'Year',
        'dimensions' => 'Dimensions',
        'material' => 'Material',
        'credits' => 'Media credits',
        'copyright' => 'Copyright',
    ];

    /** @return list<array{field:string,row:int,align:string}> */
    public static function defaultArrangement(bool $rightsRight = false): array
    {
        $infoSide = $rightsRight ? 'left' : 'right';
        $rightsSide = $rightsRight ? 'right' : 'left';

        return [
            ['field' => 'credits', 'row' => 1, 'align' => $rightsSide],
            ['field' => 'copyright', 'row' => 1, 'align' => $rightsSide],
            ['field' => 'title', 'row' => 1, 'align' => $infoSide],
            ['field' => 'date', 'row' => 1, 'align' => $infoSide],
            ['field' => 'dimensions', 'row' => 2, 'align' => $infoSide],
            ['field' => 'material', 'row' => 2, 'align' => $infoSide],
        ];
    }

    /** @return array{enabled:bool,visible:array<string,bool>} */
    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'visible' => [
                'title' => true,
                'date' => true,
                'dimensions' => true,
                'material' => true,
                'credits' => false,
                'copyright' => false,
            ],
        ];
    }

    /** @return array{enabled:bool,visible:array<string,bool>} */
    public static function gallery(ArtworkCategory $gallery): array
    {
        $stored = $gallery->getAttribute('artwork_information');
        if (is_array($stored)) {
            return self::normalize($stored);
        }

        // Old immutable checkpoints contain the former individual booleans.
        // A modern edited Gallery always writes the canonical JSON definition.
        $legacy = self::defaults();
        $legacy['enabled'] = $gallery->getAttribute('show_artwork_information') !== false
            || (bool) $gallery->getAttribute('show_media_credits')
            || (bool) $gallery->getAttribute('show_media_copyright');
        foreach (['title', 'date', 'dimensions', 'material'] as $field) {
            $legacy['visible'][$field] = $gallery->getAttribute('show_artwork_information') !== false;
        }
        $legacy['visible']['credits'] = (bool) $gallery->getAttribute('show_media_credits');
        $legacy['visible']['copyright'] = (bool) $gallery->getAttribute('show_media_copyright');

        return $legacy;
    }

    /** @return array{enabled:bool,visible:array<string,bool>} */
    public static function effective(ArtworkCategory $gallery, ?Artwork $artwork = null): array
    {
        $result = self::gallery($gallery);
        $override = $artwork?->getAttribute('artwork_information_override');
        if (! is_array($override)) {
            return $result;
        }

        if (array_key_exists('enabled', $override)) {
            $result['enabled'] = self::boolean($override['enabled'], 'artwork_information_override.enabled');
        }
        if (array_key_exists('visible', $override)) {
            if (! is_array($override['visible'])) {
                throw ValidationException::withMessages(['artwork_information_override' => 'Artwork field overrides must be a field map.']);
            }
            foreach ($override['visible'] as $field => $visible) {
                if (! array_key_exists($field, self::FIELDS)) {
                    throw ValidationException::withMessages(['artwork_information_override' => 'Unknown Artwork information field.']);
                }
                $result['visible'][$field] = self::boolean($visible, $field);
            }
        }

        return $result;
    }

    /** @return array{enabled:bool,visible:array<string,bool>} */
    public static function normalize(mixed $value): array
    {
        if (! is_array($value)) {
            throw ValidationException::withMessages(['artwork_information' => 'Choose a valid Artwork information configuration.']);
        }
        $defaults = self::defaults();
        $visible = $defaults['visible'];
        if (array_key_exists('visible', $value)) {
            if (! is_array($value['visible'])) {
                throw ValidationException::withMessages(['artwork_information' => 'Artwork field visibility must be a field map.']);
            }
            foreach ($value['visible'] as $field => $enabled) {
                if (! array_key_exists($field, $visible)) {
                    throw ValidationException::withMessages(['artwork_information' => 'Unknown Artwork information field.']);
                }
                $visible[$field] = self::boolean($enabled, $field);
            }
        }

        return [
            'enabled' => array_key_exists('enabled', $value)
                ? self::boolean($value['enabled'], 'artwork_information.enabled')
                : $defaults['enabled'],
            'visible' => $visible,
        ];
    }

    /** @param array<string,mixed> $data
     * @return array{enabled:bool,visible:array<string,bool>}
     */
    public static function fromForm(array $data): array
    {
        $visible = [];
        foreach (self::FIELDS as $field => $label) {
            $visible[$field] = self::boolean($data['info_'.$field] ?? false, 'info_'.$field);
        }

        return self::normalize([
            'enabled' => $data['info_enabled'] ?? false,
            'visible' => $visible,
        ]);
    }

    /**
     * Derive only real per-Artwork deviations from the Gallery defaults.
     * Fields omitted while the information panel is disabled retain their
     * existing effective values; a form save never resets hidden overrides.
     *
     * @param  array<string,mixed>  $data
     */
    public static function individualFromForm(array $data, ArtworkCategory $gallery, ?Artwork $artwork = null): ?array
    {
        $base = self::gallery($gallery);
        $current = self::effective($gallery, $artwork);
        $enabled = array_key_exists('info_enabled', $data)
            ? self::boolean($data['info_enabled'], 'info_enabled')
            : $current['enabled'];

        $override = ['visible' => []];
        if ($enabled !== $base['enabled']) {
            $override['enabled'] = $enabled;
        }
        foreach (array_keys(self::FIELDS) as $field) {
            $key = 'info_'.$field;
            $visible = array_key_exists($key, $data)
                ? self::boolean($data[$key], $key)
                : $current['visible'][$field];
            if ($visible !== $base['visible'][$field]) {
                $override['visible'][$field] = $visible;
            }
        }

        return $override['visible'] === [] && ! array_key_exists('enabled', $override)
            ? null : $override;
    }

    /** @return array<string,mixed> */
    public static function formValues(array $configuration): array
    {
        $result = [
            'info_enabled' => $configuration['enabled'],
        ];
        foreach (self::FIELDS as $field => $label) {
            $result['info_'.$field] = $configuration['visible'][$field];
        }

        return $result;
    }

    /**
     * @return list<array{left:list<array{field:string,text:string}>,center:list<array{field:string,text:string}>,right:list<array{field:string,text:string}>}>
     */
    public static function rows(Artwork $artwork, ?MediaAsset $asset = null, ?array $configuration = null, array $heroOverrides = []): array
    {
        $gallery = $artwork->getRelationValue('category');
        if (! $gallery instanceof ArtworkCategory) {
            return [];
        }
        $configuration ??= self::effective($gallery, $artwork);
        if (! $configuration['enabled']) {
            return [];
        }

        if ($asset === null && ($configuration['visible']['credits'] || $configuration['visible']['copyright'])) {
            $primary = $artwork->artworkMedia()->where('role', 'primary')->with('mediaAsset')->first();
            $asset = $primary?->getRelationValue('mediaAsset');
        }
        // Artwork captions show the creation year only. Month/day remain
        // persisted and available in the editorial form and sorting rules.
        $year = array_key_exists('date', $heroOverrides)
            ? ArtworkDate::normalize($heroOverrides['date'])['year']
            : $artwork->getAttribute('year');
        $values = [
            'title' => trim((string) ($heroOverrides['title'] ?? $artwork->getAttribute('title'))),
            'date' => $year === null ? '' : sprintf('%04d', (int) $year),
            'dimensions' => array_key_exists('dimensions', $heroOverrides)
                ? (ArtworkDimensions::display($heroOverrides['dimensions']) ?? '')
                : (ArtworkDimensions::display($artwork->getAttribute('dimensions')) ?? ''),
            'material' => html_entity_decode(trim((string) ($heroOverrides['medium'] ?? (
                array_key_exists('medium', $heroOverrides) ? '' : $artwork->getAttribute('medium')
            ))), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'credits' => $asset instanceof MediaAsset ? trim((string) ($asset->getAttribute('credit') ?? '')) : '',
            'copyright' => $asset instanceof MediaAsset ? trim((string) ($asset->effectiveCopyrightNotice() ?? '')) : '',
        ];

        // Gallery/Artwork visibility settings cannot change layout. Only
        // Home Hero may explicitly supply its independent arrangement.
        return self::arrangedRows($values, $configuration['visible'], $configuration['arrangement'] ?? self::defaultArrangement());
    }

    /** Direct Storage media has no Artwork record or invented Artwork fields. */
    public static function mediaRows(MediaAsset $asset, string $label, bool $showDetails, bool $showCredits, bool $showCopyright, bool $rightsRight): array
    {
        return self::arrangedRows([
            'title' => trim($label),
            'credits' => $showCredits ? trim((string) ($asset->getAttribute('credit') ?? '')) : '',
            'copyright' => $showCopyright ? trim((string) ($asset->effectiveCopyrightNotice() ?? '')) : '',
        ], [
            'title' => $showDetails,
            'credits' => $showCredits,
            'copyright' => $showCopyright,
        ], self::defaultArrangement($rightsRight));
    }

    /** @return list<array{left:list<array{field:string,text:string}>,center:list<array{field:string,text:string}>,right:list<array{field:string,text:string}>}> */
    private static function arrangedRows(array $values, array $visible, array $arrangement): array
    {
        $rows = [];
        foreach ($arrangement as $slot) {
            $field = $slot['field'];
            if (! ($visible[$field] ?? false) || ($values[$field] ?? '') === '') {
                continue;
            }
            $index = $slot['row'];
            $rows[$index] ??= ['left' => [], 'center' => [], 'right' => []];
            $rows[$index][$slot['align']][] = ['field' => $field, 'text' => $values[$field]];
        }
        ksort($rows);

        return array_values($rows);
    }

    private static function boolean(mixed $value, string $field): bool
    {
        if (! in_array($value, [true, false, 0, 1, '0', '1'], true)) {
            throw ValidationException::withMessages([$field => 'Choose an enabled or disabled state.']);
        }

        return (bool) $value;
    }
}
