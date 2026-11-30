<?php

use App\Models\Exhibition;

it('keeps a recorded Vernissage visible independently of exhibition dates', function (): void {
    $exhibition = new Exhibition;
    $exhibition->setRawAttributes([
        'starts_on' => '2021-03-03',
        'ends_on' => '2021-04-03',
        'vernissage_at' => '2021-03-03 18:00:00',
    ]);

    // Past opening dates remain part of the exhibition record.
    expect($exhibition->shouldShowPublicVernissage())->toBeTrue()
        ->and($exhibition->vernissageDisplay())->not->toBeNull();

    // Authored legacy opening text remains visible when no structured
    // Vernissage timestamp exists; blank text does not invent an opening.
    $exhibition->setRawAttributes([
        'starts_on' => '2021-03-03',
        'ends_on' => '2021-04-03',
        'vernissage_at' => null,
        'opening_text' => '  Opening with the artist  ',
    ]);
    expect($exhibition->shouldShowPublicVernissage())->toBeTrue()
        ->and($exhibition->vernissageDisplay())->toBe('Opening with the artist');

    $exhibition->setRawAttributes([
        'starts_on' => '2021-03-03',
        'ends_on' => '2021-04-03',
        'vernissage_at' => null,
        'opening_text' => ' ',
    ]);
    expect($exhibition->shouldShowPublicVernissage())->toBeFalse()
        ->and($exhibition->vernissageDisplay())->toBeNull();
});
