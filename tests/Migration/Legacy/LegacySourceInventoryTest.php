<?php

use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Models\Exhibition;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

it('retains the original Vita provenance without exposing retired schema import commands', function (): void {
    $source = json_decode(file_get_contents(base_path('docs/migration/legacy-vita-rows.json')), true, flags: JSON_THROW_ON_ERROR);
    $rows = collect($source['rows']);

    expect($source['legacy_source'])->toBe('legacy-public-vita')
        ->and($source['migration_batch_id'])->toBe('legacy-public-vita-2026-08-16')
        ->and($rows->pluck('legacy_id')->all())->toBe(range(1, 31))
        ->and($rows->where('section', 'Biography')->count())->toBe(2)
        ->and($rows->where('section', 'Exhibitions')->count())->toBe(29)
        ->and($rows->first()['title'])->toBe('Born in Hamburg')
        ->and($rows->last()['title'])->toBe('Johannes der Täufer')
        ->and(Schema::hasTable('cv_entries'))->toBeFalse()
        ->and(Schema::hasTable('committed.cv_entries'))->toBeFalse()
        ->and(Schema::hasColumn('exhibitions', 'position'))->toBeFalse()
        ->and(array_key_exists('legacy:import-public-cv', Artisan::all()))->toBeFalse()
        ->and(array_key_exists('legacy:validate', Artisan::all()))->toBeFalse();
});

it('previews conservative legacy address normalization on the current Exhibition schema without editing it', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Legacy locations', 'legacy-locations', JournalTemplate::Exhibitions->value,
    );
    $entry = Exhibition::query()->create([
        'site_section_id' => $section->id,
        'title' => 'Recorded address',
        'state' => 'draft',
        'legacy_source' => 'legacy-public-vita',
        'location_text' => 'Wolfhager Str. 182, 34127 Kassel',
    ]);
    $before = $entry->fresh()->getAttributes();

    // Exercise only the preview path of the local-only command on the
    // already verified disposable Migration test database.
    $environment = app()->environment();
    try {
        app()->instance('env', 'local');
        expect(Artisan::call('exhibitions:normalize-addresses'))->toBe(0);
        expect(Artisan::output())->toContain('1 candidates', 'Kassel', 'Preview only');
    } finally {
        app()->instance('env', $environment);
    }

    expect($entry->fresh()->getAttributes())->toBe($before);
});
