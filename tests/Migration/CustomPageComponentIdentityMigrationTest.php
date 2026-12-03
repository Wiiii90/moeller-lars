<?php

use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationService;
use App\Models\CustomPageSetting;
use App\Models\PublicationCheckpoint;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('backfills stable component identities in Working and Committed without altering historical snapshots', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $section = app(SiteSectionEditorialService::class)
        ->createCustomPage('Legacy identity page', 'legacy-identity-page');
    $settings = CustomPageSetting::query()
        ->where('site_section_id', $section->getKey())->firstOrFail();
    $settingsId = (int) $settings->getKey();

    $legacy = [
        ['type' => 'text', 'published' => false, 'body' => 'Committed artwork statement'],
        ['type' => 'contact', 'published' => false, 'children' => []],
    ];
    DB::table('public.custom_page_settings')->where('id', $settingsId)
        ->update(['blocks' => json_encode($legacy, JSON_THROW_ON_ERROR)]);

    $checkpoint = app(PublicationService::class)->commit($actor, 'Legacy component document');
    expect($checkpoint)->toBeInstanceOf(PublicationCheckpoint::class);
    $hashBefore = (string) $checkpoint->getAttribute('snapshot_hash');
    $historyBefore = DB::table('publication_version_rows')
        ->where('publication_checkpoint_id', $checkpoint->getKey())
        ->where('table_name', 'custom_page_settings')
        ->where('row_key', (string) $settingsId)->value('payload');

    // The artist has a different unpublished document when the migration runs.
    $draft = $legacy;
    $draft[0]['body'] = 'Uncommitted artwork statement';
    DB::table('public.custom_page_settings')->where('id', $settingsId)
        ->update(['blocks' => json_encode($draft, JSON_THROW_ON_ERROR)]);

    $migration = require database_path('migrations/2026_12_01_000020_assign_custom_page_component_identities.php');
    $migration->up();

    $readBlocks = static function (string $schema) use ($settingsId): array {
        $stored = DB::table($schema.'.custom_page_settings')
            ->where('id', $settingsId)->value('blocks');

        return is_string($stored)
            ? json_decode($stored, true, 512, JSON_THROW_ON_ERROR)
            : (array) $stored;
    };
    $withoutIds = static function (array $blocks): array {
        return array_map(static function (array $block): array {
            unset($block['id']);

            return $block;
        }, $blocks);
    };

    $working = $readBlocks('public');
    $committed = $readBlocks('committed');
    $workingIds = array_column($working, 'id');
    $committedIds = array_column($committed, 'id');

    expect($withoutIds($working))->toEqual($draft)
        ->and($withoutIds($committed))->toEqual($legacy)
        ->and($workingIds)->toBe($committedIds)
        ->and(count(array_unique($workingIds)))->toBe(count($legacy))
        ->and($checkpoint->fresh()->getAttribute('snapshot_hash'))->toBe($hashBefore)
        ->and(DB::table('publication_version_rows')
            ->where('publication_checkpoint_id', $checkpoint->getKey())
            ->where('table_name', 'custom_page_settings')
            ->where('row_key', (string) $settingsId)->value('payload'))->toBe($historyBefore);

    // Repeating a recovery migration never reallocates identities.
    $migration->up();
    expect($readBlocks('public'))->toBe($working)
        ->and($readBlocks('committed'))->toBe($committed)
        ->and(app(PublicationService::class)->hasPendingChanges())->toBeTrue();

    app(PublicationSchemaGuard::class)->assertParity();
});
