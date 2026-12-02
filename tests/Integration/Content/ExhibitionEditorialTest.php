<?php

use App\Domain\Content\ExhibitionChronology;
use App\Domain\Content\ExhibitionEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\UnsafeRichTextException;
use App\Domain\Media\MediaReferenceQuery;
use App\Models\AuditEvent;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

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
        'map_enabled' => false,
    ]);
    $second = $editor->createDraft([
        'custom_page_module_id' => $module->id,
        'title' => 'Later entry',
        'starts_on' => '2021-06-01',
        'map_enabled' => false,
    ]);

    expect($first->site_section_id)->toBeNull()
        ->and($second->custom_page_module_id)->toBe($module->id)
        ->and(ExhibitionChronology::order($module->exhibitions()->get())->modelKeys())
        ->toBe([$second->id, $first->id]);

    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Ordinary Exhibition owner', 'ordinary-exhibition-owner', JournalTemplate::Exhibitions->value,
    );
    $ordinary = $editor->createDraft([
        'site_section_id' => $section->id,
        'title' => 'Ordinary entry',
        'starts_on' => '2022-06-01',
        'map_enabled' => false,
    ]);
    expect($ordinary->site_section_id)->toBe($section->id)
        ->and($ordinary->custom_page_module_id)->toBeNull();

    foreach ([$first, $second, $ordinary] as $entry) {
        $auditFor = static fn () => AuditEvent::query()->where('entity_type', 'exhibition')
            ->where('entity_id', $entry->id)->orderBy('id')->get();
        $events = $auditFor();
        expect($events->pluck('action')->all())->toBe(['exhibition.created']);
        if ($entry->site_section_id === null) {
            expect((array) $events->sole()->metadata)->not->toHaveKey('site_section_id');
        } else {
            expect($events->sole()->metadata['site_section_id'])->toBe($section->id);
        }

        $published = $editor->publish($entry);
        $before = $published->fresh()->getAttributes();
        $beforeEvents = $auditFor()->modelKeys();
        expect(fn () => $editor->delete($published))->toThrow(ValidationException::class);
        expect($entry->fresh()->getAttributes())->toBe($before)
            ->and($auditFor()->modelKeys())->toBe($beforeEvents);

        $editor->delete($editor->unpublish($published));
        expect($entry->fresh())->toBeNull();
        $events = $auditFor();
        expect($events->pluck('action')->all())->toBe([
            'exhibition.created', 'exhibition.published', 'exhibition.unpublished', 'exhibition.deleted',
        ]);
        if ($entry->site_section_id === null) {
            expect((array) $events->last()->metadata)->not->toHaveKey('site_section_id');
        } else {
            expect($events->last()->metadata['site_section_id'])->toBe($section->id);
        }
    }
    expect($module->exhibitions()->count())->toBe(0);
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

    $edit = ['title' => $entry->title, 'description_enabled' => true];
    $auditFor = static fn () => AuditEvent::query()->where('entity_type', 'exhibition')
        ->where('entity_id', $entry->id)->orderBy('id')->get();
    $before = $entry->fresh()->getAttributes();
    $beforeEvents = $auditFor()->modelKeys();

    expect(fn () => $editor->update($entry, $edit))->toThrow(UnsafeRichTextException::class);
    expect($entry->fresh()->getAttributes())->toBe($before)
        ->and($auditFor()->modelKeys())->toBe($beforeEvents)
        ->and(app(MediaReferenceQuery::class)->isReferenced($asset))->toBeTrue();

    $variant->update(['state' => 'available']);
    $entry = $editor->update($entry, $edit);
    expect($auditFor()->modelKeys())->toHaveCount(count($beforeEvents) + 1)
        ->and($auditFor()->last()->action)->toBe('exhibition.updated');
    expect($entry->description_enabled)->toBeTrue()
        ->and($entry->description)->toBe($description)
        ->and(app(MediaReferenceQuery::class)->isReferenced($asset))->toBeTrue();
});
