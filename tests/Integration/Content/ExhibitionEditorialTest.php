<?php

use App\Domain\Content\ExhibitionChronology;
use App\Domain\Content\ExhibitionEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\UnsafeRichTextException;
use App\Domain\Media\MediaReferenceQuery;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

it('creates and orders module-owned Exhibitions without a retired manual rank', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $page = app(SiteSectionEditorialService::class)->createCustomPage('Retained module owner', 'retained-module-owner');
    // Exercise the existing persisted module owner, not a parallel editor.
    $module = $page->customPageSetting()->firstOrFail()->modules()->create(['type' => 'exhibitions']);
    $editor = app(ExhibitionEditorialService::class);
    $first = $editor->createDraft([
        'custom_page_module_id' => $module->id,
        'title' => 'Earlier entry',
        'starts_on' => '2020-06-01',
    ]);
    $second = $editor->createDraft([
        'custom_page_module_id' => $module->id,
        'title' => 'Later entry',
        'starts_on' => '2021-06-01',
    ]);

    expect($first->site_section_id)->toBeNull()
        ->and($second->custom_page_module_id)->toBe($module->id)
        ->and(ExhibitionChronology::order($module->exhibitions()->get())->modelKeys())
        ->toBe([$second->id, $first->id]);
});

it('retains a hidden Exhibition description while requiring public readiness before re-enabling it', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    Storage::fake('exhibition-description-readiness');
    config(['media.disk' => 'exhibition-description-readiness']);
    $asset = MediaAsset::query()->create([
        'storage_key' => 'originals/retained-description.jpg',
        'original_filename' => 'retained-description.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => 14,
        'sha256' => hash('sha256', 'retained-image'),
        'state' => 'available',
        'alt_text' => 'Retained description image',
    ]);
    Storage::disk(config('media.disk'))->put($asset->storage_key, 'retained-image');
    $variant = testStoredImageThumbnail($asset);
    $variant->update(['state' => 'stale']);

    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Hidden description readiness', 'hidden-description-readiness', JournalTemplate::Exhibitions->value,
    );
    $editor = app(ExhibitionEditorialService::class);
    $description = '<p>Retained content</p><p><img data-id="'.$asset->id.'" alt="Retained image"></p>';
    $entry = $editor->publish($editor->createDraft([
        'site_section_id' => $section->id,
        'title' => 'Published without description',
        'starts_on' => '2020-06-01',
        'description' => $description,
        'description_enabled' => false,
        'map_enabled' => false,
    ]));

    expect($entry->state)->toBe('published')
        ->and($entry->description)->toBe($description)
        ->and($entry->description_enabled)->toBeFalse()
        ->and(app(MediaReferenceQuery::class)->isReferenced($asset))->toBeTrue();

    expect(fn () => $editor->update($entry, ['description_enabled' => true]))
        ->toThrow(UnsafeRichTextException::class);
    expect($entry->fresh()->description_enabled)->toBeFalse()
        ->and($entry->fresh()->description)->toBe($description);

    $variant->update(['state' => 'available']);
    $entry = $editor->update($entry, ['description_enabled' => true]);
    expect($entry->description_enabled)->toBeTrue()
        ->and($entry->description)->toBe($description)
        ->and(app(MediaReferenceQuery::class)->isReferenced($asset))->toBeTrue();
});
