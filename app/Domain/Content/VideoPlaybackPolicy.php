<?php

namespace App\Domain\Content;

use App\Models\BlogPost;
use App\Models\Exhibition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

final class VideoPlaybackPolicy
{
    public const FIELDS = ['video_autoplay_enabled', 'video_sound_on_start'];

    /** @return array{video_autoplay_enabled:bool,video_sound_on_start:bool} */
    public static function values(Model|array|null $source, ?array $defaults = null): array
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $value = $source instanceof Model ? $source->getAttribute($field) : ($source[$field] ?? null);
            $values[$field] = $value === null ? ($defaults[$field] ?? true) : (bool) $value;
        }

        return $values;
    }

    /** @return array{video_autoplay_enabled:bool,video_sound_on_start:bool} */
    public static function forEntry(BlogPost|Exhibition $entry): array
    {
        if ($entry->getAttribute('custom_page_module_id') !== null) {
            $entry->loadMissing('customPageModule.journalSetting');
            $settings = $entry->customPageModule?->journalSetting;
        } else {
            $entry->loadMissing('siteSection.journalSetting');
            $settings = $entry->siteSection?->journalSetting;
        }

        return self::values($entry, self::values($settings));
    }

    /** A nullable entry preference inherits; default settings are explicit. */
    public static function input(array $data, bool $nullable = false): array
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = $data[$field];
            $values[$field] = match (true) {
                $nullable && in_array($value, [null, 'inherit'], true) => null,
                in_array($value, [true, 1, '1', 'on'], true) => true,
                in_array($value, [false, 0, '0', 'off'], true) => false,
                default => throw ValidationException::withMessages([$field => 'Choose a supported video playback preference.']),
            };
        }

        return $values;
    }

    public static function attributes(array $values): HtmlString
    {
        return new HtmlString(' data-video-autoplay="'.($values['video_autoplay_enabled'] ? '1' : '0')
            .'" data-video-sound="'.($values['video_sound_on_start'] ? '1' : '0').'"');
    }
}
