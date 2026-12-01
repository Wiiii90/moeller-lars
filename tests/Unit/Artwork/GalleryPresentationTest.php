<?php

use App\Domain\Artwork\ArtworkInformation;
use App\Domain\Artwork\GalleryPresentation;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use Illuminate\Validation\ValidationException;

it('keeps detail page navigation independent of modal viewer availability and navigation', function (): void {
    $gallery = new ArtworkCategory(['name' => 'Unconfigured']);
    expect(GalleryPresentation::artworkPagesEnabled($gallery))->toBeTrue()
        ->and(GalleryPresentation::viewerEnabled($gallery))->toBeTrue()
        ->and(GalleryPresentation::edgeMode($gallery))->toBe('disabled')
        ->and(GalleryPresentation::viewerNavigationEnabled($gallery))->toBeTrue()
        ->and(GalleryPresentation::viewerNavigationCyclic($gallery))->toBeFalse();

    $values = GalleryPresentation::validateSettings([
        'artwork_pages_enabled' => '0',
        'edge_navigation_mode' => 'cyclic',
        'media_viewer_enabled' => '1',
        'viewer_navigation_enabled' => false,
        'viewer_navigation_cyclic' => true,
    ]);
    expect($values)->toBe([
        'media_viewer_enabled' => true, 'artwork_pages_enabled' => false,
        'viewer_navigation_enabled' => false, 'viewer_navigation_cyclic' => true,
        'edge_navigation_mode' => 'cyclic',
    ]);
    $gallery->fill($values);
    expect(GalleryPresentation::artworkPagesEnabled($gallery))->toBeFalse()
        ->and(GalleryPresentation::viewerEnabled($gallery))->toBeTrue()
        ->and(GalleryPresentation::edgeMode($gallery))->toBe('cyclic')
        ->and(GalleryPresentation::viewerNavigationCyclic($gallery))->toBeFalse();
    $gallery->viewer_navigation_enabled = true;
    expect(GalleryPresentation::viewerNavigationCyclic($gallery))->toBeTrue();

    foreach (['artwork_pages_enabled', 'media_viewer_enabled', 'viewer_navigation_enabled', 'viewer_navigation_cyclic'] as $field) {
        expect(fn () => GalleryPresentation::validateSettings([$field => 'expanded']))
            ->toThrow(ValidationException::class);
    }
});

it('derives sparse Artwork information overrides from canonical Gallery defaults without losing omitted values', function (): void {
    $gallery = new ArtworkCategory([
        'artwork_information' => ArtworkInformation::normalize([
            'enabled' => true, 'visible' => ['title' => false, 'credits' => true],
        ]),
    ]);
    $artwork = new Artwork(['artwork_information_override' => ['visible' => ['material' => false]]]);

    $override = ArtworkInformation::individualFromForm(['info_enabled' => false], $gallery, $artwork);
    expect($override)->toBe(['visible' => ['material' => false], 'enabled' => false]);
    $artwork->artwork_information_override = $override;
    $effective = ArtworkInformation::effective($gallery, $artwork);
    expect($effective['enabled'])->toBeFalse()
        ->and($effective['visible']['credits'])->toBeTrue()
        ->and($effective['visible']['material'])->toBeFalse()
        ->and(ArtworkInformation::gallery($gallery)['enabled'])->toBeTrue();

    $reset = ArtworkInformation::formValues(ArtworkInformation::gallery($gallery));
    expect(ArtworkInformation::individualFromForm($reset, $gallery, $artwork))->toBeNull();

    expect(fn () => ArtworkInformation::normalize(['visible' => ['invented_field' => true]]))
        ->toThrow(ValidationException::class);
    expect(fn () => ArtworkInformation::normalize(['visible' => ['title' => 'invalid']]))
        ->toThrow(ValidationException::class);
});
