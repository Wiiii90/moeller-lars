<?php

use App\Domain\Content\VideoPlaybackPolicy;
use App\Models\Exhibition;
use App\Models\JournalSetting;
use App\Models\SiteSection;
use Illuminate\Validation\ValidationException;

it('defaults to audible autoplay and inherits independent entry overrides', function (): void {
    expect(VideoPlaybackPolicy::values(null))->toBe([
        'video_autoplay_enabled' => true,
        'video_sound_on_start' => true,
    ]);

    $setting = new JournalSetting;
    $setting->forceFill(['video_autoplay_enabled' => false, 'video_sound_on_start' => true]);
    $section = new SiteSection;
    $section->setRelation('journalSetting', $setting);
    $entry = new Exhibition;
    $entry->setRelation('siteSection', $section);
    $entry->forceFill(['video_autoplay_enabled' => null, 'video_sound_on_start' => false]);

    expect(VideoPlaybackPolicy::forEntry($entry))->toBe([
        'video_autoplay_enabled' => false,
        'video_sound_on_start' => false,
    ]);
    $entry->forceFill(['video_autoplay_enabled' => true, 'video_sound_on_start' => null]);
    expect(VideoPlaybackPolicy::forEntry($entry))->toBe([
        'video_autoplay_enabled' => true,
        'video_sound_on_start' => true,
    ]);
});

it('preserves explicit off and nullable inheritance and rejects invalid settings', function (): void {
    expect(VideoPlaybackPolicy::input([
        'video_autoplay_enabled' => 'inherit',
        'video_sound_on_start' => 'off',
    ], nullable: true))->toBe([
        'video_autoplay_enabled' => null,
        'video_sound_on_start' => false,
    ]);
    expect(fn () => VideoPlaybackPolicy::input(['video_autoplay_enabled' => 'invalid']))
        ->toThrow(ValidationException::class);
});
