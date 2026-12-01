<?php

use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationSnapshot;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\ArtworkMedia;
use App\Models\Exhibition;
use App\Models\JournalEntryMedia;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use App\Models\SiteSection;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function invariantAsset(): MediaAsset
{
    static $sequence = 0;
    $sequence++;

    $asset = MediaAsset::create([
        'storage_key' => 'originals/invariant-asset-'.$sequence.'.jpg',
        'original_filename' => 'work.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => 4,
        'sha256' => hash('sha256', 'invariant-asset-'.$sequence),
        'state' => 'available',
        'alt_text' => 'Artwork image',
    ]);

    MediaVariant::create([
        'media_asset_id' => $asset->id,
        'variant_kind' => 'thumbnail',
        'storage_key' => 'variants/invariant-thumbnail-'.$sequence.'.webp',
        'mime_type' => 'image/webp',
        'byte_size' => 4,
        'sha256' => hash('sha256', 'invariant-thumbnail-'.$sequence),
        'state' => 'available',
    ]);

    return $asset;
}

it('allocates a unique published position through canonical placement without invalidating old snapshots', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $first = ArtworkCategory::create(['slug' => 'first', 'name' => 'First']);
    $firstSection = testGallerySection($first, ['state' => 'published', 'position' => 200]);
    $second = ArtworkCategory::create(['slug' => 'second', 'name' => 'Second']);
    $secondSection = testGallerySection($second, ['state' => 'hidden', 'position' => 200]);

    $updated = app(SiteSectionEditorialService::class)
        ->updatePlacement($secondSection, 'published', null);

    expect($updated->state)->toBe('published')
        ->and((int) $updated->position)->not->toBe((int) $firstSection->position)
        ->and((int) $firstSection->fresh()->position)->toBe(200);
});

it('enforces one primary media usage per artwork', function (): void {
    $category = ArtworkCategory::create(['slug' => 'works', 'name' => 'Works']);
    $artwork = Artwork::create([
        'artwork_category_id' => $category->id, 'slug' => 'one', 'title' => 'One', 'state' => 'draft', 'position' => 0,
    ]);
    ArtworkMedia::create(['artwork_id' => $artwork->id, 'media_asset_id' => invariantAsset()->id, 'role' => 'primary', 'position' => 0]);

    expect(fn () => DB::transaction(fn () => ArtworkMedia::create([
        'artwork_id' => $artwork->id, 'media_asset_id' => invariantAsset()->id, 'role' => 'primary', 'position' => 1,
    ])))->toThrow(QueryException::class);
});

it('enforces at most one cover per Exhibition inside a Journal', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $journal = app(SiteSectionEditorialService::class)->createJournal('Invariant exhibitions', 'invariant-exhibitions', JournalTemplate::Exhibitions->value);
    $exhibition = Exhibition::create([
        'site_section_id' => $journal->id,
        'slug' => 'show',
        'title' => 'Show',
        'state' => 'draft',
    ]);
    JournalEntryMedia::create([
        'exhibition_id' => $exhibition->id,
        'media_asset_id' => invariantAsset()->id,
        'role' => JournalEntryMedia::ROLE_COVER,
        'position' => 0,
    ]);

    expect(fn () => DB::transaction(fn () => JournalEntryMedia::create([
        'exhibition_id' => $exhibition->id,
        'media_asset_id' => invariantAsset()->id,
        'role' => JournalEntryMedia::ROLE_COVER,
        'position' => 1,
    ])))->toThrow(QueryException::class);
});

it('enforces one protected Home identity in both physical publication schemas', function (string $schema): void {
    $table = $schema.'.site_sections';
    expect(DB::table($table)->where('is_home', true)->count())->toBe(1);

    // Every other field is valid for a native category-less Gallery Hero.
    // The attempted insert must fail specifically on the singleton identity.
    $row = [
        'id' => (int) DB::table($table)->max('id') + 1000,
        'type' => 'gallery', 'template' => 'hero_artworks',
        'is_home' => true, 'title' => 'Duplicate Home',
        'navigation_label' => 'Duplicate Home', 'slug' => null,
        'state' => 'published', 'position' => (int) DB::table($table)->max('position') + 1000,
        'parent_id' => null, 'artwork_category_id' => null,
        'created_at' => now(), 'updated_at' => now(),
    ];
    expect(fn () => DB::transaction(fn () => DB::table($table)->insert($row)))
        ->toThrow(QueryException::class, 'site_sections_one_home_identity_unique');
    expect(DB::table($table)->where('is_home', true)->count())->toBe(1);
})->with(['public', 'committed']);

it('keeps Home published with the title as its public menu label fallback', function (): void {
    /** @var SiteSection $home */
    $home = SiteSection::query()->where('is_home', true)->firstOrFail();
    $home->fill([
        'navigation_label' => null,
    ]);
    $home->save();

    expect($home->fresh())
        ->state->toBe('published')
        ->navigation_label->toBeNull();

    $home->setAttribute('state', 'hidden');
    expect(fn () => $home->save())->toThrow(ValidationException::class);
    expect(fn () => $home->delete())->toThrow(ValidationException::class);
});

it('preserves the physical tracked table identities, validated constraints and usable indexes after forward migration', function (): void {
    app(PublicationSchemaGuard::class)->assertParity();
    $tables = PublicationSnapshot::TABLES;
    expect($tables)->toHaveCount(16);
    foreach (['public', 'committed'] as $schema) {
        $primaryKeys = DB::select(<<<'SQL'
            SELECT r.relname AS relation_name,
                   array_agg(a.attname ORDER BY k.ordinality)::text AS columns
            FROM pg_catalog.pg_constraint c
            JOIN pg_catalog.pg_class r ON r.oid = c.conrelid
            JOIN pg_catalog.pg_namespace n ON n.oid = r.relnamespace
            CROSS JOIN LATERAL unnest(c.conkey) WITH ORDINALITY AS k(attnum, ordinality)
            JOIN pg_catalog.pg_attribute a ON a.attrelid = r.oid AND a.attnum = k.attnum
            WHERE n.nspname = ? AND c.contype = 'p'
            GROUP BY r.relname
            SQL, [$schema]);
        $keys = collect($primaryKeys)->keyBy('relation_name');
        foreach ($tables as $table) {
            expect($keys->get($table)?->columns)->toBe('{id}', "$schema.$table primary key");
        }
        $invalid = DB::select(<<<'SQL'
            SELECT r.relname AS relation_name, c.conname AS object_name
            FROM pg_catalog.pg_constraint c
            JOIN pg_catalog.pg_class r ON r.oid = c.conrelid
            JOIN pg_catalog.pg_namespace n ON n.oid = r.relnamespace
            WHERE n.nspname = ? AND NOT c.convalidated
            UNION ALL
            SELECT r.relname, i.relname
            FROM pg_catalog.pg_index x
            JOIN pg_catalog.pg_class r ON r.oid = x.indrelid
            JOIN pg_catalog.pg_class i ON i.oid = x.indexrelid
            JOIN pg_catalog.pg_namespace n ON n.oid = r.relnamespace
            WHERE n.nspname = ? AND (NOT x.indisvalid OR NOT x.indisready)
            SQL, [$schema, $schema]);
        expect(collect($invalid)->whereIn('relation_name', $tables)->values()->all())->toBe([]);
        foreach (['home_presentation_settings', 'cv_entries'] as $retired) {
            expect(DB::selectOne('SELECT to_regclass(?) AS relation', [$schema.'.'.$retired])->relation)->toBeNull();
        }
    }

    // Committed is a copy target, not a second editable application schema.
    // Do not demand identical foreign-key objects; check the same tracked
    // references against the rows actually present on each side.
    $references = DB::select(<<<'SQL'
        SELECT src.relname AS source_table, dst.relname AS target_table, c.conname,
               string_agg(format('source.%I IS NOT NULL', sa.attname), ' AND ' ORDER BY k.ordinality) AS present,
               string_agg(format('target.%I = source.%I', da.attname, sa.attname), ' AND ' ORDER BY k.ordinality) AS matches
        FROM pg_catalog.pg_constraint c
        JOIN pg_catalog.pg_class src ON src.oid = c.conrelid
        JOIN pg_catalog.pg_namespace sn ON sn.oid = src.relnamespace
        JOIN pg_catalog.pg_class dst ON dst.oid = c.confrelid
        JOIN pg_catalog.pg_namespace dn ON dn.oid = dst.relnamespace
        CROSS JOIN LATERAL unnest(c.conkey, c.confkey) WITH ORDINALITY AS k(source_key, target_key, ordinality)
        JOIN pg_catalog.pg_attribute sa ON sa.attrelid = src.oid AND sa.attnum = k.source_key
        JOIN pg_catalog.pg_attribute da ON da.attrelid = dst.oid AND da.attnum = k.target_key
        WHERE c.contype = 'f' AND sn.nspname = 'public' AND dn.nspname = 'public'
        GROUP BY src.relname, dst.relname, c.conname
        SQL);
    $trackedReferences = collect($references)->filter(
        static fn (object $reference): bool => in_array($reference->source_table, $tables, true)
            && in_array($reference->target_table, $tables, true),
    );
    $pairs = $trackedReferences->map(static fn (object $reference): string => $reference->source_table.':'.$reference->target_table)->all();
    expect($pairs)->toContain('artworks:artwork_categories', 'artwork_media:artworks', 'artwork_media:media_assets', 'media_variants:media_assets');
    foreach ($trackedReferences as $reference) {
        foreach (['public', 'committed'] as $schema) {
            // Table names are restricted to the canonical tracked set above;
            // column identifiers are quoted by PostgreSQL's format(%I).
            $orphans = DB::selectOne(
                "SELECT count(*) AS missing FROM {$schema}.{$reference->source_table} source
                 WHERE {$reference->present} AND NOT EXISTS (
                     SELECT 1 FROM {$schema}.{$reference->target_table} target WHERE {$reference->matches}
                 )",
            );
            expect((int) $orphans->missing)->toBe(0, "$schema.{$reference->conname} has orphaned references");
        }
    }
});
