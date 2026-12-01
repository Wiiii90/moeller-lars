<?php

use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationVersionService;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

function artworkDateMigration(): Migration
{
    return require database_path('migrations/2026_11_03_150000_replace_artwork_date_with_components.php');
}

/**
 * Reconstruct the exact immediately preceding schema inside the disposable
 * PostgreSQL migration transaction. No application/artist database is used.
 */
function priorArtworkDateSchema(): void
{
    artworkDateMigration()->down();
    foreach (['public', 'committed'] as $schema) {
        expect(DB::table('information_schema.columns')
            ->where('table_schema', $schema)->where('table_name', 'artworks')
            ->where('column_name', 'date_precision')->exists())->toBeTrue();
    }
}

function priorArtworkDateRow(string $slug, ?int $year, ?string $day, string $precision): int
{
    return (int) DB::table('artworks')->insertGetId([
        'artwork_category_id' => null,
        'slug' => $slug,
        'title' => 'Artwork '.$slug,
        'analytics_key' => (string) Str::uuid(),
        'state' => 'draft',
        'position' => 0,
        'work_year' => $year,
        'work_date' => $day,
        'date_precision' => $precision,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('converts year month exact day and unknown Artwork dates losslessly in Working and Committed', function (): void {
    priorArtworkDateSchema();
    $artworks = [
        ['year', 2026, null, 'year', [2026, null, null]],
        ['month', 2027, '2027-06-01', 'month', [2027, 6, null]],
        ['day', 2028, '2028-02-29', 'day', [2028, 2, 29]],
        ['undated', null, null, 'unknown', [null, null, null]],
    ];
    $ids = [];
    foreach ($artworks as [$slug, $year, $date, $precision]) {
        $id = priorArtworkDateRow('historical-'.$slug, $year, $date, $precision);
        DB::table('committed.artworks')->insert((array) DB::table('artworks')->where('id', $id)->first());
        $ids[$slug] = $id;
    }

    artworkDateMigration()->up();

    expect(Schema::hasColumn('artworks', 'work_year'))->toBeFalse()
        ->and(Schema::hasColumn('artworks', 'work_date'))->toBeFalse()
        ->and(Schema::hasColumn('artworks', 'date_precision'))->toBeFalse();
    foreach (['public', 'committed'] as $schema) {
        expect(DB::table('information_schema.columns')
            ->where('table_schema', $schema)->where('table_name', 'artworks')
            ->where('column_name', 'year')->exists())->toBeTrue();
        foreach ($artworks as [$slug, $legacyYear, $date, $precision, $expected]) {
            $parts = DB::table("{$schema}.artworks")->where('id', $ids[$slug])
                ->first(['year', 'month', 'day']);
            expect([$parts->year, $parts->month, $parts->day])->toBe($expected);
        }
    }
    app(PublicationSchemaGuard::class)->assertParity();
});

it('fails atomically for an inconsistent old Committed Artwork date instead of inventing precision', function (): void {
    priorArtworkDateSchema();
    $id = priorArtworkDateRow('invalid-legacy-precision', 2027, '2027-06-02', 'year');
    $record = (array) DB::table('artworks')->where('id', $id)->first();
    // Working remains valid, only Committed contains the contradictory
    // year precision plus day. Preflight must read BOTH schemas.
    DB::table('artworks')->where('id', $id)->update(['work_date' => null]);
    DB::table('committed.artworks')->insert($record);

    expect(fn () => artworkDateMigration()->up())
        ->toThrow(RuntimeException::class, 'ambiguous rows in committed.artworks');

    foreach (['public', 'committed'] as $schema) {
        expect(DB::table('information_schema.columns')
            ->where('table_schema', $schema)->where('table_name', 'artworks')
            ->where('column_name', 'date_precision')->exists())->toBeTrue()
            ->and(DB::table('information_schema.columns')
                ->where('table_schema', $schema)->where('table_name', 'artworks')
                ->where('column_name', 'year')->exists())->toBeFalse();
    }
    expect(DB::table('committed.artworks')->where('id', $id)->value('work_date'))->toBe('2027-06-02');
});

/** This forward-only cutover retains authored text in both publication schemas. */
function artworkDescriptionVisibilityMigration(): Migration
{
    return require database_path('migrations/2026_12_01_000040_add_artwork_description_visibility.php');
}

it('preserves existing Artwork descriptions as visible in both publication schemas at cutover', function (): void {
    // Reconstruct only the missing legacy field inside the isolated database
    // transaction; never run this against the persistent Preview database.
    foreach (['public', 'committed'] as $schema) {
        DB::statement("ALTER TABLE {$schema}.artworks DROP COLUMN description_enabled");
    }

    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $id = (int) DB::table('public.artworks')->insertGetId([
        'artwork_category_id' => null,
        'slug' => 'legacy-artwork-description',
        'title' => 'Artwork with historical description',
        'description' => '<p>Previously published historical text</p>',
        'analytics_key' => (string) Str::uuid(),
        'state' => 'draft',
        'position' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $publication = app(PublicationService::class);
    $checkpoint = $publication->commit($actor, 'Before description visibility');
    expect($checkpoint)->not->toBeNull();
    $hashBefore = $checkpoint->snapshot_hash;
    $historyRow = DB::table('publication_version_rows')
        ->where('publication_checkpoint_id', $checkpoint->id)
        ->where('table_name', 'artworks')->where('row_key', (string) $id);
    $payloadBefore = $historyRow->value('payload');
    expect(json_decode($payloadBefore, true, 512, JSON_THROW_ON_ERROR))->not->toHaveKey('description_enabled');

    DB::table('public.artworks')->where('id', $id)
        ->update(['description' => '<p>Working editorial text</p>']);

    $migration = artworkDescriptionVisibilityMigration();
    $migration->up();

    foreach ([
        'public' => '<p>Working editorial text</p>',
        'committed' => '<p>Previously published historical text</p>',
    ] as $schema => $expectedBody) {
        expect(Schema::hasColumn("{$schema}.artworks", 'description_enabled'))->toBeTrue();
        $row = DB::table("{$schema}.artworks")->where('id', $id)->first();
        expect((bool) $row->description_enabled)->toBeTrue()
            ->and($row->description)->toBe($expectedBody);
    }
    app(PublicationSchemaGuard::class)->assertParity();

    // Visibility is editorial state: a later Working change cannot silently
    // update LIVE and rollback must not erase the stored choice or narrative.
    DB::table('public.artworks')->where('id', $id)->update(['description_enabled' => false]);
    $migration->down();
    expect((bool) DB::table('public.artworks')->where('id', $id)->value('description_enabled'))->toBeFalse()
        ->and((bool) DB::table('committed.artworks')->where('id', $id)->value('description_enabled'))->toBeTrue()
        ->and(DB::table('public.artworks')->where('id', $id)->value('description'))->toBe('<p>Working editorial text</p>')
        ->and(DB::table('committed.artworks')->where('id', $id)->value('description'))->toBe('<p>Previously published historical text</p>');

    // The old complete checkpoint can be projected losslessly: its absent
    // visibility flag means true, not null or false. Never rewrite its payload.
    $versions = app(PublicationVersionService::class);
    expect($checkpoint->fresh()->schema_hash)->not->toBe($versions->schemaHash())
        ->and($checkpoint->fresh()->snapshot_hash)->toBe($hashBefore)
        ->and($historyRow->value('payload'))->toBe($payloadBefore)
        ->and($versions->isRestorable($checkpoint->fresh()))->toBeTrue();
    $versions->stageVersion($checkpoint->fresh(), $actor);
    expect((bool) DB::table('public.artworks')->where('id', $id)->value('description_enabled'))->toBeTrue()
        ->and(DB::table('public.artworks')->where('id', $id)->value('description'))->toBe('<p>Previously published historical text</p>')
        ->and((bool) DB::table('committed.artworks')->where('id', $id)->value('description_enabled'))->toBeTrue()
        ->and($historyRow->value('payload'))->toBe($payloadBefore)
        ->and($checkpoint->fresh()->snapshot_hash)->toBe($hashBefore);
});
