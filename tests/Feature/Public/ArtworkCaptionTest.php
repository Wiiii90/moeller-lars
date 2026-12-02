<?php

use App\Domain\Artwork\ArtworkInformation;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\MediaAsset;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;

it('renders complete authored Artwork captions without inventing missing facts', function (): void {
    foreach ([
        [
            ['title' => 'Between Lines', 'medium' => 'Oil on linen', 'year' => 2025,
                'dimensions' => '80 × 60 cm', 'description' => 'Narrative is shown separately.'],
            'Between Lines 2025 80 × 60 cm Oil on linen',
        ],
        [['title' => 'Unframed'], 'Unframed'],
        [
            ['title' => 'Unframed', 'medium' => 'Bronze', 'dimensions' => '12 × 8 × 4 mm'],
            'Unframed 12 × 8 × 4 mm Bronze',
        ],
        [
            ['title' => 'Klaus Timm', 'medium' => 'drawing', 'year' => 2018,
                'dimensions' => '33 x 24 x 0'],
            'Klaus Timm 2018 33 × 24 cm drawing',
        ],
        [
            ['title' => 'Klaus Timm', 'medium' => 'drawing', 'year' => 2018,
                'dimensions' => '33 × 24 × 1.5 mm'],
            'Klaus Timm 2018 33 × 24 × 1.5 mm drawing',
        ],
        [
            ['title' => 'Göttliches Gewissen (Arachne und Athene) – ein ausführlicher Werktitel',
                'medium' => 'oil on canvas'],
            'Göttliches Gewissen (Arachne und Athene) – ein ausführlicher Werktitel oil on canvas',
        ],
    ] as [$attributes, $expectedText]) {
        $artwork = new Artwork($attributes);
        $artwork->setRelation('category', new ArtworkCategory);
        $html = Blade::render('<x-artwork-caption :artwork="$artwork" />', ['artwork' => $artwork]);
        // The current caption groups field text; punctuation belongs to CSS.
        expect(Str::squish(strip_tags($html)))->toBe($expectedText)
            ->and($html)->toContain('artwork-caption__field--title')
            ->and($html)->not->toContain('Narrative is shown separately.');
    }
});

it('renders direct Hero media through the same caption rows with independent details and rights', function (bool $rightsRight): void {
    $asset = new MediaAsset([
        'credit' => 'Studio & archive', 'copyright_notice_mode' => MediaAsset::COPYRIGHT_OVERRIDE,
        'copyright_notice' => 'Artist copyright',
    ]);
    $rows = ArtworkInformation::mediaRows($asset, 'Direct media', true, true, true, $rightsRight);
    $rightsSide = $rightsRight ? 'right' : 'left';
    $detailsSide = $rightsRight ? 'left' : 'right';
    expect($rows)->toHaveCount(1)
        ->and(array_column($rows[0][$rightsSide], 'field'))->toBe(['credits', 'copyright'])
        ->and($rows[0][$detailsSide])->toBe([['field' => 'title', 'text' => 'Direct media']]);
    $html = Blade::render('<x-artwork-caption :rows="$rows" />', ['rows' => $rows]);
    expect($html)->toContain('Studio &amp; archive', 'Artist copyright', 'Direct media');
    $onlyRights = ArtworkInformation::mediaRows($asset, 'Direct media', false, true, false, $rightsRight);
    expect($onlyRights[0][$detailsSide])->toBe([])
        ->and(array_column($onlyRights[0][$rightsSide], 'field'))->toBe(['credits'])
        ->and(ArtworkInformation::mediaRows($asset, 'Direct media', false, false, false, $rightsRight))->toBe([]);
})->with(['rights left' => false, 'rights right' => true]);
