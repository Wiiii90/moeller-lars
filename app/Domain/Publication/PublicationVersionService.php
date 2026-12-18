<?php

namespace App\Domain\Publication;

use App\Domain\Admin\AdminAuditService;
use App\Domain\Content\ExhibitionDate;
use App\Domain\Content\HistoricalCustomPageBlockCanonicalizer;
use App\Domain\Content\LegalPageSettings;
use App\Domain\Content\PublicAppearance;
use App\Domain\Content\PublicSiteChrome;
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

    // Fingerprints of deployed source schemas, including their original
    // PostgreSQL column positions. Do not recalculate them from restored tables.
    private const SEPTEMBER_BACKFILL = '46f79bbb00382f343fdb26b65a8a78b3bb429c594f2809c50f5984eedde6e90b';

    private const SEPTEMBER_HOME = '4cb0b8a47b718a772fd4a5460c0a7fe79a620b31dcb2d65597241dc989309ce7';

    private const NOVEMBER_HERO = '091a736a8781694c834d2bfc3164b9c908f94cf60c124a33f455bf7fb9452946';

    private const NOVEMBER_LIVE = 'd9aef7be0b6ac32953473d7458350f0cc9300a3e1b0959531f50d1849b485029';

    private const NOVEMBER_PROJECTION_TARGET = '77e325bd7b76a2b00c795106e5ff12f9a92bb7f3b710568bd4ad93e2a5fe0b97';

    // 7cb1abf57. The backfilled initial checkpoint used this same hash
    // sequence while retaining CV rows outside the checkpoint digest.
    private const SEPTEMBER_TABLES = [
        'artwork_categories', 'artworks', 'artwork_media', 'media_assets', 'media_variants',
        'site_sections', 'custom_page_settings', 'journal_settings', 'journal_entry_media',
        'home_presentation_settings', 'exhibitions', 'exhibition_media', 'blog_posts',
        'public_content_settings', 'redirects',
    ];

    // 4b308ebcd through the introduction of Custom Page modules. Empty
    // tables still contribute a marker and therefore belong in this list.
    private const NOVEMBER_TABLES = [
        'artwork_categories', 'artworks', 'artwork_media', 'media_assets', 'media_variants',
        'site_sections', 'custom_page_settings', 'journal_settings', 'journal_entry_media',
        'gallery_hero_settings', 'exhibitions', 'exhibition_media', 'blog_posts',
        'public_content_settings', 'redirects',
    ];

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
        $schemaHash = $this->semanticSchemaHash();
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
        return $this->checkpointStatus($checkpoint) === 'restorable';
    }

    public function checkpointStatus(PublicationCheckpoint $checkpoint): string
    {
        if (! (bool) $checkpoint->getAttribute('snapshot_available')) {
            return 'snapshot_unavailable';
        }

        $schemaHash = $checkpoint->getAttribute('schema_hash');
        $tables = match ($schemaHash) {
            self::SEPTEMBER_BACKFILL, self::SEPTEMBER_HOME => self::SEPTEMBER_TABLES,
            self::NOVEMBER_HERO, self::NOVEMBER_LIVE => self::NOVEMBER_TABLES,
            default => PublicationSnapshot::TABLES,
        };
        $backfilled = $schemaHash === self::SEPTEMBER_BACKFILL
            && $checkpoint->getAttribute('operation') === 'initial';
        if (! $this->originalSnapshotHashValid($checkpoint, $tables, $backfilled ? ['cv_entries'] : [])) {
            return 'invalid_snapshot';
        }

        if ($backfilled) {
            return 'inspect_only_home_with_unhashed_cv';
        }
        if ($schemaHash === self::SEPTEMBER_HOME) {
            return 'inspect_only_retired_home';
        }
        if ($this->hasCurrentSchema($checkpoint)) {
            return 'restorable';
        }

        return $this->isCompatibleHistoricalCheckpoint($checkpoint)
            && (! $this->hasOldArtworkDates($checkpoint)
                || $this->historicalArtworkDatesValid((int) $checkpoint->getKey()))
            && (! $this->hasOldExhibitionDates($checkpoint)
                || $this->historicalExhibitionDatesValid($checkpoint))
            && $this->historicalMediaVariantsValid((int) $checkpoint->getKey())
            ? 'restorable'
            : 'unsupported_schema';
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

    /** Legacy physical fingerprint used by the published media variant migration. */
    public function schemaHash(): string
    {
        return $this->fingerprintSchema($this->schemaColumns(), true);
    }

    public function semanticSchemaHash(): string
    {
        return $this->fingerprintSchema($this->schemaColumns());
    }

    /** @return list<array<string, mixed>> */
    private function schemaColumns(): array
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

        return $rows->map(static fn (object $row): array => (array) $row)->all();
    }

    private function fingerprintSchema(array $columns, bool $physicalOrdinals = false): string
    {
        if (! $physicalOrdinals) {
            $positions = [];
            foreach ($columns as &$column) {
                // A logical dump drops holes left by deleted columns.
                $table = $column['table_name'];
                $positions[$table] = ($positions[$table] ?? 0) + 1;
                $column['ordinal_position'] = $positions[$table];
            }
        }

        return hash('sha256', json_encode($columns, JSON_THROW_ON_ERROR));
    }

    /** Exact known removal sets for the forward appearance migrations. */
    private function schemaBeforeSiteChrome(array $columns): array
    {
        return $this->withoutSiteChromeFields($columns, [...PublicSiteChrome::ORIGINAL_DEFAULTS, ...PublicSiteChrome::SHEET_DEFAULTS, ...PublicSiteChrome::FOOTER_DISCLOSURE_DEFAULTS, 'footer_column_dividers' => false]);
    }

    private function withoutSiteChromeFields(array $columns, array $fields): array
    {
        return array_values(array_filter($columns, static fn (array $column): bool => $column['table_name'] !== 'public_content_settings'
            || ! array_key_exists($column['column_name'], $fields)));
    }

    /** Exact predecessor of the three Blog section switches. */
    private function schemaBeforeBlogVisibility(array $columns): array
    {
        return array_values(array_filter($columns, static fn (array $column): bool => $column['table_name'] !== 'blog_posts'
            || ! in_array($column['column_name'], ['excerpt_enabled', 'text_enabled', 'gallery_enabled'], true)));
    }

    /** Exact predecessor of nullable Blog media preferences. */
    private function schemaBeforeBlogMediaDefaults(array $columns): array
    {
        $columns = array_values(array_filter($columns, static fn (array $column): bool => $column['table_name'] !== 'blog_posts' || $column['column_name'] !== 'video_controls_enabled'));

        return array_map(static function (array $column): array {
            if ($column['table_name'] === 'blog_posts' && $column['column_name'] === 'image_viewer_enabled') {
                $column['is_nullable'] = 'NO';
            }

            return $column;
        }, $columns);
    }

    private function schemaBeforeBlogCover(array $columns): array
    {
        return array_values(array_filter($columns, static fn (array $column): bool => $column['table_name'] !== 'blog_posts'
            || ! in_array($column['column_name'], ['cover_alignment', 'cover_scale_percent'], true)));
    }

    /** Recover the columns added by the three original profile migrations. */
    private function schemaBeforeSocialProfileRetirement(array $columns): array
    {
        $historical = [];
        foreach ($columns as $column) {
            if ($column['table_name'] !== 'public_content_settings') {
                $historical[] = $column;

                continue;
            }

            // The email and Instagram columns were adjacent. Generalized
            // profile links were added immediately before the scope column.
            if ($column['column_name'] === 'scope') {
                $historical[] = array_replace($column, [
                    'column_name' => 'social_links',
                    'ordinal_position' => $column['ordinal_position'] - 1,
                    'data_type' => 'jsonb',
                    'udt_name' => 'jsonb',
                    'is_nullable' => 'YES',
                    'character_maximum_length' => null,
                ]);
            }
            $historical[] = $column;
            $legacy = match ($column['column_name']) {
                'public_email' => ['column_name' => 'instagram_handle', 'character_maximum_length' => 30],
                'show_public_email' => ['column_name' => 'show_instagram'],
                default => null,
            };
            if ($legacy !== null) {
                $historical[] = array_replace($column, $legacy, ['ordinal_position' => $column['ordinal_position'] + 1]);
            }
        }

        return $historical;
    }

    /** @param  list<array<string, mixed>>  $columns */
    private function schemaWithRetiredRegionalOverride(array $columns): array
    {
        foreach ($columns as $index => $column) {
            if ($column['table_name'] === 'public_content_settings' && $column['column_name'] === 'footer_column_dividers') {
                // Both flags were non-null booleans. The regional switch
                // was appended directly after the last remaining setting.
                $legacy = array_replace($column, [
                    'column_name' => 'regional_formats_overridden',
                    'ordinal_position' => $column['ordinal_position'] + 1,
                ]);
                array_splice($columns, $index + 1, 0, [$legacy]);

                break;
            }
        }

        return $columns;
    }

    private function schemaBeforeLegalTranslations(array $columns): array
    {
        return $this->withoutSiteChromeFields($columns, ['legal_translations' => null]);
    }

    /** Recover the former appended locale-selection column for immutable checkpoints. */
    private function schemaWithRetiredFooterLocales(array $columns): array
    {
        foreach ($columns as $index => $column) {
            if ($column['table_name'] === 'public_content_settings' && $column['column_name'] === 'legal_translations') {
                $legacy = array_replace($column, [
                    'column_name' => 'footer_legal_locales',
                    'ordinal_position' => $column['ordinal_position'] + 1,
                ]);
                array_splice($columns, $index + 1, 0, [$legacy]);

                break;
            }
        }

        return $columns;
    }

    private function schemaBeforeVideoPlayback(array $columns): array
    {
        return array_values(array_filter($columns, static fn (array $column): bool => ! in_array($column['table_name'], ['artwork_categories', 'journal_settings', 'custom_page_settings', 'blog_posts', 'exhibitions'], true)
            || ! in_array($column['column_name'], ['video_autoplay_enabled', 'video_sound_on_start'], true)));
    }

    private function withVideoPlaybackDefaults(string $payload, string $table): string
    {
        $default = match ($table) {
            'artwork_categories', 'journal_settings', 'custom_page_settings' => "'true'::jsonb",
            'blog_posts', 'exhibitions' => "'null'::jsonb",
            default => null,
        };

        if ($default === null) {
            return $payload;
        }

        return "({$payload} || jsonb_build_object(
            'video_autoplay_enabled', COALESCE(version_row.payload->'video_autoplay_enabled', {$default}),
            'video_sound_on_start', COALESCE(version_row.payload->'video_sound_on_start', {$default})))";
    }

    private function schemaBeforeFooterVisibility(array $columns): array
    {
        return array_map(static function (array $column): array {
            if ($column['table_name'] === 'public_content_settings' && $column['column_name'] === 'footer_contact_mode') {
                $column['column_name'] = 'footer_template';
            }

            return $column;
        }, $this->withoutSiteChromeFields($columns, PublicSiteChrome::FOOTER_VISIBILITY_DEFAULTS));
    }

    private function schemaBeforeHomeContentPresets(): array
    {
        return array_values(array_filter($this->schemaColumns(), static fn (array $column): bool =>
            $column['table_name'] !== 'site_sections' || $column['column_name'] !== 'home_content_presets'));
    }

    private function schemaBeforeScrollbarArrows(): array
    {
        return $this->withoutSiteChromeFields($this->schemaBeforeHomeContentPresets(), ['scrollbar_show_arrows' => true]);
    }

    private function schemaBeforeFooterContactAction(): array
    {
        return $this->withoutSiteChromeFields($this->schemaBeforeScrollbarArrows(), [
            'footer_contact_action_text' => null,
            'footer_contact_action_show_icon' => true,
        ]);
    }

    private function schemaBeforeScrollbar(): array
    {
        return $this->withoutSiteChromeFields($this->schemaBeforeFooterContactAction(), PublicAppearance::SCROLLBAR_DEFAULTS);
    }

    private function withScrollbarDefaults(string $payload, string $table): string
    {
        if ($table !== 'public_content_settings') {
            return $payload;
        }

        $defaults = json_encode(PublicAppearance::SCROLLBAR_DEFAULTS, JSON_THROW_ON_ERROR);

        return "('{$defaults}'::jsonb || {$payload})";
    }

    private function schemaBeforePublicEmailIcon(): array
    {
        return $this->withoutSiteChromeFields($this->schemaBeforeScrollbar(), ['public_email_show_icon' => true]);
    }

    private function withPublicEmailIconDefault(string $payload, string $table): string
    {
        return $table !== 'public_content_settings' ? $payload : "({$payload} || jsonb_build_object(
            'public_email_show_icon', COALESCE(version_row.payload->'public_email_show_icon', 'true'::jsonb)))";
    }

    private function matchesKnownColumnTransition(string $hash): bool
    {
        $beforeEmailIcon = $this->schemaBeforePublicEmailIcon();
        $beforeVideo = $this->schemaBeforeVideoPlayback($beforeEmailIcon);
        foreach ([$this->schemaBeforeHomeContentPresets(), $this->schemaBeforeScrollbarArrows(), $this->schemaBeforeFooterContactAction(), $this->schemaBeforeScrollbar(), $beforeEmailIcon, $beforeVideo] as $previous) {
            if (hash_equals($hash, $this->fingerprintSchema($previous))
                || hash_equals($hash, $this->fingerprintSchema($previous, true))) {
                return true;
            }
        }
        // Remove appended columns in reverse order to recover each genuine
        // earlier fingerprint without changing preceding physical ordinals.
        $beforeFooterVisibility = $this->schemaBeforeFooterVisibility($this->schemaBeforePublicEmailIcon());
        $beforeFooterAndVideo = $this->schemaBeforeVideoPlayback($beforeFooterVisibility);
        $beforeTextConstants = $this->withoutSiteChromeFields($beforeFooterAndVideo, ['text_constants' => null]);
        $beforeLegalOrder = $this->withoutSiteChromeFields($beforeTextConstants, ['legal_page_order' => null]);
        $beforeExternalLinks = array_map(static function (array $column): array {
            if ($column['table_name'] === 'public_content_settings' && $column['column_name'] === 'external_links') {
                return array_replace($column, [
                    'column_name' => 'footer_instagram_url', 'data_type' => 'character varying',
                    'udt_name' => 'varchar', 'is_nullable' => 'YES', 'character_maximum_length' => 64,
                ]);
            }

            return $column;
        }, $beforeLegalOrder);
        $beforeLegalPage = $this->withoutSiteChromeFields($beforeExternalLinks, [
            'legal_page_enabled' => false,
            'legal_page_sections' => null,
        ]);
        $beforeFooterLocales = $this->withoutSiteChromeFields($beforeLegalPage, ['footer_instagram_url' => null]);
        $withRetiredFooterLocales = $this->schemaWithRetiredFooterLocales($beforeFooterLocales);
        $columns = $this->schemaBeforeLegalTranslations($beforeFooterLocales);
        $beforeVisibility = $this->schemaBeforeBlogVisibility($columns);
        $current = $this->schemaBeforeBlogMediaDefaults($beforeVisibility);
        foreach ([$beforeFooterVisibility, $beforeFooterAndVideo, $beforeTextConstants, $beforeLegalOrder, $beforeExternalLinks, $beforeLegalPage, $withRetiredFooterLocales, $beforeFooterLocales, $columns, $this->schemaWithRetiredRegionalOverride($columns), $beforeVisibility, $this->schemaWithRetiredRegionalOverride($beforeVisibility), $current, $this->schemaBeforeBlogCover($current)] as $predecessor) {
            if (hash_equals($hash, $this->fingerprintSchema($predecessor))
                || hash_equals($hash, $this->fingerprintSchema($predecessor, true))) {
                return true;
            }
        }

        // All earlier snapshots were created before the social profile table
        // controls and their stored values were retired from General.
        $historical = $this->schemaBeforeSocialProfileRetirement($current);
        $beforeChrome = $this->schemaBeforeSiteChrome($historical);
        $beforeBoth = $this->schemaBeforeBlogCover($beforeChrome);
        $beforeColumnDividers = $this->withoutSiteChromeFields($historical, ['footer_column_dividers' => false]);
        $beforeDisclosure = $this->withoutSiteChromeFields($beforeColumnDividers, PublicSiteChrome::FOOTER_DISCLOSURE_DEFAULTS);
        $beforeSheets = $this->withoutSiteChromeFields($beforeDisclosure, PublicSiteChrome::SHEET_DEFAULTS);
        $beforeLegalMode = array_map(static function (array $column): array {
            if ($column['table_name'] === 'public_content_settings' && $column['column_name'] === 'footer_legal_open_mode') {
                // The in-place boolean conversion retains the physical ordinal.
                $column['column_name'] = 'footer_legal_expanded';
                $column['data_type'] = 'boolean';
                $column['udt_name'] = 'bool';
                $column['character_maximum_length'] = null;
            }

            return $column;
        }, $beforeColumnDividers);
        foreach ([$historical, $beforeColumnDividers, $beforeLegalMode, $beforeDisclosure, $beforeSheets, $beforeChrome, $beforeBoth] as $columns) {
            if (hash_equals($hash, $this->fingerprintSchema($columns))
                || hash_equals($hash, $this->fingerprintSchema($columns, true))) {
                return true;
            }
        }

        return $this->matchesEarlierColumnTransition($hash, $beforeChrome)
            || $this->matchesEarlierColumnTransition($hash, $beforeBoth);
    }

    private function matchesEarlierColumnTransition(string $hash, array $columns): bool
    {
        $without = static fn (array $columns, string $table, array $names): array => array_values(array_filter(
            $columns,
            static fn (array $column): bool => $column['table_name'] !== $table
                || ! in_array($column['column_name'], $names, true),
        ));
        $withoutOverrides = $without($columns, 'exhibitions', ['override_details_enabled', 'override_defaults_enabled']);
        $timestamp = $columns;
        foreach ($timestamp as &$column) {
            if ($column['table_name'] === 'exhibitions' && $column['column_name'] === 'vernissage_at') {
                $column['data_type'] = 'timestamp with time zone';
                $column['udt_name'] = 'timestamptz';
                $column['datetime_precision'] = 6;
            }
        }
        unset($column);
        if (hash_equals($hash, $this->fingerprintSchema($timestamp, true))) {
            return true;
        }

        // Recreate the predecessor of the partial-date and override migrations.
        // Match the complete typed signature, not missing keys in a payload.
        $dates = $withoutOverrides;
        $dateText = null;
        $lastExhibitionColumn = null;
        foreach ($dates as $index => &$column) {
            if ($column['table_name'] !== 'exhibitions') {
                continue;
            }
            $lastExhibitionColumn = $index;
            if ($column['column_name'] === 'starts_on') {
                $dateText = array_replace($column, [
                    'column_name' => 'date_text', 'character_maximum_length' => 160,
                ]);
            }
            if (in_array($column['column_name'], ['starts_on', 'ends_on'], true)) {
                $column['data_type'] = 'date';
                $column['udt_name'] = 'date';
                $column['datetime_precision'] = 0;
                $column['character_maximum_length'] = null;
            }
        }
        unset($column);
        // The released chronology used timestamp(0), added the Exhibition
        // override panels, then Artwork description visibility, then changed
        // the opening to text. Reconstruct those complete source-era shapes.
        $originalTimestamp = array_map(static function (array $column): array {
            if ($column['table_name'] === 'exhibitions' && $column['column_name'] === 'vernissage_at') {
                $column['datetime_precision'] = 0;
            }

            return $column;
        }, $timestamp);
        $beforeDescription = $without($originalTimestamp, 'artworks', ['description_enabled']);
        $beforeOverrides = $without($beforeDescription, 'exhibitions', ['override_details_enabled', 'override_defaults_enabled']);
        $predecessors = [
            $timestamp, $withoutOverrides, $without($columns, 'artworks', ['description_enabled']),
            $originalTimestamp, $beforeDescription, $beforeOverrides,
        ];
        if ($dateText !== null) {
            array_splice($dates, $lastExhibitionColumn + 1, 0, [$dateText]);
            $predecessors[] = $dates;
        }
        // A pre-retirement capture can still carry the original media
        // profile after the published migration replaces the active column.
        $profile = null;
        $afterDigest = null;
        $afterVariants = null;
        foreach ($columns as $index => $column) {
            if ($column['table_name'] !== 'media_variants') {
                continue;
            }
            $afterVariants = $index + 1;
            if ($column['column_name'] === 'mime_type') {
                $profile = array_replace($column, ['column_name' => 'transform_profile']);
            }
            if ($column['column_name'] === 'sha256') {
                $afterDigest = $index + 1;
            }
        }
        if ($profile !== null && $afterDigest !== null) {
            foreach ([$afterDigest, $afterVariants] as $position) {
                $withProfile = $columns;
                array_splice($withProfile, $position, 0, [$profile]);
                $predecessors[] = $withProfile;
            }
        }
        foreach ($predecessors as $predecessor) {
            if (hash_equals($hash, $this->fingerprintSchema($predecessor))) {
                return true;
            }
        }

        return false;
    }

    private function hasCurrentSchema(PublicationCheckpoint $checkpoint): bool
    {
        $hash = (string) $checkpoint->getAttribute('schema_hash');

        $columns = $this->schemaColumns();

        return hash_equals($hash, $this->fingerprintSchema($columns))
            || hash_equals($hash, $this->fingerprintSchema($columns, true));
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
        if (! $this->hasCurrentSchema($checkpoint)) {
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
            $blocks = json_decode($row->blocks, true, 512, JSON_THROW_ON_ERROR);
            $canonical = $this->projectCustomPageBlocks($blocks, (int) $row->id, $videoIds);
            if ($canonical !== $blocks) {
                DB::statement(
                    'UPDATE public.custom_page_settings SET blocks = ?::jsonb WHERE id = ?',
                    [json_encode($canonical, JSON_THROW_ON_ERROR), (int) $row->id],
                );
            }
        }
    }

    private function projectCustomPageBlocks(mixed $blocks, int $settingsId, array $videoIds): mixed
    {
        $canonical = HistoricalCustomPageBlockCanonicalizer::withComponentIds(
            HistoricalCustomPageBlockCanonicalizer::canonicalize($blocks, static fn (int $id): bool => isset($videoIds[$id])),
            $settingsId,
        );

        return array_map(HistoricalCustomPageBlockCanonicalizer::withoutRetiredContactChildren(...), $canonical);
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
            $target = "SELECT (jsonb_populate_record(NULL::{$schema}.{$table}, {$payload})).* FROM publication_version_rows AS version_row WHERE version_row.publication_checkpoint_id = ? AND version_row.table_name = ?";
            $bindings = [(int) $checkpoint->getKey(), $table];
            if ($table === 'custom_page_settings' && ! $this->hasCurrentSchema($checkpoint)) {
                $rows = DB::select(
                    "SELECT {$payload}::text AS payload FROM publication_version_rows AS version_row WHERE publication_checkpoint_id = ? AND table_name = ?",
                    $bindings,
                );
                $videoIds = DB::table('publication_version_rows')
                    ->where('publication_checkpoint_id', $checkpoint->getKey())
                    ->where('table_name', 'media_assets')
                    ->whereIn('payload->mime_type', MediaTypePolicy::VIDEO_MIME_TYPES)
                    ->pluck('row_key')->flip()->all();
                $records = array_map(function (object $row) use ($videoIds): object {
                    $record = json_decode($row->payload, false, 512, JSON_THROW_ON_ERROR);
                    $blocks = json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR)['blocks'];
                    $projected = $this->projectCustomPageBlocks($blocks, (int) $record->id, $videoIds);
                    if ($projected !== $blocks) {
                        $record->blocks = $projected;
                    }

                    return $record;
                }, $rows);
                $target = "SELECT * FROM jsonb_populate_recordset(NULL::{$schema}.{$table}, ?::jsonb)";
                $bindings = [json_encode($records, JSON_THROW_ON_ERROR)];
            }
            $row = DB::selectOne(
                "WITH target AS ({$target}) SELECT COUNT(*)::int AS aggregate FROM {$schema}.{$table} AS working FULL OUTER JOIN target AS committed USING (id) WHERE ".PublicationSnapshot::ROW_DIFFERENCE_SQL,
                $bindings,
            );
            $differences[$table] = (int) ($row->aggregate ?? 0);
        }

        return $differences;
    }

    private function historicalLegalPageSectionsExpression(PublicationCheckpoint $checkpoint): string
    {
        $rows = DB::table('publication_version_rows')
            ->where('publication_checkpoint_id', $checkpoint->getKey())
            ->where('table_name', 'public_content_settings')
            ->whereRaw("NOT jsonb_exists(payload, 'legal_page_sections')")
            ->get(['row_key', 'payload']);
        $sections = [];
        foreach ($rows as $row) {
            $payload = json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR);
            $sections[(int) $row->row_key] = LegalPageSettings::authoredEnglishSections($payload);
        }
        $map = json_encode((object) $sections, JSON_THROW_ON_ERROR);

        return "COALESCE('{$map}'::jsonb -> version_row.row_key, '[]'::jsonb)";
    }

    /**
     * Project immutable historical rows into the one current publication
     * schema. Values are taken from source-era migrations, not guessed.
     * Modern rows are unchanged by these idempotent expressions.
     */
    private function versionPayloadExpression(PublicationCheckpoint $checkpoint, string $table): string
    {
        if ($this->hasCurrentSchema($checkpoint)) {
            if ($table === 'custom_page_settings') {
                // A content-only retirement leaves the physical fingerprint unchanged.
                return <<<'SQL'
                    CASE WHEN jsonb_typeof(version_row.payload->'blocks') = 'array'
                        THEN jsonb_set(version_row.payload, '{blocks}', COALESCE((
                            SELECT jsonb_agg(
                                CASE WHEN block->>'type' = 'contact' AND jsonb_typeof(block->'children') = 'array'
                                    THEN jsonb_set(block, '{children}', COALESCE((
                                        SELECT jsonb_agg(child ORDER BY child_position)
                                        FROM jsonb_array_elements(block->'children') WITH ORDINALITY AS children(child, child_position)
                                        WHERE child->>'type' = 'contact_form'
                                    ), '[]'::jsonb))
                                    ELSE block END
                                ORDER BY block_position
                            )
                            FROM jsonb_array_elements(version_row.payload->'blocks') WITH ORDINALITY AS blocks(block, block_position)
                        ), '[]'::jsonb))
                        ELSE version_row.payload END
                    SQL;
            }

            return 'version_row.payload';
        }

        $payload = $this->historicalVersionPayloadExpression($checkpoint, $table);
        if ($table === 'site_sections') {
            return "('{\"home_content_presets\":null}'::jsonb || {$payload})";
        }
        if ($table !== 'public_content_settings') {
            return $payload;
        }

        // The former width presets also encoded end-button visibility.
        // Project that choice at the immutable checkpoint boundary only.
        return "('{\"footer_contact_action_text\":null,\"footer_contact_action_show_icon\":true}'::jsonb || {$payload}
            || jsonb_build_object(
                'scrollbar_width', CASE WHEN version_row.payload->>'scrollbar_width' = 'plain' THEN 'auto'
                    ELSE COALESCE(version_row.payload->>'scrollbar_width', 'thin') END,
                'scrollbar_show_arrows', COALESCE(version_row.payload->'scrollbar_show_arrows',
                    to_jsonb(COALESCE((version_row.payload->>'scrollbar_width') NOT IN ('plain', 'wide'), true)))))";
    }

    private function historicalVersionPayloadExpression(PublicationCheckpoint $checkpoint, string $table): string
    {
        $hash = (string) $checkpoint->getAttribute('schema_hash');
        foreach ([$this->schemaBeforeHomeContentPresets(), $this->schemaBeforeScrollbarArrows()] as $previous) {
            if (hash_equals($hash, $this->fingerprintSchema($previous))
                || hash_equals($hash, $this->fingerprintSchema($previous, true))) {
                return 'version_row.payload';
            }
        }

        $beforeContactAction = $this->schemaBeforeFooterContactAction();
        $beforeEmailIcon = $this->schemaBeforePublicEmailIcon();
        $beforeVideo = $this->schemaBeforeVideoPlayback($beforeEmailIcon);
        if (hash_equals($hash, $this->fingerprintSchema($beforeContactAction))
            || hash_equals($hash, $this->fingerprintSchema($beforeContactAction, true))) {
            return 'version_row.payload';
        }
        $beforeScrollbar = $this->schemaBeforeScrollbar();
        if (hash_equals($hash, $this->fingerprintSchema($beforeScrollbar))
            || hash_equals($hash, $this->fingerprintSchema($beforeScrollbar, true))) {
            return $this->withScrollbarDefaults('version_row.payload', $table);
        }
        if (hash_equals($hash, $this->fingerprintSchema($beforeEmailIcon))
            || hash_equals($hash, $this->fingerprintSchema($beforeEmailIcon, true))) {
            return $this->withScrollbarDefaults($this->withPublicEmailIconDefault('version_row.payload', $table), $table);
        }
        if (hash_equals($hash, $this->fingerprintSchema($beforeVideo))
            || hash_equals($hash, $this->fingerprintSchema($beforeVideo, true))) {
            return $this->withScrollbarDefaults($this->withPublicEmailIconDefault($this->withVideoPlaybackDefaults('version_row.payload', $table), $table), $table);
        }

        $payload = match ($table) {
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
            'blog_posts' => "((CASE WHEN NOT jsonb_exists_any(version_row.payload, ARRAY['cover_alignment', 'cover_scale_percent'])
                THEN version_row.payload || jsonb_build_object('cover_alignment', 'left', 'cover_scale_percent', 100)
                ELSE version_row.payload END) || jsonb_build_object('video_controls_enabled', COALESCE(version_row.payload->'video_controls_enabled', 'null'::jsonb))) || (CASE
                WHEN NOT jsonb_exists_any(version_row.payload, ARRAY['excerpt_enabled', 'text_enabled', 'gallery_enabled'])
                THEN jsonb_build_object('excerpt_enabled', true, 'text_enabled', true, 'gallery_enabled', true)
                ELSE '{}'::jsonb END)",
            'media_variants' => "(version_row.payload - 'transform_profile')",
            // Admin confirmation is now a per-user preference, not published
            // site content. Preserve old immutable snapshots without the field.
            'public_content_settings' => "(version_row.payload - 'pages_delete_without_confirmation' - 'pages_auto_publish' - 'navigation_hover_preview' - 'navigation_nesting_enabled' - 'social_links' - 'instagram_handle' - 'show_instagram' - 'regional_formats_overridden' - 'footer_legal_locales' - 'footer_instagram_url')",
            'exhibitions' => self::HISTORICAL_EXHIBITION_OVERRIDES_PAYLOAD
                .($this->hasOldExhibitionDates($checkpoint) ? " - 'date_text'" : ''),
            default => 'version_row.payload',
        };

        if ($table === 'public_content_settings') {
            foreach ([PublicSiteChrome::ORIGINAL_DEFAULTS, PublicSiteChrome::SHEET_DEFAULTS] as $introduced) {
                $keys = implode(', ', array_map(static fn (string $key): string => "'{$key}'", array_keys($introduced)));
                $defaults = json_encode($introduced, JSON_THROW_ON_ERROR);
                $payload = "(CASE WHEN NOT jsonb_exists_any(version_row.payload, ARRAY[{$keys}])
                    THEN {$payload} || '{$defaults}'::jsonb ELSE {$payload} END)";
            }

            $footerMode = "({$payload}->>'footer_template')";
            $payload = "(({$payload} - 'footer_template') || jsonb_build_object(
                'footer_contact_mode', COALESCE(version_row.payload->>'footer_contact_mode',
                    CASE WHEN {$footerMode} = 'contact-form-toggle' THEN 'collapsible' ELSE 'always' END),
                'footer_show_external_links', COALESCE(version_row.payload->'footer_show_external_links', 'true'::jsonb),
                'footer_show_site_title', COALESCE(version_row.payload->'footer_show_site_title', 'false'::jsonb),
                'footer_show_copyright', COALESCE(version_row.payload->'footer_show_copyright', 'true'::jsonb),
                'footer_show_contact_form', COALESCE(version_row.payload->'footer_show_contact_form',
                    to_jsonb(COALESCE({$footerMode} IN ('contact-links-form', 'contact-form-toggle', 'legal-contact', 'contact'), false))),
                'footer_show_legal_links', COALESCE(version_row.payload->'footer_show_legal_links', 'true'::jsonb)
            ))";

            $payload = "({$payload} || jsonb_build_object('legal_translations', COALESCE(version_row.payload->'legal_translations', 'null'::jsonb)))";
            $payload = "({$payload} || jsonb_build_object('footer_column_dividers', COALESCE(version_row.payload->'footer_column_dividers', 'false'::jsonb)))";
            $payload = "({$payload} || jsonb_build_object('external_links', COALESCE(version_row.payload->'external_links',
                CASE WHEN NULLIF(btrim(version_row.payload->>'footer_instagram_url'), '') IS NULL THEN '[]'::jsonb
                ELSE jsonb_build_array(jsonb_build_object('id', '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8',
                    'name', 'Instagram', 'url', version_row.payload->>'footer_instagram_url', 'icon', 'instagram')) END)))";
            $legalPageSections = $this->historicalLegalPageSectionsExpression($checkpoint);
            $payload = "({$payload} || jsonb_build_object(
                'legal_page_enabled', COALESCE(version_row.payload->'legal_page_enabled', to_jsonb(jsonb_array_length({$legalPageSections}) > 0)),
                'legal_page_sections', COALESCE(version_row.payload->'legal_page_sections', {$legalPageSections}),
                'legal_page_order', COALESCE(version_row.payload->'legal_page_order', 'null'::jsonb),
                'text_constants', COALESCE(version_row.payload->'text_constants', '[]'::jsonb)
            ))";
            $payload = "(CASE WHEN jsonb_exists(version_row.payload, 'footer_legal_open_mode') THEN {$payload}
                ELSE ({$payload} - 'footer_legal_expanded') || jsonb_build_object('footer_legal_open_mode',
                    CASE WHEN (version_row.payload->>'footer_legal_expanded')::boolean IS TRUE
                        THEN 'all' ELSE 'closed' END) END)";
        }

        $payload = $this->withScrollbarDefaults($this->withPublicEmailIconDefault($this->withVideoPlaybackDefaults($payload, $table), $table), $table);
        $era = $checkpoint->getAttribute('schema_hash');
        if (! in_array($era, [self::NOVEMBER_HERO, self::NOVEMBER_LIVE], true)) {
            return $payload;
        }

        return match ($table) {
            'artwork_categories' => "({$payload} - 'artwork_divider' - 'viewer_zoom_enabled')",
            'site_sections' => "({$payload} || jsonb_build_object('content_heading_mode',
                CASE WHEN (version_row.payload->>'content_heading_enabled')::boolean THEN 'show' ELSE 'inherit' END))",
            'public_content_settings' => "({$payload} || jsonb_build_object(
                'page_heading_enabled', false, 'page_heading_alignment', 'left', 'page_heading_divider', 'none'
            )".($era === self::NOVEMBER_HERO
                ? " || jsonb_build_object('time_format', '24', 'time_zone', 'UTC')"
                : '').')',
            'exhibitions' => "({$payload} - 'position' - 'show_vernissage' || jsonb_build_object(
                'custom_page_module_id', NULL, 'description_enabled',
                COALESCE(btrim(version_row.payload->>'description') <> '', false)))",
            'journal_settings' => "({$payload} || jsonb_build_object(
                'custom_page_module_id', NULL, 'default_image_viewer_enabled', false,
                'default_video_controls_enabled', true, 'default_settings_enabled', true))",
            'blog_posts', 'gallery_hero_settings' => "({$payload} || jsonb_build_object('custom_page_module_id', NULL))",
            'custom_page_settings' => "({$payload} || jsonb_build_object(
                'component_heading_enabled', false, 'component_heading_alignment', 'left', 'component_heading_divider', 'none'))",
            default => $payload,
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
        $schemaHash = (string) $checkpoint->getAttribute('schema_hash');
        // The November payload maps to the released pre-Hotfix schema.
        // Confirm that exact target via the same chronological predecessor chain.
        $knownTransition = $this->matchesKnownColumnTransition(
            in_array($schemaHash, [self::NOVEMBER_HERO, self::NOVEMBER_LIVE], true)
                ? self::NOVEMBER_PROJECTION_TARGET
                : $schemaHash,
        );
        if (! $knownTransition) {
            return false;
        }

        try {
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
                    return false;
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

            $projectedPayload = $projectionCases === []
                ? 'version_row.payload'
                : '(CASE '.implode(' ', $projectionCases).' ELSE version_row.payload END)';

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

            return (int) ($shape->invalid ?? -1) === 0;
        } catch (\Throwable) {
            return false;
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
    private function originalSnapshotHashValid(PublicationCheckpoint $checkpoint, array $tables, array $inspectOnlyTables): bool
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
                ->whereNotIn('table_name', [...$tables, ...$inspectOnlyTables])
                ->exists()) {
                return false;
            }
            $hash = hash_init('sha256');
            foreach ($tables as $table) {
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
