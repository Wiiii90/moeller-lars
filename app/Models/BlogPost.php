<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['video_autoplay_enabled', 'video_sound_on_start', 'site_section_id', 'custom_page_module_id', 'slug', 'title', 'body', 'state', 'position', 'excerpt', 'excerpt_enabled', 'text_enabled', 'gallery_enabled', 'cover_alignment', 'cover_scale_percent', 'gallery_presentation', 'image_viewer_enabled', 'video_controls_enabled', 'published_at', 'scheduled_at', 'legacy_id', 'legacy_source', 'migration_batch_id', 'migrated_at'])]
#[Guarded(['id'])]
class BlogPost extends Model
{
    use HasFactory;

    public const COVER_ALIGNMENTS = ['left' => 'Left', 'center' => 'Center', 'right' => 'Right', 'float-left' => 'Float left', 'float-right' => 'Float right'];

    public const DEFAULT_COVER_SCALE_PERCENT = 100;

    public const MIN_COVER_SCALE_PERCENT = 25;

    public const MAX_COVER_SCALE_PERCENT = 200;

    protected $attributes = ['excerpt_enabled' => true, 'text_enabled' => true, 'gallery_enabled' => true, 'cover_alignment' => 'left', 'cover_scale_percent' => self::DEFAULT_COVER_SCALE_PERCENT];

    protected function casts(): array
    {
        return [
            'video_autoplay_enabled' => 'boolean',
            'video_sound_on_start' => 'boolean',
            'custom_page_module_id' => 'integer',
            'cover_scale_percent' => 'integer',
            'excerpt_enabled' => 'boolean',
            'text_enabled' => 'boolean',
            'gallery_enabled' => 'boolean',
            'image_viewer_enabled' => 'boolean',
            'video_controls_enabled' => 'boolean',
            'published_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'migrated_at' => 'datetime',
        ];
    }

    public function overridesDefaults(): bool
    {
        return $this->getAttribute('image_viewer_enabled') !== null
            || $this->getAttribute('video_controls_enabled') !== null;
    }

    private function journalDefaults(): ?JournalSetting
    {
        if ($this->getAttribute('custom_page_module_id') !== null) {
            $this->loadMissing('customPageModule.journalSetting');

            return $this->customPageModule?->journalSetting;
        }
        $this->loadMissing('siteSection.journalSetting');

        return $this->siteSection?->journalSetting;
    }

    public function shouldEnableImageViewer(): bool
    {
        $override = $this->getAttribute('image_viewer_enabled');
        if ($override !== null) {
            return (bool) $override;
        }
        $setting = $this->journalDefaults();

        return $setting !== null && (bool) $setting->default_settings_enabled
            && (bool) $setting->default_image_viewer_enabled;
    }

    public function shouldShowVideoPlaybackControls(): bool
    {
        $override = $this->getAttribute('video_controls_enabled');
        if ($override !== null) {
            return (bool) $override;
        }
        $setting = $this->journalDefaults();

        return $setting === null || ! (bool) $setting->default_settings_enabled
            || (bool) $setting->default_video_controls_enabled;
    }

    public function coverAlignment(): string
    {
        $value = $this->getAttribute('cover_alignment');

        return is_string($value) && array_key_exists($value, self::COVER_ALIGNMENTS) ? $value : 'left';
    }

    public function coverScalePercent(): int
    {
        $value = $this->getAttribute('cover_scale_percent');

        return is_int($value) && $value >= self::MIN_COVER_SCALE_PERCENT && $value <= self::MAX_COVER_SCALE_PERCENT
            ? $value : self::DEFAULT_COVER_SCALE_PERCENT;
    }

    public function galleryPresentation(): string
    {
        $value = (string) ($this->getAttribute('gallery_presentation') ?? 'sequence');

        return in_array($value, ['sequence', 'grid', 'mosaic', 'slideshow', 'carousel'], true) ? $value : 'sequence';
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

    /** The planned instant is the article date, even after it becomes due. */
    public function publicationDate(): ?CarbonInterface
    {
        $date = $this->getAttribute($this->getAttribute('state') === 'scheduled' ? 'scheduled_at' : 'published_at');

        return $date instanceof CarbonInterface ? $date : null;
    }

    /** Due schedules become public by time predicate, without a background write. */
    public function effectiveState(?CarbonInterface $now = null): string
    {
        $state = (string) $this->getAttribute('state');
        $date = $this->publicationDate();

        return $state === 'scheduled' && $date !== null && $date->lessThanOrEqualTo($now ?? now())
            ? 'published' : $state;
    }

    public function isPublicAt(CarbonInterface $now): bool
    {
        $date = $this->publicationDate();

        return $this->effectiveState($now) === 'published'
            && $date !== null && $date->lessThanOrEqualTo($now);
    }

    /** Timing/history is independent of the current Publish/Unpublish action. */
    public function publicationTiming(CarbonInterface $now): string
    {
        if ($this->effectiveState($now) === 'scheduled') {
            return 'scheduled';
        }

        return $this->publicationDate() !== null ? 'published' : 'unscheduled';
    }

    public function scopePublicationTiming(Builder $query, string $timing, CarbonInterface $now): Builder
    {
        return match ($timing) {
            'scheduled' => $query->where('state', 'scheduled')->where('scheduled_at', '>', $now),
            'published' => $query->where(function (Builder $history) use ($now): void {
                $history->where(fn (Builder $past) => $past->where('state', '!=', 'scheduled')->whereNotNull('published_at'))
                    ->orWhere(fn (Builder $due) => $due->where('state', 'scheduled')->where('scheduled_at', '<=', $now));
            }),
            'unscheduled' => $query->where('state', '!=', 'scheduled')->whereNull('published_at'),
            default => $query,
        };
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        $now = now();

        return $query->where(function (Builder $visibility) use ($now): void {
            $visibility->where(function (Builder $published) use ($now): void {
                $published->where('state', 'published')->where('published_at', '<=', $now);
            })->orWhere(function (Builder $scheduled) use ($now): void {
                $scheduled->where('state', 'scheduled')->where('scheduled_at', '<=', $now);
            });
        });
    }
}
