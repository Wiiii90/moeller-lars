<?php

use App\Domain\Content\GalleryHeroConfigurationService;
use App\Domain\Content\GalleryHeroResolver;
use App\Models\User;
use Carbon\CarbonImmutable;
use App\Domain\Content\SiteSectionEditorialService;
use App\Models\Artwork;
use App\Models\AuditEvent;
use App\Models\SiteSection;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

require_once __DIR__.'/GalleryHeroFixtures.php';

it('adds disables and removes Dummy Gallery members without creating shadow Artwork records', function (): void {
    $category = heroDomainCategory();
    $first = heroDomainArtwork($category, 'First', 0);
    $second = heroDomainArtwork($category, 'Second', 1);
    $third = heroDomainArtwork($category, 'Third', 2);
    $settings = heroDomainSettings(['group_source' => 'manual']);
    $service = app(GalleryHeroConfigurationService::class);
    $resolver = app(GalleryHeroResolver::class);
    $artworkCount = Artwork::query()->count();

    $dummy = $service->createDummyGallery($settings, 'Selected works', heroDummyMembers($first));
    expect($dummy)->toBeLessThan(0);
    expect($service->addDummyArtwork($settings, $dummy, $second->id))->toBeTrue()
        ->and($service->addDummyArtwork($settings, $dummy, $third->id))->toBeTrue();
    expect($resolver->resolve($settings->fresh())['group']->map->key()->all())->toBe(heroArtworkKeys($first, $second, $third));

    expect($service->setDummyMemberEnabled($settings, $dummy, 'artwork:'.$second->id, false))->toBeTrue()
        ->and($service->setDummyMemberEnabled($settings, $dummy, 'artwork:'.$second->id, false))->toBeFalse()
        ->and($resolver->resolve($settings->fresh())['group']->map->key()->all())->toBe(heroArtworkKeys($first, $third));
    expect($service->removeDummyMember($settings, $dummy, 'artwork:'.$first->id))->toBeTrue()
        ->and($resolver->resolve($settings->fresh())['group']->map->key()->all())->toBe(heroArtworkKeys($third))
        ->and(Artwork::query()->count())->toBe($artworkCount);
    expect($service->removeDummyGallery($settings, $dummy))->toBeTrue()
        ->and($resolver->resolve($settings->fresh())['group'])->toBeEmpty();
});

it('rejects duplicate Dummy Gallery candidates without a partial mutation or audit', function (): void {
    $first = heroDomainArtwork(heroDomainCategory(), 'First');
    $settings = heroDomainSettings(['group_source' => 'manual']);
    $service = app(GalleryHeroConfigurationService::class);
    $dummy = $service->createDummyGallery($settings, 'Selected works', heroDummyMembers($first));
    $original = $settings->fresh()->configuration();
    $audits = AuditEvent::query()->count();

    expect(fn () => $service->addDummyArtwork($settings, $dummy, $first->id))->toThrow(ValidationException::class);
    expect($settings->fresh()->configuration())->toBe($original)
        ->and(AuditEvent::query()->count())->toBe($audits);
});

it('retains a temporarily unavailable Dummy Gallery member and restores it when eligible again', function (): void {
    $category = heroDomainCategory();
    $first = heroDomainArtwork($category, 'First');
    $second = heroDomainArtwork($category, 'Second', 1);
    $settings = heroDomainSettings(['group_source' => 'manual']);
    $service = app(GalleryHeroConfigurationService::class);
    $resolver = app(GalleryHeroResolver::class);
    $service->createDummyGallery($settings, 'Selected works', heroDummyMembers($first, $second));
    $stored = $settings->fresh()->configuration();

    $second->update(['state' => 'draft']);
    expect($resolver->resolve($settings->fresh())['group']->map->key()->all())->toBe(heroArtworkKeys($first))
        ->and($settings->fresh()->configuration())->toBe($stored);
    $second->update(['state' => 'published']);
    expect($resolver->resolve($settings->fresh())['group']->map->key()->all())->toBe(heroArtworkKeys($first, $second));
});

it('balances sourced Random weights deterministically and redistributes an explicitly authored chance', function (): void {
    $category = heroDomainCategory();
    $first = heroDomainArtwork($category, 'First');
    $second = heroDomainArtwork($category, 'Second', 1);
    $third = heroDomainArtwork($category, 'Third', 2);
    $settings = heroDomainSettings(['group_source' => 'manual', 'display_strategy' => 'random']);
    $service = app(GalleryHeroConfigurationService::class);
    $service->createDummyGallery($settings, 'Selected works', heroDummyMembers($first, $second, $third));
    $resolver = app(GalleryHeroResolver::class);
    $resolution = $resolver->resolve($settings->fresh());
    expect(array_values($resolution['weights']))->toBe([3334, 3333, 3333]);

    expect($service->updateCandidateWeight($settings, 'artwork:'.$first->id, 7000))->toBeTrue();
    $weights = $resolver->resolve($settings->fresh())['weights'];
    expect($weights['artwork:'.$first->id])->toBe(7000)
        ->and(array_sum($weights))->toBe(10000)
        ->and($weights['artwork:'.$second->id] + $weights['artwork:'.$third->id])->toBe(3000);
    expect(fn () => $service->updateCandidateWeight($settings, 'artwork:'.$first->id, -1))->toThrow(ValidationException::class);
    expect(fn () => $service->updateCandidateWeight($settings, 'artwork:'.$first->id, 10001))->toThrow(ValidationException::class);
    expect($resolver->resolve($settings->fresh())['weights'])->toBe($weights);
});

it('resolves Automatic random with equal effective chances without persisting per-ID weights', function (): void {
    $category = heroDomainCategory();
    $first = heroDomainArtwork($category, 'First');
    $second = heroDomainArtwork($category, 'Second', 1);
    $settings = heroDomainSettings(['display_strategy' => 'random', 'group_size' => 2]);
    $service = app(GalleryHeroConfigurationService::class);
    $service->setRegularGalleriesEnabled($settings, [$category->id], true);
    $resolver = app(GalleryHeroResolver::class);

    $low = $resolver->resolve($settings->fresh(), randomBasisPoint: 0);
    $high = $resolver->resolve($settings->fresh(), randomBasisPoint: 9999);
    expect($low['weights'])->toBe(array_fill_keys(heroArtworkKeys($first, $second), 5000))
        ->and($low['current']->key())->toBe('artwork:'.$first->id)
        ->and($high['current']->key())->toBe('artwork:'.$second->id)
        ->and($service->configuration($settings->fresh())['sourced_weights'])->toBe([]);
});

it('scopes regular Gallery enablement and individual Artwork exclusions to each Hero page', function (): void {
    $category = heroDomainCategory();
    $first = heroDomainArtwork($category, 'First');
    $second = heroDomainArtwork($category, 'Second', 1);
    $a = heroDomainSettings();
    $b = heroDomainSettings();
    $service = app(GalleryHeroConfigurationService::class);
    $resolver = app(GalleryHeroResolver::class);

    expect($service->setRegularGalleriesEnabled($a, [$category->id], true))->toBe(1)
        ->and($service->setRegularGalleriesEnabled($a, [$category->id], true))->toBe(0)
        ->and($resolver->resolve($b->fresh())['group'])->toBeEmpty();
    $service->setRegularGalleriesEnabled($b, [$category->id], true);
    expect($service->setAutomaticCandidateEnabled($a, $second->id, false))->toBeTrue()
        ->and($service->setAutomaticCandidateEnabled($a, $second->id, false))->toBeFalse()
        ->and($resolver->resolve($a->fresh())['group']->map->key()->all())->toBe(heroArtworkKeys($first))
        ->and($resolver->resolve($b->fresh())['group']->map->key()->all())->toBe(heroArtworkKeys($first, $second));
    expect($service->setAutomaticCandidateEnabled($a, $second->id, true))->toBeTrue()
        ->and($resolver->resolve($a->fresh())['group']->map->key()->all())->toBe(heroArtworkKeys($first, $second));
});

it('requires explicit re-enable after hiding a regular Gallery rather than silently reactivating it', function (): void {
    $category = heroDomainCategory();
    $artwork = heroDomainArtwork($category, 'Source artwork');
    $section = SiteSection::query()->where('artwork_category_id', $category->id)->firstOrFail();
    $settings = heroDomainSettings();
    $service = app(GalleryHeroConfigurationService::class);
    $service->setRegularGalleriesEnabled($settings, [$category->id], true);
    $sections = app(SiteSectionEditorialService::class);

    $sections->updatePlacement($section, 'hidden', null);
    expect($service->configuration($settings->fresh())['enabled_gallery_ids'])->toBe([])
        ->and(app(GalleryHeroResolver::class)->resolve($settings->fresh())['group'])->toBeEmpty();
    expect(fn () => $service->setRegularGalleriesEnabled($settings, [$category->id], true))->toThrow(ValidationException::class);

    $sections->updatePlacement($section->fresh(), 'published', null);
    expect(app(GalleryHeroResolver::class)->resolve($settings->fresh())['group'])->toBeEmpty();
    $service->setRegularGalleriesEnabled($settings, [$category->id], true);
    expect(app(GalleryHeroResolver::class)->resolve($settings->fresh())['group']->map->key()->all())->toBe(heroArtworkKeys($artwork));
});

it('reads legacy fixed and automatic source choices without rewriting stored Hero configuration until editing', function (string $mode, ?string $automaticSelection, string $source, string $strategy): void {
    $category = heroDomainCategory();
    $artwork = heroDomainArtwork($category, 'Historical source Artwork');
    $settings = heroDomainSettings();
    $legacy = ['hero_mode' => $mode];
    if ($automaticSelection !== null) {
        $legacy['automatic_selection'] = $automaticSelection;
    }
    if ($mode === 'fixed') {
        $legacy['fixed_artwork_id'] = $artwork->id;
    }
    $settings->update(['configuration' => $legacy]);
    $service = app(GalleryHeroConfigurationService::class);
    $before = AuditEvent::query()->count();

    $read = $service->configuration($settings->fresh());
    expect($read['group_source'])->toBe($source)
        ->and($read['display_strategy'])->toBe($strategy)
        ->and($settings->fresh()->configuration())->toBe($legacy)
        ->and(AuditEvent::query()->count())->toBe($before);
    if ($mode === 'fixed') {
        expect($read['dummy_galleries'])->toHaveCount(1)
            ->and(array_column($read['dummy_galleries'][0]['members'], 'artwork_id'))->toBe([$artwork->id])
            ->and(app(GalleryHeroResolver::class)->resolve($settings->fresh())['current']->key())
            ->toBe('artwork:'.$artwork->id);
    }

    expect($service->updateArtworkSettings($settings, ['show_details' => false]))->toBeTrue();
    $stored = $settings->fresh()->configuration();
    expect($stored)->not->toHaveKey('hero_mode')
        ->not->toHaveKey('automatic_selection')->not->toHaveKey('fixed_artwork_id');
    $canonical = $service->configuration($settings->fresh());
    expect($canonical['group_source'])->toBe($source)
        ->and($canonical['display_strategy'])->toBe($strategy)
        ->and(AuditEvent::query()->count())->toBe($before + 1);
    if ($mode === 'fixed') {
        expect(app(GalleryHeroResolver::class)->resolve($settings->fresh())['current']->key())->toBe('artwork:'.$artwork->id);
    }
    expect($service->updateArtworkSettings($settings, ['show_details' => false]))->toBeFalse()
        ->and(AuditEvent::query()->count())->toBe($before + 1);
})->with([
    'historical fixed' => ['fixed', null, 'manual', 'ordered'],
    'historical automatic newest' => ['automatic', 'newest', 'automatic', 'ordered'],
    'historical random' => ['random', null, 'automatic', 'random'],
]);

it('retains old Manual members and weights when converting the persisted source to a Dummy Gallery', function (): void {
    $category = heroDomainCategory();
    $first = heroDomainArtwork($category, 'First');
    $second = heroDomainArtwork($category, 'Second', 1);
    $settings = heroDomainSettings();
    $settings->update(['configuration' => [
        'group_source' => 'manual', 'display_strategy' => 'random',
        'manual_group' => [
            ['artwork_id' => $first->id, 'enabled' => true, 'weight' => 7000],
            ['artwork_id' => $second->id, 'enabled' => true, 'weight' => 3000],
        ],
    ]]);
    $service = app(GalleryHeroConfigurationService::class);
    $before = app(GalleryHeroResolver::class)->resolve($settings->fresh());
    expect($before['weights'])->toBe(array_combine(heroArtworkKeys($first, $second), [7000, 3000]));
    expect($service->updateArtworkSettings($settings, ['show_details' => false]))->toBeTrue();
    $stored = $settings->fresh()->configuration();
    expect($stored)->not->toHaveKey('manual_group')
        ->and($stored['dummy_galleries'][0]['members'])->toHaveCount(2)
        ->and(app(GalleryHeroResolver::class)->resolve($settings->fresh())['weights'])->toBe($before['weights']);
});
