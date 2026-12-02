<?php

namespace App\Domain\Publication;

use App\Domain\Admin\AdminAuditService;
use App\Domain\Content\ExhibitionDate;
use App\Domain\Content\HistoricalCustomPageBlockCanonicalizer;
use App\Domain\Media\MediaTypePolicy;
use App\Models\PublicationCheckpoint;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PublicationVersionService
{
    /**
     * Translation applies only when reading immutable historical checkpoint
     * rows. Working and Committed never regain the retired Artwork columns.
     */
    private const HISTORICAL_ARTWORK_DATE_PAYLOAD = <<<'SQL'
((version_row.payload - 'work_year' - 'work_date' - 'date_precision') || jsonb_build_object(
    'year', COALESCE((version_row.payload->>'work_year')::smallint, EXTRACT(YEAR FROM (version_row.payload->>'work_date')::date)::smallint),
    'month', CASE WHEN version_row.payload->>'date_precision' IN ('month', 'day') THEN EXTRACT(MONTH FROM (version_row.payload->>'work_date')::date)::smallint ELSE NULL END,
    'day', CASE WHEN version_row.payload->>'date_precision' = 'day' THEN EXTRACT(DAY FROM (version_row.payload->>'work_date')::date)::smallint ELSE NULL END
))
SQL;

    // The override migration activates both panels for existing Exhibitions
    // so their historical authored settings continue to apply on restore.
    private const HISTORICAL_EXHIBITION_OVERRIDES_MISSING = "NOT jsonb_exists_any(version_row.payload, ARRAY['override_details_enabled', 'override_defaults_enabled'])";

    private const HISTORICAL_EXHIBITION_OVERRIDES_PAYLOAD = '(CASE WHEN '.self::HISTORICAL_EXHIBITION_OVERRIDES_MISSING."
        THEN version_row.payload || jsonb_build_object('override_details_enabled', true, 'override_defaults_enabled', true)
        ELSE version_row.payload END)";

    /** @var array<int, bool> */
    private array $compatibleHistoricalCheckpoints = [];

    public function __construct(
        private readonly AdminAuditService $audit,
        private readonly PublicationMediaCleanupService $mediaCleanup,
        private readonly PublicationSchemaGuard $schemaGuard,
        private readonly MediaRightsPublicationSelections $rightsSelections,
    ) {}

    public function capture(
        PublicationCheckpoint $checkpoint,
        ?PublicationCheckpoint $parent = null,
        string $operation = 'commit',
        ?PublicationCheckpoint $source = null,
    ): PublicationCheckpoint {
        $this->schemaGuard->assertParity();

        DB::table('publication_version_rows')
            ->where('publication_checkpoint_id', $checkpoint->getKey())
            ->delete();

        foreach (PublicationSnapshot::TABLES as $table) {
            DB::statement(
                "INSERT INTO publication_version_rows (publication_checkpoint_id, table_name, row_key, payload) SELECT ?, ?, source.id::text, to_jsonb(source) FROM public.{$table} AS source",
                [(int) $checkpoint->getKey(), $table],
            );
        }

        $snapshotHash = $this->snapshotHash('public');
        $schemaHash = $this->schemaHash();
        $parentHash = $parent?->getAttribute('hash');
        $sourceHash = $source?->getAttribute('hash');
        $publishedAt = $checkpoint->getAttribute('published_at');
        $publishedAtValue = $publishedAt instanceof \DateTimeInterface
            ? $publishedAt->format('Y-m-d\TH:i:s.uP')
            : (string) $publishedAt;
        $hash = hash('sha256', implode('|', [
            is_string($parentHash) ? $parentHash : '',
            $snapshotHash,
            (string) ($checkpoint->getAttribute('admin_user_id') ?? ''),
            $publishedAtValue,
            (string) ($checkpoint->getAttribute('message') ?? ''),
            (string) $checkpoint->getAttribute('change_count'),
            $operation,
            is_string($sourceHash) ? $sourceHash : '',
        ]));

        $checkpoint->forceFill([
            'hash' => $hash,
            'snapshot_hash' => $snapshotHash,
            'schema_hash' => $schemaHash,
            'snapshot_available' => true,
            'operation' => $operation,
            'parent_publication_checkpoint_id' => $parent?->getKey(),
            'source_publication_checkpoint_id' => $source?->getKey(),
        ])->save();

        return $checkpoint->refresh();
    }

    /** @return array{changed:int, checkpoint:PublicationCheckpoint} */
    public function stageVersion(PublicationCheckpoint $checkpoint, User $actor): array
    {
        $changed = DB::transaction(function () use ($checkpoint, $actor): int {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);
            $this->schemaGuard->assertParity();
            // A caller may have loaded this model before waiting for reclaim to
            // release the publication lock. Eligibility belongs to the locked state.
            $checkpoint->refresh();
            $this->assertRestorable($checkpoint);
            $changed = $this->pendingCountAgainstCheckpoint($checkpoint);

            $this->mediaCleanup->queueAbandonedWorkingMedia();
            $this->replaceWorkingFromCheckpoint($checkpoint);
            $this->rightsSelections->restoreWorking($checkpoint);
            $this->setWorkingContext('restore', (int) $checkpoint->getKey());
            $this->audit->record(
                $actor,
                'publication.version_restored',
                'publication_checkpoint',
                (int) $checkpoint->getKey(),
            );

            return $changed;
        }, attempts: 1);

        $this->mediaCleanup->drain();

        return ['changed' => $changed, 'checkpoint' => $checkpoint->refresh()];
    }

    public function resetStagedChanges(User $actor): int
    {
        $changed = DB::transaction(function () use ($actor): int {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);
            $this->schemaGuard->assertParity();
            $changed = $this->pendingCount();
            if ($changed < 1) {
                $this->rightsSelections->restoreWorking($this->currentLiveCheckpoint());
                $this->clearWorkingContext();

                return 0;
            }

            $this->mediaCleanup->queueAbandonedWorkingMedia();
            $this->replaceWorkingFromSchema('committed');
            $this->rightsSelections->restoreWorking($this->currentLiveCheckpoint());
            $this->clearWorkingContext();

            $live = $this->currentLiveCheckpoint();
            $this->audit->record(
                $actor,
                'publication.stage_reset',
                'publication_checkpoint',
                (int) ($live?->getKey() ?? 1),
            );

            return $changed;
        }, attempts: 1);

        if ($changed > 0) {
            $this->mediaCleanup->drain();
        }

        return $changed;
    }

    /** @return array{changed:int, checkpoint:PublicationCheckpoint, reverted:PublicationCheckpoint} */
    public function stageRevertOfCurrent(User $actor, ?int $expectedLiveCheckpointId = null): array
    {
        $result = DB::transaction(function () use ($actor, $expectedLiveCheckpointId): array {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);
            $this->schemaGuard->assertParity();
            $live = $this->currentLiveCheckpoint();
            if (! $live instanceof PublicationCheckpoint) {
                throw ValidationException::withMessages(['publication' => 'There is no live commit to revert.']);
            }
            if ($expectedLiveCheckpointId !== null
                && (int) $live->getKey() !== $expectedLiveCheckpointId) {
                throw ValidationException::withMessages([
                    'publication' => 'The live version changed since you selected this commit. Refresh Activity and confirm the current version before reverting.',
                ]);
            }

            $parent = $live->parent()->first();
            if (! $parent instanceof PublicationCheckpoint) {
                throw ValidationException::withMessages(['publication' => 'The first published version has no parent to revert to.']);
            }

            $this->assertRestorable($parent);
            $changed = $this->pendingCountAgainstCheckpoint($parent);

            $this->mediaCleanup->queueAbandonedWorkingMedia();
            $this->replaceWorkingFromCheckpoint($parent);
            $this->rightsSelections->restoreWorking($parent);
            $this->setWorkingContext('revert', (int) $live->getKey());
            $this->audit->record(
                $actor,
                'publication.commit_revert_staged',
                'publication_checkpoint',
                (int) $live->getKey(),
                ['source_publication_checkpoint_id' => (int) $parent->getKey()],
            );

            return ['changed' => $changed, 'checkpoint' => $parent, 'reverted' => $live];
        }, attempts: 1);

        $this->mediaCleanup->drain();

        return $result;
    }

    public function isRestorable(PublicationCheckpoint $checkpoint): bool
    {
        if (! (bool) $checkpoint->getAttribute('snapshot_available')) {
            return false;
        }

        $schemaHash = $checkpoint->getAttribute('schema_hash');

        if (! is_string($schemaHash)) {
            return false;
        }

        if (hash_equals($schemaHash, $this->schemaHash())) {
            return $this->originalSnapshotHashValid($checkpoint);
        }

        // Historical snapshots are immutable. Only verified source-era
        // schemas with known, lossless domain cutovers may be restored.
        return $this->isCompatibleHistoricalCheckpoint($checkpoint)
            && (! $this->hasOldArtworkDates($checkpoint)
                || $this->historicalArtworkDatesValid((int) $checkpoint->getKey()))
            && (! $this->hasOldExhibitionDates($checkpoint)
                || $this->historicalExhibitionDatesValid($checkpoint))
            && $this->historicalMediaVariantsValid((int) $checkpoint->getKey())
            && $this->originalSnapshotHashValid($checkpoint);
    }

    /**
     * Verify the same immutable snapshot and projection as Stage Version.
     * Report each table independently, including Committed for the LIVE
     * checkpoint; approved Working changes are differences, not corruption.
     *
     * @return array{checkpoint_id:int, historical_date_projection:bool, differences_from_working:int, working_differences_by_table:array<string,int>, working_rights_differences:int, committed_differences_by_table:?array<string,int>}
     */
    public function verifyCheckpointReadOnly(PublicationCheckpoint $checkpoint): array
    {
        $this->schemaGuard->assertParity();
        $checkpoint->refresh();
        $this->assertRestorable($checkpoint);

        $workingDifferences = $this->checkpointDifferencesByTable($checkpoint, 'public');
        $rightsDifferences = $this->rightsSelections->pendingCount($checkpoint);
        $committedDifferences = $this->currentLiveCheckpoint()?->getKey() === $checkpoint->getKey()
            ? $this->checkpointDifferencesByTable($checkpoint, 'committed')
            : null;

        return [
            'checkpoint_id' => (int) $checkpoint->getKey(),
            'historical_date_projection' => $this->hasOldArtworkDates($checkpoint)
                || $this->hasOldExhibitionDates($checkpoint),
            'differences_from_working' => array_sum($workingDifferences) + $rightsDifferences,
            'working_differences_by_table' => $workingDifferences,
            'working_rights_differences' => $rightsDifferences,
            'committed_differences_by_table' => $committedDifferences,
        ];
    }

    public function currentLiveCheckpoint(): ?PublicationCheckpoint
    {
        /** @var PublicationCheckpoint|null $checkpoint */
        $checkpoint = PublicationCheckpoint::query()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->first();

        return $checkpoint;
    }

    public function workingContext(): array
    {
        $context = DB::table('publication_working_context')->where('id', 1)->first();
        $operation = is_string($context->operation ?? null) ? (string) $context->operation : null;
        $sourceId = is_numeric($context->source_publication_checkpoint_id ?? null)
            ? (int) $context->source_publication_checkpoint_id
            : null;

        return [
            'operation' => in_array($operation, ['restore', 'revert'], true) ? $operation : null,
            'source_publication_checkpoint_id' => $sourceId,
        ];
    }

    public function clearWorkingContext(): void
    {
        DB::table('publication_working_context')->where('id', 1)->update([
            'operation' => null,
            'source_publication_checkpoint_id' => null,
            'updated_at' => now(),
        ]);
    }

    public function schemaHash(): string
    {
        return $this->schemaHashForExhibitionColumn(false);
    }

    private function schemaHashForExhibitionColumn(bool $historicalTimestamp): string
    {
        $rows = DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->whereIn('table_name', PublicationSnapshot::TABLES)
            ->orderBy('table_name')
            ->orderBy('ordinal_position')
            ->get([
                'table_name',
                'column_name',
                'ordinal_position',
                'data_type',
                'udt_name',
                'is_nullable',
                'character_maximum_length',
                'numeric_precision',
                'numeric_scale',
                'datetime_precision',
                'is_identity',
                'identity_generation',
                'is_generated',
            ]);

        return hash('sha256', json_encode(
            $rows->map(static function (object $row) use ($historicalTimestamp): array {
                $column = (array) $row;
                if ($historicalTimestamp && $row->table_name === 'exhibitions' && $row->column_name === 'vernissage_at') {
                    $column['data_type'] = 'timestamp with time zone';
                    $column['udt_name'] = 'timestamptz';
                    $column['datetime_precision'] = 6;
                }

                return $column;
            })->all(),
            JSON_THROW_ON_ERROR,
        ));
    }

    public function snapshotHash(string $schema): string
    {
        if (! in_array($schema, ['public', 'committed'], true)) {
            throw new \InvalidArgumentException('Unsupported publication snapshot schema.');
        }

        $context = hash_init('sha256');

        foreach (PublicationSnapshot::TABLES as $table) {
            hash_update($context, "table:{$table}\n");
            // Hash row-by-row instead of materializing entire JSON tables
            // inside PHP. The hash sequence and snapshot identity are unchanged.
            $rows = DB::cursor("SELECT id::text AS row_key, to_jsonb(source)::text AS payload FROM {$schema}.{$table} AS source ORDER BY id");

            foreach ($rows as $row) {
                hash_update($context, (string) $row->row_key."\n".(string) $row->payload."\n");
            }
        }

        return hash_final($context);
    }

    private function assertRestorable(PublicationCheckpoint $checkpoint): void
    {
        if (! (bool) $checkpoint->getAttribute('snapshot_available')) {
            throw ValidationException::withMessages([
                'publication' => 'This legacy commit predates restorable snapshots and can only be inspected.',
            ]);
        }

        // This is the same eligibility decision used by Admin History.
        // It validates original payload integrity before Working is touched.
        if (! $this->isRestorable($checkpoint)) {
            throw ValidationException::withMessages([
                'publication' => 'Snapshot validation failed; the original version remains preserved but cannot be restored safely.',
            ]);
        }
    }

    private function replaceWorkingFromCheckpoint(PublicationCheckpoint $checkpoint): void
    {
        $this->truncateWorkingTables();

        foreach (PublicationSnapshot::RESTORE_TABLES as $table) {
            $payload = $this->versionPayloadExpression($checkpoint, $table);
            DB::statement(
                "INSERT INTO public.{$table} SELECT (jsonb_populate_record(NULL::public.{$table}, {$payload})).* FROM publication_version_rows AS version_row WHERE version_row.publication_checkpoint_id = ? AND version_row.table_name = ? ORDER BY version_row.id",
                [(int) $checkpoint->getKey(), $table],
            );
        }

        if ($this->hasOldExhibitionDates($checkpoint)) {
            $this->projectRestoredExhibitionDates($checkpoint);
        }
        if (! hash_equals((string) $checkpoint->getAttribute('schema_hash'), $this->schemaHash())) {
            $this->canonicalizeRestoredCustomPageSettings();
        }
    }

    private function canonicalizeRestoredCustomPageSettings(): void
    {
        $rows = DB::select('SELECT id, blocks FROM public.custom_page_settings ORDER BY id');
        $videoIds = array_fill_keys(
            DB::table('public.media_assets')
                ->whereIn('mime_type', MediaTypePolicy::VIDEO_MIME_TYPES)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all(),
            true,
        );

        foreach ($rows as $row) {
            $blocks = $row->blocks ?? null;
            if (is_string($blocks)) {
                $blocks = json_decode($blocks, true, 512, JSON_THROW_ON_ERROR);
            }

            $canonical = HistoricalCustomPageBlockCanonicalizer::withComponentIds(
                HistoricalCustomPageBlockCanonicalizer::canonicalize($blocks, static fn (int $id): bool => isset($videoIds[$id])),
                (int) $row->id,
            );
            if ($canonical === $blocks) {
                continue;
            }

            DB::statement(
                'UPDATE public.custom_page_settings SET blocks = ?::jsonb WHERE id = ?',
                [json_encode($canonical, JSON_THROW_ON_ERROR), (int) $row->id],
            );
        }
    }

    private function replaceWorkingFromSchema(string $schema): void
    {
        if ($schema !== 'committed') {
            throw new \InvalidArgumentException('Unsupported publication source schema.');
        }

        $this->truncateWorkingTables();

        foreach (PublicationSnapshot::RESTORE_TABLES as $table) {
            DB::statement("INSERT INTO public.{$table} SELECT * FROM {$schema}.{$table}");
        }
    }

    private function truncateWorkingTables(): void
    {
        DB::statement(
            'TRUNCATE TABLE '.implode(', ', array_map(
                static fn (string $table): string => 'public.'.$table,
                PublicationSnapshot::TABLES,
            )),
        );
    }

    private function pendingCount(): int
    {
        $total = 0;
        foreach (PublicationSnapshot::TABLES as $table) {
            $row = DB::selectOne(sprintf(
                'SELECT COUNT(*)::int AS aggregate FROM public.%1$s AS working FULL OUTER JOIN committed.%1$s AS committed USING (id) WHERE '.PublicationSnapshot::ROW_DIFFERENCE_SQL,
                $table,
            ));
            $total += (int) ($row->aggregate ?? 0);
        }

        return $total + $this->rightsSelections->pendingCount($this->currentLiveCheckpoint());
    }

    private function pendingCountAgainstCheckpoint(PublicationCheckpoint $checkpoint): int
    {
        return array_sum($this->checkpointDifferencesByTable($checkpoint, 'public'))
            + $this->rightsSelections->pendingCount($checkpoint);
    }

    /** @return array<string,int> */
    private function checkpointDifferencesByTable(PublicationCheckpoint $checkpoint, string $schema): array
    {
        if (! in_array($schema, ['public', 'committed'], true)) {
            throw new \InvalidArgumentException('Unsupported publication snapshot schema.');
        }

        $differences = [];
        foreach (PublicationSnapshot::TABLES as $table) {
            if ($table === 'exhibitions' && $this->hasOldExhibitionDates($checkpoint)) {
                $differences[$table] = $this->historicalExhibitionDifferences($checkpoint, $schema);

                continue;
            }

            $payload = $this->versionPayloadExpression($checkpoint, $table);
            $row = DB::selectOne(
                "WITH target AS (SELECT (jsonb_populate_record(NULL::{$schema}.{$table}, {$payload})).* FROM publication_version_rows AS version_row WHERE version_row.publication_checkpoint_id = ? AND version_row.table_name = ?) SELECT COUNT(*)::int AS aggregate FROM {$schema}.{$table} AS working FULL OUTER JOIN target AS committed USING (id) WHERE ".PublicationSnapshot::ROW_DIFFERENCE_SQL,
                [(int) $checkpoint->getKey(), $table],
            );
            $differences[$table] = (int) ($row->aggregate ?? 0);
        }

        return $differences;
    }

    /**
     * Project immutable historical rows into the one current publication
     * schema. Values are taken from source-era migrations, not guessed.
     * Modern rows are unchanged by these idempotent expressions.
     */
    private function versionPayloadExpression(PublicationCheckpoint $checkpoint, string $table): string
    {
        if (hash_equals((string) $checkpoint->getAttribute('schema_hash'), $this->schemaHash())) {
            return 'version_row.payload';
        }

        return match ($table) {
            // Historical snapshots have no individual Artwork override.
            // A missing override uses the Gallery's published defaults.
            'artworks' => '(('.($this->hasOldArtworkDates($checkpoint)
                ? self::HISTORICAL_ARTWORK_DATE_PAYLOAD : 'version_row.payload')
                .") || jsonb_build_object('artwork_information_override', COALESCE(version_row.payload->'artwork_information_override', 'null'::jsonb), 'description_enabled', COALESCE(version_row.payload->'description_enabled', 'true'::jsonb)))",
            'artwork_categories' => <<<'SQL'
((CASE WHEN jsonb_exists(version_row.payload, 'artwork_page_layout')
    THEN version_row.payload
    ELSE (version_row.payload - 'landscape_detail_enabled' - 'landscape_detail_scale'
        - 'portrait_detail_enabled' - 'artwork_page_surface_mode' - 'artwork_menu_surface_wide'
        || jsonb_build_object('artwork_page_layout',
            CASE WHEN COALESCE((version_row.payload->>'landscape_detail_enabled')::boolean, false)
                   OR COALESCE((version_row.payload->>'portrait_detail_enabled')::boolean, false)
                THEN 'expanded' ELSE 'standard' END))
END) || jsonb_build_object(
    'artwork_information', COALESCE(version_row.payload->'artwork_information', 'null'::jsonb),
    'media_viewer_enabled', COALESCE(version_row.payload->'media_viewer_enabled', 'true'::jsonb),
    'artwork_pages_enabled', COALESCE(version_row.payload->'artwork_pages_enabled', 'true'::jsonb),
    'viewer_zoom_enabled', COALESCE(version_row.payload->'viewer_zoom_enabled', 'true'::jsonb),
    'viewer_navigation_enabled', COALESCE(version_row.payload->'viewer_navigation_enabled', 'true'::jsonb)
)) - 'show_on_home'
SQL,
            'site_sections' => <<<'SQL'
(version_row.payload || jsonb_build_object(
    'meta_description',
    CASE
        WHEN jsonb_exists(version_row.payload, 'meta_description')
            THEN version_row.payload->>'meta_description'
        WHEN version_row.payload->>'type' = 'gallery' THEN (
            SELECT CASE WHEN btrim(gallery.payload->>'description') <> ''
                THEN gallery.payload->>'description' ELSE NULL END
            FROM publication_version_rows AS gallery
            WHERE gallery.publication_checkpoint_id = version_row.publication_checkpoint_id
              AND gallery.table_name = 'artwork_categories'
              AND gallery.row_key = version_row.payload->>'artwork_category_id'
            LIMIT 1
        )
        ELSE NULL
    END,
    'template',
    CASE
        WHEN version_row.payload->>'type' = 'gallery'
             AND COALESCE(version_row.payload->>'template', '') IN ('', 'showcase')
            THEN 'standard'
        ELSE version_row.payload->>'template'
    END,
    'is_home',
    CASE
        WHEN jsonb_exists(version_row.payload, 'is_home')
            THEN COALESCE((version_row.payload->>'is_home')::boolean, false)
        ELSE version_row.payload->>'type' = 'home'
    END,
    'public_site_gate', COALESCE(version_row.payload->'public_site_gate', 'false'::jsonb)
))
SQL,
            // Historical versions keep their original category-level Hero
            // eligibility in immutable ArtworkCategory snapshots. Project it
            // into the page-owned Hero configuration only when restored/read.
            'gallery_hero_settings' => <<<'SQL'
(version_row.payload || jsonb_build_object(
    'configuration',
    CASE
        WHEN jsonb_exists(COALESCE(version_row.payload->'configuration', '{}'::jsonb), 'enabled_gallery_ids')
            THEN version_row.payload->'configuration'
        ELSE jsonb_set(
            COALESCE(version_row.payload->'configuration', '{}'::jsonb),
            '{enabled_gallery_ids}',
            COALESCE((
                SELECT jsonb_agg(category.row_key::bigint ORDER BY category.row_key::bigint)
                FROM publication_version_rows AS category
                WHERE category.publication_checkpoint_id = version_row.publication_checkpoint_id
                  AND category.table_name = 'artwork_categories'
                  AND COALESCE((category.payload->>'show_on_home')::boolean, false)
            ), '[]'::jsonb),
            true
        )
    END
))
SQL,
            'media_variants' => "(version_row.payload - 'transform_profile')",
            // Admin confirmation is now a per-user preference, not published
            // site content. Preserve old immutable snapshots without the field.
            'public_content_settings' => "(version_row.payload - 'pages_delete_without_confirmation' - 'pages_auto_publish' - 'navigation_hover_preview' - 'navigation_nesting_enabled')",
            'exhibitions' => self::HISTORICAL_EXHIBITION_OVERRIDES_PAYLOAD
                .($this->hasOldExhibitionDates($checkpoint) ? " - 'date_text'" : ''),
            default => 'version_row.payload',
        };
    }

    /**
     * Reject every unknown historical schema difference. Compare the exact
     * keys AFTER applying only the known source-era cutovers; this is not an
     * "ignore unknown columns" compatibility fallback.
     */
    private function isCompatibleHistoricalCheckpoint(PublicationCheckpoint $checkpoint): bool
    {
        $id = (int) $checkpoint->getKey();
        if (array_key_exists($id, $this->compatibleHistoricalCheckpoints)) {
            return $this->compatibleHistoricalCheckpoints[$id];
        }

        // The old Home presentation table is intentionally retired. A
        // historical checkpoint remains readable, but cannot be restored
        // into the new Page Type and Gallery Hero schema without data loss.
        if (DB::table('publication_version_rows')
            ->where('publication_checkpoint_id', $id)
            ->where('table_name', 'home_presentation_settings')
            ->exists()) {
            return $this->compatibleHistoricalCheckpoints[$id] = false;
        }

        try {
            // A different schema hash alone is never sufficient: there
            // must be real evidence of at least one specifically supported
            // source-era transformation in this checkpoint's stored rows.
            $knownCutover = DB::table('publication_version_rows AS version_row')
                ->where('publication_checkpoint_id', $id)
                ->where(static function ($query): void {
                    $query->where(static function ($rows): void {
                        $rows->where('table_name', 'artworks')
                            ->whereRaw("(jsonb_exists_all(payload, ARRAY['work_year', 'work_date', 'date_precision']) OR NOT jsonb_exists(payload, 'artwork_information_override') OR NOT jsonb_exists(payload, 'description_enabled'))");
                    })->orWhere(static function ($rows): void {
                        $rows->where('table_name', 'exhibitions')
                            ->whereRaw("(jsonb_exists(payload, 'date_text') OR ".self::HISTORICAL_EXHIBITION_OVERRIDES_MISSING.')');
                    })->orWhere(static function ($rows): void {
                        $rows->where('table_name', 'artwork_categories')
                            ->whereRaw("(NOT jsonb_exists(payload, 'artwork_page_layout') OR NOT jsonb_exists(payload, 'artwork_information') OR jsonb_exists(payload, 'show_on_home'))");
                    })->orWhere(static function ($rows): void {
                        $rows->where('table_name', 'site_sections')
                            ->whereRaw("(NOT jsonb_exists(payload, 'meta_description') OR NOT jsonb_exists(payload, 'is_home') OR NOT jsonb_exists(payload, 'public_site_gate'))");
                    })->orWhere(static function ($rows): void {
                        $rows->where('table_name', 'media_variants')
                            ->whereRaw("jsonb_exists(payload, 'transform_profile')");
                    })->orWhere(static function ($rows): void {
                        $rows->where('table_name', 'public_content_settings')
                            ->whereRaw("(jsonb_exists(payload, 'pages_delete_without_confirmation') OR jsonb_exists(payload, 'pages_auto_publish') OR jsonb_exists(payload, 'navigation_hover_preview') OR jsonb_exists(payload, 'navigation_nesting_enabled'))");
                    });
                })
                ->exists();

            // The final Vernissage migration changed only this column's
            // PostgreSQL type. Its JSON payload and all other columns remain
            // identical, so verify that exact predecessor schema fingerprint.
            $knownCutover = $knownCutover || hash_equals(
                (string) $checkpoint->getAttribute('schema_hash'),
                $this->schemaHashForExhibitionColumn(true),
            );

            if (! $knownCutover) {
                return $this->compatibleHistoricalCheckpoints[$id] = false;
            }

            $columns = DB::table('information_schema.columns')
                ->where('table_schema', 'public')
                ->whereIn('table_name', PublicationSnapshot::TABLES)
                ->get(['table_name', 'column_name'])
                ->groupBy('table_name');

            $expected = [];
            $projectionCases = [];
            foreach (PublicationSnapshot::TABLES as $table) {
                $current = $columns->get($table);
                if ($current === null) {
                    return $this->compatibleHistoricalCheckpoints[$id] = false;
                }

                $names = $current->pluck('column_name')
                    ->map(static fn (mixed $name): string => (string) $name)
                    ->all();
                sort($names, SORT_STRING);

                $literals = array_map(
                    static fn (string $name): string => "'".str_replace("'", "''", $name)."'",
                    $names,
                );
                $expected[] = "('{$table}', ARRAY[".implode(', ', $literals).']::text[])';

                $projection = $this->versionPayloadExpression($checkpoint, $table);
                if ($projection !== 'version_row.payload') {
                    $projectionCases[] = "WHEN version_row.table_name = '{$table}' THEN {$projection}";
                }
            }

            $projectedPayload = '(CASE '.implode(' ', $projectionCases).
                ' ELSE version_row.payload END)';

            $shape = DB::selectOne(
                'WITH expected(table_name, column_names) AS (VALUES '.implode(', ', $expected).")
                 SELECT COUNT(*)::int AS invalid
                 FROM publication_version_rows AS version_row
                 LEFT JOIN expected ON expected.table_name = version_row.table_name
                 WHERE version_row.publication_checkpoint_id = ?
                   AND (expected.table_name IS NULL
                        OR jsonb_typeof({$projectedPayload}) IS DISTINCT FROM 'object'
                        OR ARRAY(
                            SELECT name
                            FROM jsonb_object_keys({$projectedPayload}) AS keys(name)
                            ORDER BY name COLLATE \"C\"
                        ) IS DISTINCT FROM expected.column_names)",
                [$id],
            );

            return $this->compatibleHistoricalCheckpoints[$id]
                = (int) ($shape->invalid ?? -1) === 0;
        } catch (\Throwable) {
            return $this->compatibleHistoricalCheckpoints[$id] = false;
        }
    }

    private function hasOldArtworkDates(PublicationCheckpoint $checkpoint): bool
    {
        return DB::table('publication_version_rows')
            ->where('publication_checkpoint_id', $checkpoint->getKey())
            ->where('table_name', 'artworks')
            ->whereRaw("jsonb_exists_all(payload, ARRAY['work_year', 'work_date', 'date_precision'])")
            ->exists();
    }

    private function hasOldExhibitionDates(PublicationCheckpoint $checkpoint): bool
    {
        return DB::table('publication_version_rows')
            ->where('publication_checkpoint_id', $checkpoint->getKey())
            ->where('table_name', 'exhibitions')
            ->whereRaw("jsonb_exists(payload, 'date_text')")
            ->exists();
    }

    /** Convert an immutable snapshot only at the existing restore/read boundary. */
    private function historicalExhibitionDatesValid(PublicationCheckpoint $checkpoint): bool
    {
        try {
            foreach ($this->historicalExhibitionRows($checkpoint) as $row) {
                $payload = $row['payload'];
                $mapped = ExhibitionDate::fromLegacy(
                    $payload['starts_on'],
                    $payload['ends_on'],
                    $payload['date_text'],
                );
                if (($payload['state'] ?? null) === 'published' && $mapped['starts_on'] === null) {
                    return false;
                }
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return list<array{row_key:string,payload:array<string,mixed>}> */
    private function historicalExhibitionRows(PublicationCheckpoint $checkpoint): array
    {
        $rows = DB::table('publication_version_rows AS version_row')
            ->where('publication_checkpoint_id', $checkpoint->getKey())
            ->where('table_name', 'exhibitions')
            ->orderByRaw('row_key::bigint')
            ->selectRaw('row_key, '.self::HISTORICAL_EXHIBITION_OVERRIDES_PAYLOAD.' AS payload')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $payload = is_array($row->payload)
                ? $row->payload
                : json_decode((string) $row->payload, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($payload) || ! array_key_exists('starts_on', $payload)
                || ! array_key_exists('ends_on', $payload) || ! array_key_exists('date_text', $payload)) {
                throw new \RuntimeException('Historical Exhibition payload has an unsupported date shape.');
            }
            $result[] = ['row_key' => (string) $row->row_key, 'payload' => $payload];
        }

        return $result;
    }

    private function projectRestoredExhibitionDates(PublicationCheckpoint $checkpoint): void
    {
        foreach ($this->historicalExhibitionRows($checkpoint) as $row) {
            $payload = $row['payload'];
            $mapped = ExhibitionDate::fromLegacy(
                $payload['starts_on'],
                $payload['ends_on'],
                $payload['date_text'],
            );
            DB::table('exhibitions')->where('id', (int) $row['row_key'])->update($mapped);
        }
    }

    /** Compare the canonical current rows against the immutable original shape. */
    private function historicalExhibitionDifferences(PublicationCheckpoint $checkpoint, string $schema): int
    {
        $expected = [];
        foreach ($this->historicalExhibitionRows($checkpoint) as $row) {
            $record = $row['payload'];
            $mapped = ExhibitionDate::fromLegacy(
                $record['starts_on'],
                $record['ends_on'],
                $record['date_text'],
            );
            unset($record['date_text'], $record['created_at'], $record['updated_at']);
            $record['starts_on'] = $mapped['starts_on'];
            $record['ends_on'] = $mapped['ends_on'];
            ksort($record);
            $expected[$row['row_key']] = $record;
        }

        $current = [];
        foreach (DB::select("SELECT id::text AS row_key, (to_jsonb(source) - 'created_at' - 'updated_at')::text AS payload FROM {$schema}.exhibitions AS source") as $row) {
            $decoded = json_decode((string) $row->payload, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($decoded)) {
                throw new \RuntimeException('Canonical Exhibition snapshot is not a JSON object.');
            }
            ksort($decoded);
            $current[(string) $row->row_key] = $decoded;
        }

        $different = 0;
        foreach (array_unique([...array_keys($current), ...array_keys($expected)]) as $key) {
            if (! array_key_exists($key, $current) || ! array_key_exists($key, $expected) || $current[$key] !== $expected[$key]) {
                $different++;
            }
        }

        return $different;
    }

    private function historicalArtworkDatesValid(int $checkpointId): bool
    {
        try {
            $row = DB::selectOne(<<<'SQL'
SELECT COUNT(*)::int AS invalid
FROM publication_version_rows
WHERE publication_checkpoint_id = ?
  AND table_name = 'artworks'
  AND (
      COALESCE(payload->>'date_precision', '') NOT IN ('unknown', 'year', 'month', 'day')
      OR ((payload->>'work_date') IS NOT NULL
          AND (payload->>'work_year') IS NOT NULL
          AND (payload->>'work_year')::integer <> EXTRACT(YEAR FROM (payload->>'work_date')::date))
      OR ((payload->>'date_precision') IN ('day', 'month') AND (payload->>'work_date') IS NULL)
      OR ((payload->>'date_precision') = 'month'
          AND EXTRACT(DAY FROM (payload->>'work_date')::date) <> 1)
      OR ((payload->>'date_precision') = 'year'
          AND ((payload->>'work_date') IS NOT NULL OR (payload->>'work_year') IS NULL))
      OR ((payload->>'date_precision') = 'unknown'
          AND (payload->>'work_date') IS NOT NULL)
  )
SQL, [$checkpointId]);

            return (int) ($row->invalid ?? -1) === 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * MediaVariant's retired transform_profile allowed several available
     * variants of the same kind. Current schema permits exactly one; reject a
     * historical snapshot that violates that constraint rather than choosing
     * which media bytes to keep.
     */
    private function historicalMediaVariantsValid(int $checkpointId): bool
    {
        try {
            $duplicate = DB::selectOne(<<<'SQL'
SELECT 1 AS conflict
FROM publication_version_rows
WHERE publication_checkpoint_id = ?
  AND table_name = 'media_variants'
  AND payload->>'state' = 'available'
GROUP BY payload->>'media_asset_id', payload->>'variant_kind'
HAVING COUNT(*) > 1
LIMIT 1
SQL, [$checkpointId]);

            return $duplicate === null;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Verify immutable original rows against the hash captured before migration. */
    private function originalSnapshotHashValid(PublicationCheckpoint $checkpoint): bool
    {
        $expected = $checkpoint->getAttribute('snapshot_hash');
        if (! is_string($expected) || strlen($expected) !== 64) {
            return false;
        }

        try {
            // Extra rows are not part of the canonical hash sequence and
            // must never be accepted as part of a restorable checkpoint.
            if (DB::table('publication_version_rows')
                ->where('publication_checkpoint_id', $checkpoint->getKey())
                ->whereNotIn('table_name', PublicationSnapshot::TABLES)
                ->exists()) {
                return false;
            }
            $hash = hash_init('sha256');
            foreach (PublicationSnapshot::TABLES as $table) {
                hash_update($hash, "table:{$table}\n");
                foreach (DB::table('publication_version_rows')
                    ->where('publication_checkpoint_id', $checkpoint->getKey())
                    ->where('table_name', $table)
                    ->selectRaw('row_key, payload::text AS payload')
                    ->orderByRaw('row_key::bigint')
                    ->cursor() as $row) {
                    hash_update($hash, (string) $row->row_key."\n".(string) $row->payload."\n");
                }
            }

            return hash_equals($expected, hash_final($hash));
        } catch (\Throwable) {
            return false;
        }
    }

    private function setWorkingContext(string $operation, int $sourceCheckpointId): void
    {
        DB::table('publication_working_context')->where('id', 1)->update([
            'operation' => $operation,
            'source_publication_checkpoint_id' => $sourceCheckpointId,
            'updated_at' => now(),
        ]);
    }
}
