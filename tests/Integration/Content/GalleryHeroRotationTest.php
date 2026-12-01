<?php

use App\Domain\Content\GalleryHeroConfigurationService;
use App\Domain\Content\GalleryHeroResolver;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

require_once __DIR__.'/GalleryHeroFixtures.php';

it('advances Sequential groups at exact UTC interval boundaries and wraps', function (string $unit, int $days): void {
    $category = heroDomainCategory();
    $first = heroDomainArtwork($category, 'First');
    $second = heroDomainArtwork($category, 'Second', 1);
    $third = heroDomainArtwork($category, 'Third', 2);
    $anchor = CarbonImmutable::parse('2026-08-01T00:00:00Z');
    CarbonImmutable::setTestNow($anchor);
    $settings = heroDomainSettings([
        'group_source' => 'manual', 'display_strategy' => 'sequential',
        'rotation_interval' => ['count' => 1, 'unit' => $unit],
    ]);
    app(GalleryHeroConfigurationService::class)->createDummyGallery($settings, 'Selection', heroDummyMembers($first, $second, $third));
    $settings->refresh();
    $resolver = app(GalleryHeroResolver::class);

    expect($resolver->resolve($settings, $anchor)['current']->key())->toBe('artwork:'.$first->id)
        ->and($resolver->resolve($settings, $anchor->addDays($days)->subSecond())['current']->key())->toBe('artwork:'.$first->id)
        ->and($resolver->resolve($settings, $anchor->addDays($days))['current']->key())->toBe('artwork:'.$second->id)
        ->and($resolver->resolve($settings, $anchor->addDays(3 * $days))['current']->key())->toBe('artwork:'.$first->id);
})->with(['day' => ['days', 1], 'week' => ['weeks', 7]]);

it('rotates calendar months from the original anchor without drifting after a short month', function (): void {
    $category = heroDomainCategory();
    $first = heroDomainArtwork($category, 'First');
    $second = heroDomainArtwork($category, 'Second', 1);
    $third = heroDomainArtwork($category, 'Third', 2);
    $anchor = CarbonImmutable::parse('2027-01-31T12:00:00Z');
    CarbonImmutable::setTestNow($anchor);
    $settings = heroDomainSettings([
        'group_source' => 'manual', 'display_strategy' => 'sequential',
        'rotation_interval' => ['count' => 1, 'unit' => 'months'],
    ]);
    app(GalleryHeroConfigurationService::class)->createDummyGallery($settings, 'Selection', heroDummyMembers($first, $second, $third));
    $settings->refresh();
    $resolver = app(GalleryHeroResolver::class);
    $february = $resolver->resolve($settings, CarbonImmutable::parse('2027-02-28T12:00:00Z'));
    expect($february['current']->key())->toBe('artwork:'.$second->id)
        ->and($february['next_rotation_at']->toIso8601String())->toBe('2027-03-31T12:00:00+00:00')
        ->and($resolver->resolve($settings, CarbonImmutable::parse('2027-03-30T12:00:00Z'))['current']->key())->toBe('artwork:'.$second->id)
        ->and($resolver->resolve($settings, CarbonImmutable::parse('2027-03-31T12:00:00Z'))['current']->key())->toBe('artwork:'.$third->id);
});

it('re-anchors Sequential rotation when Dummy membership or the interval changes', function (): void {
    $category = heroDomainCategory();
    $first = heroDomainArtwork($category, 'First');
    $second = heroDomainArtwork($category, 'Second', 1);
    $service = app(GalleryHeroConfigurationService::class);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-27T18:15:00Z'));
    $settings = heroDomainSettings(['group_source' => 'manual', 'display_strategy' => 'sequential']);
    $dummy = $service->createDummyGallery($settings, 'Selection', heroDummyMembers($first));
    expect($service->configuration($settings->fresh())['rotation_started_at'])->toBe('2026-08-27T18:15:00+00:00');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-27T19:15:00Z'));
    $service->addDummyArtwork($settings, $dummy, $second->id);
    expect($service->configuration($settings->fresh())['rotation_started_at'])->toBe('2026-08-27T19:15:00+00:00');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-27T20:15:00Z'));
    $service->updateArtworkSettings($settings, ['rotation_interval' => ['count' => 2, 'unit' => 'days']]);
    expect($service->configuration($settings->fresh())['rotation_started_at'])->toBe('2026-08-27T20:15:00+00:00');
});

it('re-anchors Automatic Sequential rotation when a ranking or candidate definition changes', function (array $update): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-01T00:00:00Z'));
    $settings = heroDomainSettings(['display_strategy' => 'sequential', 'group_size' => 3]);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-27T21:00:00Z'));
    $service = app(GalleryHeroConfigurationService::class);
    expect($service->updateArtworkSettings($settings, $update))->toBeTrue()
        ->and($service->configuration($settings->fresh())['rotation_started_at'])->toBe('2026-08-27T21:00:00+00:00');
})->with([
    'group size' => [['group_size' => 5]],
    'ranking' => [['source_rule' => 'newest_media_added']],
    'per Gallery' => [['selection_mode' => 'per_gallery']],
    'individual exclusion' => [['disabled_auto_artwork_ids' => [1]]],
]);

it('keeps the existing Sequential anchor for semantically unchanged settings and display-only changes', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-01T00:00:00Z'));
    $settings = heroDomainSettings(['display_strategy' => 'sequential', 'group_size' => 3]);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-27T21:30:00Z'));
    $service = app(GalleryHeroConfigurationService::class);
    expect($service->updateArtworkSettings($settings, ['group_size' => 3]))->toBeFalse();
    expect($service->updateArtworkSettings($settings, ['show_details' => false]))->toBeTrue()
        ->and($service->configuration($settings->fresh())['rotation_started_at'])->toBe('2026-08-01T00:00:00+00:00');
});

it('retains independent source profiles and Sequential anchors when switching modes', function (): void {
    $service = app(GalleryHeroConfigurationService::class);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-01T00:00:00Z'));
    $settings = heroDomainSettings(['display_strategy' => 'sequential', 'group_size' => 3]);
    $automatic = $service->configuration($settings);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-02T00:00:00Z'));
    $service->updateArtworkSettings($settings, [
        'group_source' => 'manual', 'display_strategy' => 'sequential', 'group_size' => 5,
        'rotation_interval' => ['count' => 2, 'unit' => 'days'],
    ]);
    $manual = $service->configuration($settings->fresh(), 'manual');
    expect($manual['rotation_started_at'])->toBe('2026-08-02T00:00:00+00:00')
        ->and($service->configuration($settings->fresh(), 'automatic'))->toBe($automatic);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-03T00:00:00Z'));
    $service->updateArtworkSettings($settings, ['group_source' => 'automatic']);
    expect($service->configuration($settings->fresh()))->toBe($automatic)
        ->and($service->configuration($settings->fresh(), 'manual'))->toBe($manual);
});
