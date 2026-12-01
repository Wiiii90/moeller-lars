<?php

use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Migration\SiteSectionMigrationValidator;
use App\Models\ArtworkCategory;
use App\Models\SiteSection;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('accepts a protected Home and mixed page types while requiring one native Standard Gallery owner per imported collection', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $editor = app(SiteSectionEditorialService::class);
    $parent = $editor->createCustomPage('Artist portfolio', 'validator-portfolio');
    $paintings = ArtworkCategory::create(['name' => 'Paintings', 'slug' => 'paintings']);
    testGallerySection($paintings, ['state' => 'published', 'parent_id' => $parent->id]);
    $paper = ArtworkCategory::create(['name' => 'Works on paper', 'slug' => 'works-on-paper']);
    testGallerySection($paper, ['state' => 'published']);
    $hero = $editor->createHeroGallery('Selected works', 'validator-selected-works');
    expect($hero->artwork_category_id)->toBeNull()
        ->and(SiteSection::query()->where('is_home', true)->count())->toBe(1);

    $before = DB::table('site_sections')->orderBy('id')->get()->toArray();
    $result = app(SiteSectionMigrationValidator::class)->validate();

    expect($result['ok'])->toBeTrue()
        ->and($result['errors'])->toBe([])
        ->and($result['source']['artwork_categories'])->toBe(2)
        ->and($result['target']['site_sections'])->toBe(count($before))
        ->and(DB::table('site_sections')->orderBy('id')->get()->toArray())->toEqual($before);
});

it('fails when an artwork category has no Gallery SiteSection', function (): void {
    $category = ArtworkCategory::create(['name' => 'Unmapped', 'slug' => 'unmapped']);
    $result = app(SiteSectionMigrationValidator::class)->validate();

    expect($result['ok'])->toBeFalse()
        ->and($result['errors'])->toContain("Artwork category {$category->id} must map to exactly one Gallery SiteSection; found 0.");
});

it('fails when the Gallery hierarchy exceeds one submenu level', function (): void {
    $parent = ArtworkCategory::create(['name' => 'Parent', 'slug' => 'validator-parent']);
    $parentSection = testGallerySection($parent, ['state' => 'hidden', 'position' => 200]);
    $child = ArtworkCategory::create(['name' => 'Child', 'slug' => 'validator-child']);
    $childSection = testGallerySection($child, ['state' => 'hidden', 'parent_id' => $parentSection->id, 'position' => 10]);
    $grandchild = ArtworkCategory::create(['name' => 'Grandchild', 'slug' => 'validator-grandchild']);
    $grandchildSection = testGallerySection($grandchild, ['state' => 'hidden', 'position' => 210]);

    DB::table('site_sections')->where('id', $grandchildSection->id)->update(['parent_id' => $childSection->id]);
    $result = app(SiteSectionMigrationValidator::class)->validate();

    expect($result['ok'])->toBeFalse()
        ->and($result['errors'])->toContain('Gallery SiteSection '.(int) $grandchildSection->id.' exceeds the supported one-level Gallery hierarchy.');
});
