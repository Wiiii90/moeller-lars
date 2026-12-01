<?php

namespace App\Domain\Content;

use App\Domain\Admin\AdminAuditService;
use App\Models\Exhibition;
use App\Models\CustomPageModule;
use App\Models\SiteSection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class ExhibitionEditorialService
{
    public function __construct(
        private readonly AdminAuditService $audit,
        private readonly SafeLinkPolicy $links,
        private readonly SafeRichTextRenderer $richText,
        private readonly JournalEntryMediaService $media,
        private readonly ExhibitionGeocodingService $geocoding,
    ) {}

    public function createDraft(array $data): Exhibition
    {
        $actor = $this->audit->requireActor();
        $moduleId = $this->moduleId($data['custom_page_module_id'] ?? null);
        $sectionId = $moduleId === null
            ? $this->journalSectionId($data['site_section_id'] ?? null) : null;
        $payload = $this->projectDirectoryDefaults($this->validatedEditorialData($data, null), null);
        $payload['location_text'] = $this->streetOnly(
            $payload['location_text'] ?? null,
            $payload['city'] ?? null,
            $payload['country'] ?? null,
        );
        if ((bool) ($payload['map_enabled'] ?? false)) {
            $payload = [...$payload, ...$this->geocodePayload($payload)];
        }

        return DB::transaction(function () use ($data, $payload, $sectionId, $moduleId, $actor): Exhibition {
            $entry = new Exhibition;
            $entry->fill([
                ...$this->resolveDirectoryNames($payload),
                'site_section_id' => $sectionId,
                'custom_page_module_id' => $moduleId,
                'position' => $moduleId === null ? (int) ($payload['position'] ?? 0)
                    : ((int) Exhibition::query()->where('custom_page_module_id', $moduleId)->max('position')) + 1,
                'state' => 'draft',
                'archived_from_state' => null,
                'published_at' => null,
            ]);
            $entry->save();

            if ($this->hasStructuredMediaInput($data)) {
                $this->media->syncStructuredMedia($entry, $data);
            }
            if ($this->media->reconcileCarouselPresentation($entry)) {
                $entry->save();
            }

            $this->audit->record($actor, 'exhibition.created', 'exhibition', $entry->getKey(), [
                'site_section_id' => $sectionId,
            ]);

            return $entry->fresh(['mediaUsages.mediaAsset']);
        });
    }

    public function update(Exhibition $exhibition, array $data): Exhibition
    {
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($exhibition, $data, $actor): Exhibition {
            $fresh = Exhibition::query()->whereKey($exhibition->getKey())->lockForUpdate()->firstOrFail();
            $sectionId = $fresh->getAttribute('site_section_id');
            $moduleId = $fresh->getAttribute('custom_page_module_id');
            if ((array_key_exists('site_section_id', $data)
                    && (int) ($data['site_section_id'] ?? 0) !== (int) ($sectionId ?? 0))
                || (array_key_exists('custom_page_module_id', $data)
                    && (int) ($data['custom_page_module_id'] ?? 0) !== (int) ($moduleId ?? 0))) {
                throw ValidationException::withMessages([
                    'site_section_id' => 'Move exhibitions between Journals through an explicit editorial workflow.',
                ]);
            }

            $payload = $this->projectDirectoryDefaults(
                $this->resolveDirectoryNames($this->validatedEditorialData($data, $fresh), $fresh), $fresh,
            );
            $location = [
                'location_text' => array_key_exists('location_text', $payload) ? $payload['location_text'] : $fresh->getAttribute('location_text'),
                'postal_code' => array_key_exists('postal_code', $payload) ? $payload['postal_code'] : $fresh->getAttribute('postal_code'),
                'city' => array_key_exists('city', $payload) ? $payload['city'] : $fresh->getAttribute('city'),
                'country' => array_key_exists('country', $payload) ? $payload['country'] : $fresh->getAttribute('country'),
            ];
            $location['location_text'] = $this->streetOnly($location['location_text'], $location['city'], $location['country']);
            $payload['location_text'] = $location['location_text'];
            $locationChanged = $this->locationSignature($location) !== $this->locationSignature($fresh->getAttributes());
            $mapEnabled = array_key_exists('map_enabled', $payload)
                ? (bool) $payload['map_enabled']
                : (bool) $fresh->getAttribute('map_enabled');

            if ($locationChanged) {
                $payload['latitude'] = null;
                $payload['longitude'] = null;
                $payload['geocoded_at'] = null;
            }

            if ($mapEnabled && ($locationChanged || ! $fresh->hasCoordinates())) {
                $payload = [...$payload, ...$this->geocodePayload($location)];
            }

            $fresh->fill([...$payload, 'site_section_id' => $sectionId, 'custom_page_module_id' => $moduleId]);
            $mediaInput = $data;
            if (! (bool) $fresh->getAttribute('override_defaults_enabled')) {
                // A disabled per-entry override inherits the Journal's controls.
                $mediaInput['cover_video_controls_enabled'] = 'inherit';
            }
            $mediaChanged = $this->hasStructuredMediaInput($mediaInput)
                ? $this->media->syncStructuredMedia($fresh, $mediaInput)
                : false;
            $this->media->reconcileCarouselPresentation($fresh);

            if ($fresh->getAttribute('state') === 'published') {
                $this->assertPublicReady($fresh);
            }

            $rowChanged = $fresh->isDirty();
            if ($rowChanged) {
                $fresh->save();
            }
            if ($rowChanged || $mediaChanged) {
                $this->audit->record($actor, 'exhibition.updated', 'exhibition', $fresh->getKey());
            }

            return $fresh->fresh(['mediaUsages.mediaAsset']);
        });
    }

    public function publish(Exhibition $entry): Exhibition
    {
        return $this->transition($entry, 'published', ['draft', 'archived'], 'published', true);
    }

    /** Canonical non-destructive path from Published to the Unpublished admin presentation. */
    public function unpublish(Exhibition $entry): Exhibition
    {
        return $this->transition($entry, 'draft', ['published'], 'unpublished');
    }

    public function archive(Exhibition $entry): Exhibition
    {
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($entry, $actor): Exhibition {
            $fresh = Exhibition::query()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();
            $current = (string) $fresh->getAttribute('state');
            if ($current === 'archived') {
                return $fresh;
            }
            if (! in_array($current, ['draft', 'published'], true)) {
                throw ValidationException::withMessages(['state' => 'This exhibition cannot be archived from '.$current.'.']);
            }

            $fresh->setAttribute('archived_from_state', $current);
            $fresh->setAttribute('state', 'archived');
            $fresh->save();
            $this->audit->record($actor, 'exhibition.archived', 'exhibition', $fresh->getKey());

            return $fresh->fresh(['mediaUsages.mediaAsset']);
        });
    }

    public function restore(Exhibition $entry): Exhibition
    {
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($entry, $actor): Exhibition {
            $fresh = Exhibition::query()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();
            if ((string) $fresh->getAttribute('state') !== 'archived') {
                throw ValidationException::withMessages(['state' => 'Only archived exhibitions can be restored.']);
            }

            $target = $fresh->getAttribute('archived_from_state');
            if (! is_string($target) || ! in_array($target, ['draft', 'published'], true)) {
                $target = $fresh->getAttribute('published_at') !== null ? 'published' : 'draft';
            }

            if ($target === 'published') {
                try {
                    $this->assertPublicReady($fresh);
                } catch (ValidationException) {
                    $target = 'draft';
                }
            }

            $fresh->setAttribute('state', $target);
            $fresh->setAttribute('archived_from_state', null);
            $fresh->save();
            $this->audit->record(
                $actor,
                $target === 'published' ? 'exhibition.published' : 'exhibition.restored_to_draft',
                'exhibition',
                $fresh->getKey(),
            );

            return $fresh->fresh(['mediaUsages.mediaAsset']);
        });
    }

    public function delete(Exhibition $entry): void
    {
        $actor = $this->audit->requireActor();

        DB::transaction(function () use ($entry, $actor): void {
            $fresh = Exhibition::query()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();
            if ((string) $fresh->getAttribute('state') === 'published') {
                throw ValidationException::withMessages(['exhibition' => 'Unpublish this exhibition before deleting it.']);
            }

            $id = (int) $fresh->getKey();
            $sectionId = (int) $fresh->getAttribute('site_section_id');
            $fresh->delete();
            $this->audit->record($actor, 'exhibition.deleted', 'exhibition', $id, ['site_section_id' => $sectionId]);
        });
    }

    /** @param list<string> $allowedFrom */
    private function transition(Exhibition $entry, string $state, array $allowedFrom, string $action, bool $validatePublic = false): Exhibition
    {
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($entry, $state, $allowedFrom, $action, $validatePublic, $actor): Exhibition {
            $fresh = Exhibition::query()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();
            $current = (string) $fresh->getAttribute('state');
            if ($current === $state) {
                return $fresh;
            }
            if (! in_array($current, $allowedFrom, true)) {
                throw ValidationException::withMessages(['state' => 'This exhibition cannot move from '.$current.' to '.$state.'.']);
            }
            if ($validatePublic) {
                $this->assertPublicReady($fresh);
            }

            $fresh->setAttribute('state', $state);
            $fresh->setAttribute('archived_from_state', null);
            if ($state === 'published' && $fresh->getAttribute('published_at') === null) {
                $fresh->setAttribute('published_at', now());
            }
            $fresh->save();
            $this->audit->record($actor, 'exhibition.'.$action, 'exhibition', $fresh->getKey());

            return $fresh->fresh(['mediaUsages.mediaAsset']);
        });
    }

    private function assertPublicReady(Exhibition $entry): void
    {
        $startsOn = $entry->getAttribute('starts_on');
        $legacySource = $entry->getAttribute('legacy_source');
        $isLegacy = $entry->getAttribute('legacy_id') !== null
            || $entry->getAttribute('migrated_at') !== null
            || (is_string($legacySource) && trim($legacySource) !== '');

        if (! $isLegacy && (! is_string($startsOn) || $startsOn === '')) {
            throw ValidationException::withMessages(['starts_on' => 'Set the structured exhibition start date before publishing.']);
        }
        if ($entry->displayDate() === null) {
            throw ValidationException::withMessages(['starts_on' => 'Set exhibition dates before publishing.']);
        }
        if ((bool) $entry->getAttribute('map_enabled') && ! $entry->hasCoordinates()) {
            throw ValidationException::withMessages(['map_enabled' => 'Resolve the map location before publishing this exhibition.']);
        }

        $this->media->assertPublicReady($entry);
    }

    /**
     * A free-text Stage value is a deliberate catalog choice at Submit time.
     * Reuse the independent directory services; do not duplicate preset rows
     * or change historical Exhibition snapshots when catalog data later edits.
     */
    private function resolveDirectoryNames(array $payload, ?Exhibition $entry = null): array
    {
        $directories = app(ExhibitionDirectoryService::class);
        foreach (['organizer' => 'resolveOrganizerName', 'venue' => 'resolveVenueName'] as $field => $method) {
            if (! is_string($payload[$field] ?? null) || trim($payload[$field]) === '') {
                continue;
            }
            if ($entry !== null && $payload[$field] === trim((string) $entry->getAttribute($field))) {
                // An unchanged historical name is not a new catalog choice.
                unset($payload[$field]);

                continue;
            }
            $payload[$field] = $directories->{$method}($payload[$field]);
        }

        return $payload;
    }

    private function validatedEditorialData(array $data, ?Exhibition $entry): array
    {
        $allowed = [
            'site_section_id', 'custom_page_module_id', 'title', 'description', 'description_enabled', 'starts_on', 'ends_on', 'vernissage_at',
            'organizer', 'venue', 'location_text', 'postal_code', 'city', 'country', 'external_url',
            'show_organizer', 'show_venue', 'show_external_url', 'show_location_text', 'show_postal_code', 'show_city', 'show_country',
            'override_details_enabled', 'override_defaults_enabled',
            'gallery_enabled', 'gallery_presentation', 'image_viewer_enabled', 'map_enabled',
        ];
        $payload = array_intersect_key($data, array_flip($allowed));
        $payload = Validator::make($payload, [
            'site_section_id' => ['nullable', 'integer', 'min:1'],
            'custom_page_module_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:240'],
            'description' => ['nullable', 'string'],
            'description_enabled' => ['sometimes', 'boolean'],
            'starts_on' => ['nullable', 'string'],
            'ends_on' => ['nullable', 'string'],
            'vernissage_at' => ['nullable'],
            'organizer' => ['nullable', 'string', 'max:240'],
            'venue' => ['nullable', 'string', 'max:240'],
            'location_text' => ['nullable', 'string', 'max:500'],
            'postal_code' => ['nullable', 'string', 'max:16'],
            'city' => ['nullable', 'string', 'max:160'],
            'country' => ['nullable', 'string', 'max:160'],
            'external_url' => ['nullable', 'string', 'max:2048'],
            'gallery_enabled' => ['nullable', 'boolean'],
            'gallery_presentation' => ['nullable', Rule::in(['grid', 'mosaic', 'slideshow', 'carousel'])],
            'image_viewer_enabled' => ['sometimes', 'boolean'],
            'override_details_enabled' => ['sometimes', 'boolean'],
            'override_defaults_enabled' => ['sometimes', 'boolean'],
            'show_organizer' => ['sometimes', 'boolean'],
            'show_venue' => ['sometimes', 'boolean'],
            'show_external_url' => ['sometimes', 'boolean'],
            'show_location_text' => ['sometimes', 'boolean'],
            'show_postal_code' => ['sometimes', 'boolean'],
            'show_city' => ['sometimes', 'boolean'],
            'show_country' => ['sometimes', 'boolean'],
            'map_enabled' => ['nullable', 'boolean'],
        ])->validate();

        $moduleId = $this->moduleId($payload['custom_page_module_id'] ?? ($entry?->getAttribute('custom_page_module_id')));
        if ($moduleId === null) {
            $payload['site_section_id'] = $this->journalSectionId(
                $payload['site_section_id'] ?? ($entry?->getAttribute('site_section_id')),
            );
        } else {
            if (filled($payload['site_section_id'] ?? null)) {
                throw ValidationException::withMessages([
                    'site_section_id' => 'A local module cannot also belong to a separate Journal page.',
                ]);
            }
            $payload['site_section_id'] = null;
        }
        $payload['custom_page_module_id'] = $moduleId;

        foreach (['organizer', 'venue', 'location_text', 'postal_code', 'city', 'country', 'external_url'] as $field) {
            if (array_key_exists($field, $payload) && is_string($payload[$field])) {
                $payload[$field] = trim($payload[$field]) === '' ? null : trim($payload[$field]);
            }
        }
        foreach (['starts_on', 'ends_on'] as $field) {
            if (array_key_exists($field, $payload)) {
                try {
                    $payload[$field] = ExhibitionDate::normalize($payload[$field], $field);
                } catch (InvalidArgumentException $exception) {
                    throw ValidationException::withMessages([$field => $exception->getMessage()]);
                }
            }
        }
        if (array_key_exists('vernissage_at', $payload)) {
            try {
                $payload['vernissage_at'] = ExhibitionVernissage::normalize($payload['vernissage_at']);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['vernissage_at' => $exception->getMessage()]);
            }
        }
        $start = array_key_exists('starts_on', $payload)
            ? $payload['starts_on'] : $entry?->getAttribute('starts_on');
        $end = array_key_exists('ends_on', $payload)
            ? $payload['ends_on'] : $entry?->getAttribute('ends_on');
        if (! ExhibitionDate::validRange($start, $end)) {
            throw ValidationException::withMessages(['ends_on' => 'End must not precede the exhibition start.']);
        }
        if (array_key_exists('description', $payload) && is_string($payload['description'])) {
            $payload['description'] = trim($payload['description']) === '' ? null : trim($payload['description']);
        }
        if (is_string($payload['description'] ?? null)) {
            $this->richText->assertValid($payload['description'], allowEmbeddedMedia: true);
        }

        $url = $payload['external_url'] ?? null;
        if (is_string($url) && $url !== '') {
            $canonicalUrl = $this->links->normalizeHttpUrl($url);
            if ($canonicalUrl === null) {
                throw ValidationException::withMessages(['external_url' => 'Enter a website address such as www.example.de.']);
            }
            $payload['external_url'] = $canonicalUrl;
        }

        if (array_key_exists('description_enabled', $payload)) {
            $payload['description_enabled'] = (bool) $payload['description_enabled'];
        }
        if (array_key_exists('gallery_enabled', $payload)) {
            $payload['gallery_enabled'] = (bool) $payload['gallery_enabled'];
        }
        foreach ([
            'image_viewer_enabled', 'override_details_enabled', 'override_defaults_enabled',
            'show_organizer', 'show_venue', 'show_external_url', 'show_location_text',
            'show_postal_code', 'show_city', 'show_country',
        ] as $booleanField) {
            if (array_key_exists($booleanField, $payload)) {
                $payload[$booleanField] = (bool) $payload[$booleanField];
            }
        }
        if (array_key_exists('map_enabled', $payload)) {
            $payload['map_enabled'] = (bool) $payload['map_enabled'];
        }
        $payload['gallery_presentation'] = (string) ($payload['gallery_presentation'] ?? ($entry?->getAttribute('gallery_presentation') ?? 'grid'));

        return $payload;
    }

    /**
     * Directory values initialize independent Exhibition snapshots, not
     * live references to mutable catalog records. Address and Website
     * prefer Venue, then Organizer (the address is not mixed). Refresh only
     * when names change or a formerly enabled details override is disabled.
     * This read-only projection is also used by the private Stage preview.
     */
    public function projectDirectoryDefaults(array $payload, ?Exhibition $entry): array
    {
        $override = (bool) ($payload['override_details_enabled']
            ?? $entry?->getAttribute('override_details_enabled') ?? false);
        if ($override) {
            return $payload;
        }

        // Explicit null clears a selection; an absent field retains it.
        $venue = array_key_exists('venue', $payload) ? $payload['venue'] : $entry?->getAttribute('venue');
        $organizer = array_key_exists('organizer', $payload) ? $payload['organizer'] : $entry?->getAttribute('organizer');
        $venueName = is_string($venue) ? trim($venue) : '';
        $organizerName = is_string($organizer) ? trim($organizer) : '';
        $previousVenue = trim((string) ($entry?->getAttribute('venue') ?? ''));
        $previousOrganizer = trim((string) ($entry?->getAttribute('organizer') ?? ''));
        $venueChanged = array_key_exists('venue', $payload)
            && mb_strtolower($venueName) !== mb_strtolower($previousVenue);
        $organizerChanged = array_key_exists('organizer', $payload)
            && mb_strtolower($organizerName) !== mb_strtolower($previousOrganizer);
        $overrideDisabled = (bool) ($entry?->getAttribute('override_details_enabled') ?? false)
            && array_key_exists('override_details_enabled', $payload);

        if ($entry !== null && ! $venueChanged && ! $organizerChanged && ! $overrideDisabled) {
            return $payload;
        }

        foreach (app(ExhibitionDirectoryService::class)->inheritedDetails($venueName, $organizerName)
            as $target => $inheritedValue) {
            $payload[$target] = $inheritedValue;
        }
        foreach (Exhibition::PUBLIC_VISIBILITY_FIELDS as $field) {
            $payload['show_'.$field] = true;
        }

        return $payload;
    }

    /** @param array<string,mixed> $values */
    private function geocodePayload(array $values): array
    {
        $postal = trim((string) ($values['postal_code'] ?? ''));
        $city = trim((string) ($values['city'] ?? ''));
        $parts = collect([
            $values['location_text'] ?? null,
            trim($postal.' '.$city) ?: null,
            $values['country'] ?? null,
        ])
            ->filter(static fn (mixed $value): bool => is_string($value) && trim($value) !== '')
            ->map(static fn (string $value): string => trim($value))
            ->values();
        if (! ExhibitionMapAddress::isSufficient($values)) {
            throw ValidationException::withMessages([
                'map_enabled' => 'Enter a country and either a city or postal code before enabling the map.',
            ]);
        }

        try {
            $match = $this->geocoding->locate($parts->implode(', '));
        } catch (ExhibitionGeocodingUnavailable $exception) {
            report($exception);
            throw ValidationException::withMessages([
                'map_enabled' => 'The map service is temporarily unavailable. Your address was not rejected; try saving again later.',
            ]);
        }
        if ($match === null) {
            throw ValidationException::withMessages([
                'location_text' => 'No map location was found for this address. Check Street address, Postal code, City and Country.',
            ]);
        }

        return [
            'latitude' => $match['latitude'],
            'longitude' => $match['longitude'],
            'geocoded_at' => now(),
        ];
    }

    private function streetOnly(mixed $street, mixed $city, mixed $country): ?string
    {
        $street = is_string($street) ? trim($street) : '';
        if ($street === '') {
            return null;
        }
        $city = is_string($city) ? trim($city) : '';
        $country = is_string($country) ? trim($country) : '';
        $normalize = static fn (string $value): string => mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value));
        $streetKey = $normalize($street);
        foreach (array_filter([$city, $country, collect([$city, $country])->filter()->implode(', '), collect([$city, $country])->filter()->implode(',')]) as $duplicate) {
            if ($streetKey === $normalize((string) $duplicate)) {
                return null;
            }
        }

        return $street;
    }

    /** @param array<string, mixed> $values */
    private function locationSignature(array $values): string
    {
        return collect([$values['location_text'] ?? null, $values['postal_code'] ?? null, $values['city'] ?? null, $values['country'] ?? null])
            ->map(static fn (mixed $value): string => is_string($value) ? mb_strtolower(trim($value)) : '')
            ->implode('|');
    }

    private function moduleId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1
            || ! CustomPageModule::query()->whereKey($id)->where('type', 'exhibitions')->exists()) {
            throw ValidationException::withMessages([
                'custom_page_module_id' => 'Choose an existing Exhibitions component.',
            ]);
        }

        return (int) $id;
    }

    private function journalSectionId(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            throw ValidationException::withMessages(['site_section_id' => 'Choose an Exhibitions Journal page.']);
        }

        $exists = SiteSection::query()->whereKey($id)
            ->where('type', SiteSectionType::Journal->value)
            ->where('template', JournalTemplate::Exhibitions->value)
            ->exists();
        if (! $exists) {
            throw ValidationException::withMessages(['site_section_id' => 'The selected page is not an Exhibitions Journal.']);
        }

        return (int) $id;
    }

    private function hasStructuredMediaInput(array $data): bool
    {
        return array_key_exists('cover_media_asset_id', $data)
            || array_key_exists('cover_video_controls_enabled', $data)
            || array_key_exists('gallery_images', $data);
    }
}
