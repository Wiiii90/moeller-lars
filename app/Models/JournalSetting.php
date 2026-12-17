<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['video_autoplay_enabled', 'video_sound_on_start', 'listing_title', 'listing_intro', 'default_settings_enabled', 'default_image_viewer_enabled', 'default_video_controls_enabled'])]
#[Guarded(['id', 'site_section_id'])]
final class JournalSetting extends Model
{
    protected function casts(): array
    {
        return [
            'video_autoplay_enabled' => 'boolean',
            'video_sound_on_start' => 'boolean',
            'default_image_viewer_enabled' => 'boolean',
            'default_settings_enabled' => 'boolean',
            'default_video_controls_enabled' => 'boolean',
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

    public static function forModule(CustomPageModule $module): self
    {
        /** @var self $settings */
        $settings = self::query()->where('custom_page_module_id', $module->getKey())->firstOrFail();

        return $settings;
    }

    public static function forSection(SiteSection|int $section): self
    {
        $sectionId = $section instanceof SiteSection ? (int) $section->getKey() : $section;

        /** @var self $settings */
        $settings = self::query()->where('site_section_id', $sectionId)->firstOrFail();

        return $settings;
    }
}
