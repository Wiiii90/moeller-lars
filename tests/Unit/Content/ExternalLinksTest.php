<?php

use App\Domain\Content\ExternalLinks;
use Illuminate\Validation\ValidationException;
use Tests\Support\QualifiedLaravelTestCase;

pest()->extend(QualifiedLaravelTestCase::class);

it('normalizes branded social link icons while preserving row identity and order', function (): void {
    $id = '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8';
    $other = '79778b54-fa2f-4a2d-b06f-1e1d49a98199';
    $rows = ExternalLinks::normalize([
        ['id' => $id, 'name' => 'Instagram', 'url' => 'https://instagram.com/artist/', 'icon' => 'instagram',
            'type' => 'social', 'icon_color' => 'brand', 'insert_as_link' => false],
        ['id' => $other, 'name' => 'Gallery', 'url' => 'https://gallery.example.test/', 'icon' => null,
            'type' => 'external', 'icon_color' => 'brand'],
    ]);

    expect(array_column($rows, 'id'))->toBe([$id, $other])
        ->and(ExternalLinks::usesBrandColor($rows[0]))->toBeTrue()
        ->and(ExternalLinks::usesBrandColor($rows[1]))->toBeFalse()
        ->and(array_key_exists('insert_as_link', $rows[0]))->toBeFalse()
        ->and(array_key_exists('icon_color', $rows[1]))->toBeFalse();
});

it('does not store arbitrary icon paint instructions', function (): void {
    expect(fn () => ExternalLinks::normalize([[
        'id' => '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8',
        'name' => 'Instagram',
        'url' => 'https://instagram.com/artist/',
        'icon' => 'instagram',
        'icon_color' => 'red',
    ]]))->toThrow(ValidationException::class);
});
