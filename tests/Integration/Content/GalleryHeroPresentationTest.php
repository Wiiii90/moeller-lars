<?php

use App\Domain\Content\GalleryHeroConfigurationService;
use App\Domain\Content\GalleryHeroPresentationResolver;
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

it('uses the same canonical Hero candidate in direct resolution and page presentation', function (): void {
    $category = heroDomainCategory();
    $first = heroDomainArtwork($category, 'First');
    $second = heroDomainArtwork($category, 'Second', 1);
    $anchor = CarbonImmutable::parse('2026-08-01T00:00:00Z');
    CarbonImmutable::setTestNow($anchor);
    $settings = heroDomainSettings([
        'group_source' => 'manual', 'display_strategy' => 'sequential',
        'rotation_interval' => ['count' => 1, 'unit' => 'days'],
    ]);
    app(GalleryHeroConfigurationService::class)->createDummyGallery($settings, 'Selection', heroDummyMembers($first, $second));
    CarbonImmutable::setTestNow($anchor->addDay());

    $domain = app(GalleryHeroResolver::class)->resolve($settings->fresh(), CarbonImmutable::now('UTC'));
    $public = app(GalleryHeroPresentationResolver::class)->presentation($settings->siteSection);
    expect($public['heroCandidate']->key())->toBe($domain['current']->key())
        ->and($public['heroCandidate']->key())->toBe('artwork:'.$second->id)
        ->and($public['heroGroup']->map->key()->all())->toBe(heroArtworkKeys($first, $second));
});

it('keeps independent Hero display options in page configuration and presentation without affecting another Hero', function (): void {
    $service = app(GalleryHeroConfigurationService::class);
    $settings = heroDomainSettings();
    $other = heroDomainSettings();
    $defaults = $service->configuration($settings);
    expect($defaults['show_details'])->toBeTrue()
        ->and($defaults['show_gallery_link'])->toBeFalse()
        ->and($defaults['show_navigation'])->toBeFalse()
        ->and($defaults['enable_viewer'])->toBeTrue();

    $changes = ['show_details' => false, 'show_gallery_link' => true, 'show_navigation' => true, 'enable_viewer' => false];
    expect($service->updateArtworkSettings($settings, $changes))->toBeTrue();
    expect($service->configuration($settings->fresh()))->toMatchArray($changes)
        ->and($service->configuration($other->fresh()))->toBe($defaults);
    $presentation = app(GalleryHeroPresentationResolver::class)->presentation($settings->siteSection);
    expect($presentation)->toMatchArray([
        'showDetails' => false, 'showGalleryLink' => true, 'showNavigation' => true, 'enableViewer' => false,
    ]);
    expect($service->updateArtworkSettings($settings->fresh(), $changes))->toBeFalse();
});

it('preserves the canonical ranked Hero group for optional navigation', function (): void {
    $category = heroDomainCategory();
    $first = heroDomainArtwork($category, 'Hero first');
    $second = heroDomainArtwork($category, 'Hero second', 1);
    $settings = heroDomainSettings(['group_source' => 'manual', 'show_navigation' => true]);
    app(GalleryHeroConfigurationService::class)->createDummyGallery($settings, 'Selection', heroDummyMembers($second, $first));

    $presentation = app(GalleryHeroPresentationResolver::class)->presentation($settings->siteSection);
    expect($presentation['heroGroup']->map->key()->all())->toBe(heroArtworkKeys($first, $second))
        ->and($presentation['heroCandidate']->key())->toBe('artwork:'.$first->id)
        ->and($presentation['showNavigation'])->toBeTrue();
});
