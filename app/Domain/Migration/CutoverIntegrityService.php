<?php

namespace App\Domain\Migration;

use App\Domain\Media\MediaIntegrityService;
use App\Domain\Media\MediaReferenceQuery;
use App\Domain\Publication\PublicationReadContext;
use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationSnapshot;
use App\Domain\Publication\PublicationVersionService;
use App\Models\MediaAsset;
use App\Models\PublicationCheckpoint;
use Illuminate\Support\Facades\DB;
use LogicException;

final class CutoverIntegrityService
{
    /** Fixed evidence scope; never include passwords, sessions or tokens. */
    private const HISTORY_TABLES = [
        'publication_checkpoints',
        'publication_checkpoint_events',
        'publication_version_rows',
        'publication_version_row_manifests',
        'history_payloads',
        'audit_events',
        'admin_action_receipts',
        'publication_working_context',
        'publication_media_cleanups',
        'media_rights_artifacts',
        'media_rights_artifact_selections',
    ];

    public function __construct(
        private readonly PublicationSchemaGuard $schema,
        private readonly PublicationVersionService $versions,
        private readonly PublicationReadContext $context,
        private readonly MediaIntegrityService $media,
        private readonly SiteSectionMigrationValidator $sections,
    ) {}

    /**
     * Evidence from an independently isolated, frozen database and matching
     * media copy. The caller owns transaction consistency and source/target
     * comparison; this method never restores, publishes or modifies content.
     *
     * @return array<string,mixed>
     */
    public function inspect(): array
    {
        if ($this->context->usesCommittedSnapshot()) {
            throw new LogicException('Cutover evidence must start outside the public read context.');
        }
        $this->schema->assertParity();
        $tables = [];
        foreach (['public', 'committed'] as $schema) {
            foreach (PublicationSnapshot::TABLES as $table) {
                $tables[$schema][$table] = $this->fingerprint($schema.'.'.$table);
            }
        }

        $history = [];
        foreach (self::HISTORY_TABLES as $table) {
            $history[$table] = $this->fingerprint('public.'.$table);
        }

        $working = $this->inspectCurrentReferences();
        $committed = $this->context->runCommitted(fn (): array => $this->inspectCurrentReferences());
        $retained = $this->media->retainedEvidence();
        $live = $this->versions->currentLiveCheckpoint();
        $checkpoints = [];
        $reviewRequired = [];
        foreach (PublicationCheckpoint::query()->orderBy('id')->cursor() as $checkpoint) {
            $available = (bool) $checkpoint->getAttribute('snapshot_available');
            $status = $this->versions->checkpointStatus($checkpoint);
            $restorable = $status === 'restorable';
            $id = (int) $checkpoint->getKey();
            $checkpoints[] = [
                'id' => $id,
                'hash' => $checkpoint->getAttribute('hash'),
                'snapshot_hash' => $checkpoint->getAttribute('snapshot_hash'),
                'schema_hash' => $checkpoint->getAttribute('schema_hash'),
                'snapshot_available' => $available,
                'restorable' => $restorable,
                'status' => $status,
            ];
            if ($available && ! in_array($status, [
                'restorable',
                'inspect_only_retired_home',
                'inspect_only_home_with_unhashed_cv',
            ], true)) {
                $reviewRequired[] = $id;
            }
        }

        $liveEvidence = $live !== null && $this->versions->isRestorable($live)
            ? $this->versions->verifyCheckpointReadOnly($live)
            : null;
        $liveMatches = $liveEvidence !== null
            && is_array($liveEvidence['committed_differences_by_table'])
            && array_sum($liveEvidence['committed_differences_by_table']) === 0;
        $actors = $this->actorEvidence();

        return [
            'ok' => $working['ok'] && $committed['ok'] && $retained['ok']
                && $liveMatches && $actors['missing'] === 0 && $reviewRequired === [],
            'schema_hash' => $this->versions->semanticSchemaHash(),
            'tables' => $tables,
            'history' => $history,
            'actor_evidence' => $actors,
            'checkpoints' => $checkpoints,
            'checkpoints_requiring_review' => $reviewRequired,
            'live_checkpoint' => $liveEvidence,
            'live_matches_committed' => $liveMatches,
            'current_references' => ['public' => $working, 'committed' => $committed],
            'retained_media' => $retained,
        ];
    }

    /** @return array{count:int,sha256:string} */
    private function fingerprint(string $table): array
    {
        // Only internal, fixed table names reach this method.
        $digest = hash_init('sha256');
        $count = 0;
        foreach (DB::cursor("SELECT to_jsonb(row_data)::text AS payload FROM {$table} row_data ORDER BY id") as $row) {
            hash_update($digest, (string) $row->payload."\n");
            $count++;
        }

        return ['count' => $count, 'sha256' => hash_final($digest)];
    }

    /** @return array<string,mixed> */
    private function inspectCurrentReferences(): array
    {
        $sections = $this->sections->validate();
        // A fresh instance is required in each scope: its document-derived
        // cache belongs to the current Working or Committed read context.
        $missing = (new MediaReferenceQuery)->unavailableStoredReferenceIds();
        $mediaFailures = [];
        foreach (MediaAsset::query()->orderBy('id')->cursor() as $asset) {
            $issues = $this->media->issues($asset);
            if ($issues !== []) {
                $mediaFailures[] = ['media_asset_id' => (int) $asset->getKey(), 'issues' => $issues];
            }
        }

        return [
            'ok' => $sections['ok'] && $missing === [] && $mediaFailures === [],
            'site_sections' => $sections,
            'unavailable_stored_media_ids' => $missing,
            'media_failures' => $mediaFailures,
        ];
    }

    /** @return array{missing:int,linked_actor_count:int,identity_sha256:string} */
    private function actorEvidence(): array
    {
        $digest = hash_init('sha256');
        $missing = $count = 0;
        // Only identity facts of actors retained by history; never include
        // reusable authentication material in evidence or compare its hash.
        $rows = DB::cursor(<<<'SQL'
            WITH actors AS (
                SELECT admin_user_id AS id FROM public.publication_checkpoints
                UNION
                SELECT admin_user_id FROM public.audit_events
                UNION
                SELECT admin_user_id FROM public.admin_action_receipts
            )
            SELECT actors.id, users.id IS NULL AS missing,
                users.name, users.email, users.is_admin
            FROM actors LEFT JOIN public.users ON users.id = actors.id
            WHERE actors.id IS NOT NULL
            ORDER BY actors.id
            SQL);
        foreach ($rows as $row) {
            $count++;
            $missing += (int) $row->missing;
            hash_update($digest, json_encode($row, JSON_THROW_ON_ERROR)."\n");
        }

        return ['missing' => $missing, 'linked_actor_count' => $count, 'identity_sha256' => hash_final($digest)];
    }
}
