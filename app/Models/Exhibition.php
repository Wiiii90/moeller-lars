<?php

namespace App\Models;

use App\Domain\Content\ExhibitionDate;
use App\Domain\Content\ExhibitionMapPresentation;
use App\Domain\Content\ExhibitionVernissage;
use App\Domain\Content\RegionalFormats;
use App\Domain\Content\SafeLinkPolicy;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

#[Fillable(['video_autoplay_enabled', 'video_sound_on_start', 'site_section_id', 'custom_page_module_id', 'slug', 'title', 'state', 'archived_from_state', 'kind', 'organizer', 'venue', 'city', 'country', 'location_text', 'postal_code', 'show_organizer', 'show_venue', 'show_external_url', 'show_location_text', 'show_postal_code', 'show_city', 'show_country', 'description', 'description_enabled', 'external_url', 'directions_url', 'starts_on', 'ends_on', 'opening_text', 'vernissage_at', 'latitude', 'longitude', 'geocoded_at', 'gallery_enabled', 'gallery_presentation', 'image_viewer_enabled', 'override_defaults_enabled', 'override_details_enabled', 'map_enabled', 'legacy_id', 'legacy_source', 'migration_batch_id', 'migrated_at', 'published_at'])]
#[Guarded(['id'])]
class Exhibition extends Model
{
    use HasFactory;

    public const PUBLIC_VISIBILITY_FIELDS = ['organizer', 'venue', 'external_url', 'location_text', 'postal_code', 'city', 'country'];

    protected function casts(): array
    {
        return [
            'video_autoplay_enabled' => 'boolean',
            'video_sound_on_start' => 'boolean',
            'custom_page_module_id' => 'integer',
            'geocoded_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'show_organizer' => 'boolean',
            'show_venue' => 'boolean',
            'show_external_url' => 'boolean',
            'show_location_text' => 'boolean',
            'show_postal_code' => 'boolean',
            'show_city' => 'boolean',
            'show_country' => 'boolean',
            'description_enabled' => 'boolean',
            'gallery_enabled' => 'boolean',
            'image_viewer_enabled' => 'boolean',
            'override_defaults_enabled' => 'boolean',
            'override_details_enabled' => 'boolean',
            'map_enabled' => 'boolean',
            'migrated_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<SiteSection, $this> */
    public function siteSection(): BelongsTo
    {
        return $this->belongsTo(SiteSection::class);
    }

    /** @return BelongsTo<CustomPageModule, $this> */
    public function customPageModule(): BelongsTo
    {
        return $this->belongsTo(CustomPageModule::class, 'custom_page_module_id');
    }

    /** @return HasMany<JournalEntryMedia, $this> */
    public function mediaUsages(): HasMany
    {
        return $this->hasMany(JournalEntryMedia::class)
            ->orderBy('role')
            ->orderBy('position')
            ->orderBy('id');
    }

    public function temporalState(CarbonInterface $date): string
    {
        return ExhibitionDate::temporalState(
            $this->getAttribute('starts_on'),
            $this->getAttribute('ends_on'),
            $date,
        );
    }

    public function displayDate(): ?string
    {
        return ExhibitionDate::display(
            $this->getAttribute('starts_on'),
            $this->getAttribute('ends_on'),
            RegionalFormats::publicRegion(),
        );
    }

    public function publicFieldVisible(string $field): bool
    {
        if (! in_array($field, self::PUBLIC_VISIBILITY_FIELDS, true)) {
            throw new \InvalidArgumentException('Unknown exhibition visibility field.');
        }

        return $this->getAttribute('show_'.$field) !== false;
    }

    /** Inherit the active Journal viewer preference unless explicitly overridden. */
    public function shouldEnableImageViewer(): bool
    {
        if ((bool) $this->getAttribute('override_defaults_enabled')) {
            return (bool) $this->getAttribute('image_viewer_enabled');
        }

        if ($this->getAttribute('custom_page_module_id') !== null) {
            $this->loadMissing('customPageModule.journalSetting');
            $setting = $this->customPageModule?->journalSetting;
        } else {
            $this->loadMissing('siteSection.journalSetting');
            $setting = $this->siteSection?->journalSetting;
        }

        return $setting !== null
            && (bool) $setting->getAttribute('default_settings_enabled')
            && (bool) $setting->getAttribute('default_image_viewer_enabled');
    }

    public function publicAddress(): ?string
    {
        // Individual visibility controls may intentionally expose only a
        // city, postal code or country, without a street address.
        $postal = $this->publicFieldVisible('postal_code') ? trim((string) ($this->getAttribute('postal_code') ?? '')) : '';
        $city = $this->publicFieldVisible('city') ? trim((string) ($this->getAttribute('city') ?? '')) : '';
        $postalCity = trim($postal.' '.$city);

        $parts = collect([
            $this->publicFieldVisible('location_text') ? $this->streetAddress() : null,
            $postalCity !== '' ? $postalCity : null,
            $this->publicFieldVisible('country') ? $this->getAttribute('country') : null,
        ])->filter(static fn (mixed $value): bool => is_string($value) && trim($value) !== '')
            ->map(static fn (string $value): string => trim($value))
            ->unique(static fn (string $value): string => mb_strtolower(preg_replace('/\s+/u', ' ', $value) ?? $value));

        $address = $parts->implode(', ');

        return $address !== '' ? $address : null;
    }

    /**
     * Avoid printing a migrated street address twice when a legacy rich-text
     * description consists of nothing but that already visible address.
     * Preserve all authored prose and media-bearing markup, without changing
     * persisted content or the visibility of an independently hidden address.
     */
    public function hasDistinctPublicDescription(): bool
    {
        if (! (bool) $this->getAttribute('description_enabled')) {
            return false;
        }

        $description = trim((string) ($this->getAttribute('description') ?? ''));
        if ($description === '') {
            return false;
        }

        // Match the old raw-text gate even when the public address itself
        // is hidden: formatting must never cause an address-only description
        // to become visible merely because it gained <p> markup.
        if ($this->streetAddress() === null) {
            return true;
        }

        if (preg_match('/<\\s*(?:a|img|video|audio|iframe|picture|figure|svg|table|ul|ol)\\b/i', $description)) {
            return true;
        }

        $plain = strip_tags(preg_replace('/<br\\s*\\/?>/i', ' ', $description) ?? $description);
        $plain = html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalize = static fn (string $text): string => mb_strtolower(
            trim(preg_replace('/\\s+/u', ' ', $text) ?? $text)
        );

        return $normalize($plain) !== $normalize((string) $this->streetAddress());
    }

    /** Public bylines prioritize the organizer and never append an unrelated city. */
    public function summaryAttribution(): ?string
    {
        $organizer = trim((string) ($this->getAttribute('organizer') ?? ''));
        if ($organizer !== '' && $this->publicFieldVisible('organizer')) {
            return $organizer;
        }

        $venue = trim((string) ($this->getAttribute('venue') ?? ''));

        return $venue !== '' && $this->publicFieldVisible('venue') ? $venue : null;
    }

    public function publicVenue(): ?string
    {
        if (! $this->publicFieldVisible('venue')) {
            return null;
        }

        $venue = trim((string) ($this->getAttribute('venue') ?? ''));
        $organizer = trim((string) ($this->getAttribute('organizer') ?? ''));

        if ($venue === '') {
            return null;
        }

        if ($this->publicFieldVisible('organizer') && $organizer === $venue) {
            return null;
        }

        return $venue;
    }

    /** The map identifies the physical place, not the organizing institution. */
    public function mapLocationLabel(): ?string
    {
        $location = collect([
            $this->publicFieldVisible('venue') ? $this->getAttribute('venue') : null,
            $this->publicFieldVisible('city') ? $this->getAttribute('city') : null,
            $this->publicFieldVisible('country') ? $this->getAttribute('country') : null,
        ])
            ->filter(static fn (mixed $value): bool => is_string($value) && trim($value) !== '')
            ->map(static fn (string $value): string => trim($value))
            ->unique()
            ->implode(', ');

        return $location !== '' ? $location : null;
    }

    public function shouldShowPublicVernissage(): bool
    {
        // A recorded Vernissage remains visible during and after its date.
        // Exhibition Starts/Ends and the opening date are independent facts.
        return $this->vernissageDisplay() !== null;
    }

    public function setVernissageAtAttribute(mixed $value): void
    {
        $normalized = ExhibitionVernissage::normalize($value);
        $previous = $this->attributes['vernissage_at'] ?? null;
        // An unchanged instant must not dirty a legacy timestamp whose
        // equivalent offset representation differs from our canonical UTC.
        $this->attributes['vernissage_at'] = $previous !== null
            && ExhibitionVernissage::normalize($previous) === $normalized ? $previous : $normalized;
    }

    public function vernissageDisplay(bool $admin = false): ?string
    {
        $display = ExhibitionVernissage::display($this->getAttribute('vernissage_at'), $admin);
        if ($display !== null) {
            return $display;
        }

        $legacy = trim((string) ($this->getAttribute('opening_text') ?? ''));

        return $legacy !== '' ? $legacy : null;
    }

    public function streetAddress(): ?string
    {
        $street = trim((string) ($this->getAttribute('location_text') ?? ''));
        if ($street === '') {
            return null;
        }

        $city = trim((string) ($this->getAttribute('city') ?? ''));
        $country = trim((string) ($this->getAttribute('country') ?? ''));
        $normalized = static fn (string $value): string => mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value));
        $streetKey = $normalized($street);
        $duplicates = array_filter([
            $city,
            $country,
            collect([$city, $country])->filter()->implode(', '),
            collect([$city, $country])->filter()->implode(','),
        ]);

        foreach ($duplicates as $duplicate) {
            if ($streetKey === $normalized((string) $duplicate)) {
                return null;
            }
        }

        return $street;
    }

    public function address(): ?string
    {
        $postal = trim((string) ($this->getAttribute('postal_code') ?? ''));
        $city = trim((string) ($this->getAttribute('city') ?? ''));
        $postalCity = trim($postal.' '.$city);

        $parts = collect([
            $this->streetAddress(),
            $postalCity !== '' ? $postalCity : null,
            $this->getAttribute('country'),
        ])->filter(static fn (mixed $value): bool => is_string($value) && trim($value) !== '')
            ->map(static fn (string $value): string => trim($value));

        $seen = [];
        $parts = $parts->filter(static function (string $value) use (&$seen): bool {
            $key = mb_strtolower(preg_replace('/\s+/u', ' ', $value) ?? $value);
            if (isset($seen[$key])) {
                return false;
            }
            $seen[$key] = true;

            return true;
        });

        $address = $parts->implode(', ');

        return $address !== '' ? $address : null;
    }

    public function hasCoordinates(): bool
    {
        return is_numeric($this->getAttribute('latitude')) && is_numeric($this->getAttribute('longitude'));
    }

    public function shouldShowPublicGallery(): bool
    {
        return (bool) $this->getAttribute('gallery_enabled');
    }

    public function galleryPresentation(): string
    {
        $presentation = (string) ($this->getAttribute('gallery_presentation') ?? 'grid');

        return in_array($presentation, ['grid', 'mosaic', 'slideshow', 'carousel'], true) ? $presentation : 'grid';
    }

    public function shouldShowPublicMap(?CarbonInterface $date = null): bool
    {
        return (bool) $this->getAttribute('map_enabled') && $this->hasCoordinates();
    }

    /** @return array{embed_url:string, public_url:string, latitude:float, longitude:float}|null */
    public function mapPresentation(): ?array
    {
        return app(ExhibitionMapPresentation::class)->for($this);
    }

    public function mapEmbedUrl(): ?string
    {
        return $this->mapPresentation()['embed_url'] ?? null;
    }

    public function publicMapUrl(): ?string
    {
        return $this->mapPresentation()['public_url'] ?? null;
    }

    protected static function booted(): void
    {
        static::saving(function (self $exhibition): void {
            if ($exhibition->getAttribute('state') !== 'published') {
                return;
            }

            if (trim((string) $exhibition->getAttribute('title')) === '') {
                throw ValidationException::withMessages(['title' => 'Published exhibitions require a title.']);
            }
            if ($exhibition->displayDate() === null) {
                throw ValidationException::withMessages(['starts_on' => 'Published exhibitions require exhibition dates.']);
            }
            if ((bool) $exhibition->getAttribute('map_enabled') && ! $exhibition->hasCoordinates()) {
                throw ValidationException::withMessages(['map_enabled' => 'Enabled exhibition maps require a resolved map location.']);
            }

            foreach (['external_url', 'directions_url'] as $field) {
                $url = $exhibition->getAttribute($field);
                if ($url !== null && (! is_string($url) || ! app(SafeLinkPolicy::class)->isAllowed($url))) {
                    throw ValidationException::withMessages([$field => 'Exhibition links must be safe HTTP or HTTPS URLs.']);
                }
            }

            if ($exhibition->getAttribute('published_at') === null) {
                $exhibition->setAttribute('published_at', now());
            }
        });
    }
}
