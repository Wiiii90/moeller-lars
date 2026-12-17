<?php

use App\Domain\Content\LegalPageSettings;
use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationVersionService;
use App\Models\PublicContentSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

it('preserves older English legal availability independently and projects immutable checkpoints', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');

    foreach (['public', 'committed'] as $schema) {
        DB::statement("ALTER TABLE {$schema}.public_content_settings DROP COLUMN legal_page_enabled, DROP COLUMN legal_page_sections");
    }
    $working = DB::table('public.public_content_settings')->where('scope', 'general');
    $committed = DB::table('committed.public_content_settings')->where('scope', 'general');
    $working->update(['legal_imprint' => 'Original English imprint.']);
    $checkpoint = app(PublicationService::class)->commit($actor, 'Before standalone Legal settings');
    expect($checkpoint)->not->toBeNull();
    $originalHash = $checkpoint->snapshot_hash;
    $working->update(array_replace(
        array_fill_keys(LegalPageSettings::defaultSections(), null),
        ['legal_imprint' => '<p>&nbsp;</p>'],
    ));

    $migration = require database_path('migrations/2026_12_16_090000_add_legal_page_settings.php');
    $migration->up();
    app(PublicationSchemaGuard::class)->assertParity();

    expect($working->value('legal_page_enabled'))->toBeFalse()
        ->and($committed->value('legal_page_enabled'))->toBeTrue()
        ->and(json_decode($working->value('legal_page_sections'), true))->toBe([])
        ->and(json_decode($committed->value('legal_page_sections'), true))->toContain('legal_imprint');
    $versions = app(PublicationVersionService::class);
    expect($versions->verifyCheckpointReadOnly($checkpoint->fresh())['committed_differences_by_table']['public_content_settings'])
        ->toBe(0);
    $versions->stageVersion($checkpoint->fresh(), $actor);
    expect($working->value('legal_page_enabled'))->toBeTrue()
        ->and($checkpoint->fresh()->snapshot_hash)->toBe($originalHash);
});

it('keeps an explicit empty section selection and only accepts canonical editorial keys', function (): void {
    $settings = PublicContentSetting::general();
    expect($settings->legal_page_enabled)->toBeFalse();

    $settings->update([
        'legal_page_enabled' => true,
        'legal_page_sections' => [],
        'legal_imprint' => 'Imprint text.',
        'legal_privacy' => 'Privacy text.',
        'legal_usage_rights' => 'Copyright text.',
        'legal_disclaimer' => 'External links text.',
    ]);
    expect($settings->fresh()->legal_page_enabled)->toBeTrue()
        ->and($settings->fresh()->legal_page_sections)->toBe([]);

    $settings->update(['legal_page_sections' => ['legal_disclaimer', 'legal_imprint', 'legal_imprint']]);
    expect($settings->fresh()->legal_page_sections)->toBe(['legal_imprint', 'legal_disclaimer']);
    expect(fn () => $settings->update(['legal_page_sections' => ['legal_translations']]))
        ->toThrow(ValidationException::class);
});
