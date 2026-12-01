<?php

use App\Domain\Content\ExhibitionVernissage;
use App\Models\Exhibition;
use App\Models\PublicContentSetting;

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

it('normalizes date-free Vernissage values without manufacturing a calendar date', function (): void {
    PublicContentSetting::general()->update(['time_format' => '24', 'time_zone' => 'Europe/Berlin']);
    foreach (['00:00', '09:05', '18:30', '23:59'] as $clock) {
        expect(ExhibitionVernissage::normalize($clock))->toBe($clock)
            ->and(ExhibitionVernissage::display($clock))->toBe($clock);
    }

    $entry = new Exhibition;
    $entry->vernissage_at = '18:30';
    expect($entry->getAttributes()['vernissage_at'])->toBe('18:30')
        ->and($entry->vernissageDisplay())->toBe('18:30')
        ->and($entry->shouldShowPublicVernissage())->toBeTrue();
    PublicContentSetting::general()->update(['time_format' => '12', 'time_zone' => 'America/New_York']);
    expect($entry->vernissageDisplay())->toBe('6:30 PM')
        ->and(ExhibitionVernissage::display('00:00'))->toBe('12:00 AM')
        ->and(ExhibitionVernissage::display('12:00'))->toBe('12:00 PM');

    $entry->vernissage_at = null;
    expect($entry->vernissageDisplay())->toBeNull()
        ->and($entry->shouldShowPublicVernissage())->toBeFalse();
});

it('preserves the same authored opening instant across offsets and rejects fabricated times', function (): void {
    $entry = new Exhibition;
    $entry->setRawAttributes([
        'vernissage_at' => '2027-06-17T20:45:00+02:00',
    ], true);
    $entry->vernissage_at = '2027-06-17T18:45:00+00:00';

    expect($entry->isDirty('vernissage_at'))->toBeFalse()
        ->and($entry->getRawOriginal('vernissage_at'))->toBe('2027-06-17T20:45:00+02:00')
        ->and(ExhibitionVernissage::normalize('2027-06-17T20:45:00+02:00'))
        ->toBe('2027-06-17T18:45:00+00:00');

    foreach (['24:00', '18:60', '9:30', '2027-02-30T18:30:00Z', 'Monday 18:30'] as $invalid) {
        expect(fn () => ExhibitionVernissage::normalize($invalid))
            ->toThrow(\InvalidArgumentException::class);
    }
});
