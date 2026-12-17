<?php

namespace App\Domain\Publication;

use App\Domain\Admin\AdminMutationSnapshotBuffer;
use App\Domain\Content\PublicLegalContent;
use App\Models\PublicationCheckpoint;
use App\Models\PublicContentSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class PublicationService
{
    public function __construct(
        private readonly PublicationMediaCleanupService $mediaCleanup,
        private readonly PublicationSchemaGuard $schemaGuard,
        private readonly PublicationVersionService $versions,
        private readonly MediaRightsPublicationSelections $rightsSelections,
    ) {}

    public function hasPendingChanges(): bool
    {
        // A single database round-trip, short-circuiting at the first
        // semantic difference instead of counting every table for the header.
        $checks = array_map(
            static fn (string $table): string => sprintf(
                '(SELECT 1 AS pending FROM public.%1$s AS working FULL OUTER JOIN committed.%1$s AS committed USING (id) WHERE %2$s LIMIT 1)',
                $table,
                PublicationSnapshot::ROW_DIFFERENCE_SQL,
            ),
            PublicationSnapshot::TABLES,
        );

        $difference = DB::selectOne(
            'SELECT pending FROM ('.implode(' UNION ALL ', $checks).') AS publication_changes LIMIT 1',
        );

        return $difference !== null
            || $this->rightsSelections->pendingCount($this->versions->currentLiveCheckpoint()) > 0;
    }

    /**
     * @return array{
     *     total:int,
     *     groups:list<array{area:string,entity:string,count:int}>
     * }
     */
    public function pendingSummary(): array
    {
        $groups = [];
        $total = 0;

        foreach (PublicationSnapshot::TABLES as $table) {
            $row = DB::selectOne(sprintf(
                'SELECT COUNT(*)::int AS aggregate FROM public.%1$s AS working FULL OUTER JOIN committed.%1$s AS committed USING (id) WHERE '.PublicationSnapshot::ROW_DIFFERENCE_SQL,
                $table,
            ));
            $count = (int) ($row->aggregate ?? 0);
            if ($count < 1) {
                continue;
            }

            $definition = PublicationSnapshot::GROUPS[$table];
            $groups[] = [
                'area' => $definition['area'],
                'entity' => $definition['entity'],
                'count' => $count,
            ];
            $total += $count;
        }

        $rightsCount = $this->rightsSelections->pendingCount($this->versions->currentLiveCheckpoint());
        if ($rightsCount > 0) {
            $groups[] = [
                'area' => 'Storage',
                'entity' => 'Image rights files',
                'count' => $rightsCount,
            ];
            $total += $rightsCount;
        }

        usort($groups, static fn (array $left, array $right): int => [$left['area'], $left['entity']] <=> [$right['area'], $right['entity']]);

        return ['total' => $total, 'groups' => $groups];
    }

    /**
     * Concrete current Working-vs-LIVE rows for on-demand review.
     * Framework-only timestamps are omitted from field differences just as they
     * are from PublicationSnapshot::ROW_DIFFERENCE_SQL.
     *
     * @return array{rows:list<array{area:string,entity:string,table:string,row_key:string,label:string,change:string,fields:list<string>}>,truncated:bool}
     */
    public function pendingDetails(int $limit = 200): array
    {
        $limit = max(1, min(500, $limit));
        $rows = [];
        $truncated = false;

        foreach (PublicationSnapshot::TABLES as $table) {
            $remaining = $limit - count($rows);
            // When full, look for one actual further change before declaring
            // truncation; later tables may contain no differences at all.
            $changes = DB::select(
                "SELECT COALESCE(working.id, committed.id)::text AS row_key, CASE WHEN working.id IS NULL THEN 'removed' WHEN committed.id IS NULL THEN 'added' ELSE 'changed' END AS change_kind, to_jsonb(working)::text AS working_payload, to_jsonb(committed)::text AS committed_payload FROM public.{$table} AS working FULL OUTER JOIN committed.{$table} AS committed USING (id) WHERE ".PublicationSnapshot::ROW_DIFFERENCE_SQL.' ORDER BY COALESCE(working.id, committed.id) LIMIT ?',
                [$remaining + 1],
            );

            if (count($changes) > $remaining) {
                $changes = array_slice($changes, 0, $remaining);
                $truncated = true;
            }

            $definition = PublicationSnapshot::GROUPS[$table];
            foreach ($changes as $change) {
                $working = $this->decodePayload($change->working_payload ?? null);
                $committed = $this->decodePayload($change->committed_payload ?? null);
                $changeKind = (string) $change->change_kind;

                $rows[] = [
                    'area' => $definition['area'],
                    'entity' => $definition['entity'],
                    'table' => $table,
                    'row_key' => (string) $change->row_key,
                    'label' => $this->publicationRowLabel($working ?? $committed, (string) $change->row_key),
                    'change' => $changeKind,
                    'fields' => $changeKind === 'changed'
                        ? $this->changedFields($working ?? [], $committed ?? [])
                        : [],
                ];
            }

            if ($truncated) {
                break;
            }
        }

        if (! $truncated) {
            $remaining = $limit - count($rows);
            $changes = $this->rightsSelections->pendingDetails(
                $this->versions->currentLiveCheckpoint(),
                $remaining + 1,
            );
            if (count($changes) > $remaining) {
                $changes = array_slice($changes, 0, $remaining);
                $truncated = true;
            }

            foreach ($changes as $change) {
                $rows[] = [
                    'area' => 'Storage',
                    'entity' => 'Image rights files',
                    'table' => 'media_rights_artifact_selections',
                    'row_key' => (string) $change->role.':'.(string) $change->source_id,
                    'label' => ((string) $change->role === 'thumbnail' ? 'Thumbnail' : 'Original').' #'.$change->source_id,
                    'change' => (string) $change->change_kind,
                    'fields' => ['rights_artifact'],
                ];
            }
        }

        return ['rows' => $rows, 'truncated' => $truncated];
    }

    /**
     * Report exactly the readiness checks the current Commit path can enforce.
     * Business-domain mutations are expected to preserve their own invariants
     * before they reach the publication snapshot.
     *
     * @param  array{total:int,groups:list<array{area:string,entity:string,count:int}>}|null  $summary
     * @return array{status:string,label:string,blockers:list<string>}
     */
    public function preflight(?array $summary = null): array
    {
        $summary ??= $this->pendingSummary();

        if ($summary['total'] < 1) {
            return [
                'status' => 'idle',
                'label' => 'Nothing staged',
                'blockers' => [],
            ];
        }

        try {
            $this->schemaGuard->assertParity();
            $this->assertWorkingReady();
        } catch (Throwable $exception) {
            return [
                'status' => 'blocked',
                'label' => 'Publication blocked',
                'blockers' => [$exception->getMessage()],
            ];
        }

        return [
            'status' => 'ready',
            'label' => 'Ready to publish',
            'blockers' => [],
        ];
    }

    private function assertWorkingReady(): void
    {
        $this->rightsSelections->assertWorkingReady();

        // Use the current row rather than the request's earlier cached settings.
        $settings = PublicContentSetting::forScope(PublicContentSetting::SCOPE_GENERAL);
        if (! $settings->legal_page_enabled || PublicLegalContent::pageIsPublished($settings)) {
            return;
        }

        $message = PublicLegalContent::pageFields($settings) === []
            ? __('Select at least one section in General → Settings → Legal page, or turn the Legal page off before committing.')
            : __('Complete all four English Legal texts in General, or turn the Legal page off before committing.');

        throw ValidationException::withMessages(['legal_page_enabled' => $message]);
    }

    public function commit(User $actor, ?string $message = null): ?PublicationCheckpoint
    {
        // Bulk snapshot writes bypass model events. Request the same final
        // publication-state response used by ordinary editorial mutations,
        // including a no-op or a rejected Commit from a stale browser.
        app(AdminMutationSnapshotBuffer::class)->markPublicationStateMayHaveChanged();

        $message = is_string($message) ? trim($message) : null;
        if ($message === '') {
            $message = null;
        }
        if ($message !== null && mb_strlen($message) > 240) {
            throw ValidationException::withMessages([
                'message' => 'The Commit message may contain no more than 240 characters.',
            ]);
        }

        $checkpoint = DB::transaction(function () use ($actor, $message): ?PublicationCheckpoint {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);
            $this->schemaGuard->assertParity();
            DB::statement(
                'LOCK TABLE '.implode(', ', array_map(
                    static fn (string $table): string => 'public.'.$table,
                    PublicationSnapshot::TABLES,
                )).' IN SHARE MODE',
            );

            $summary = $this->pendingSummary();
            if ($summary['total'] < 1) {
                $this->versions->clearWorkingContext();

                return null;
            }

            // Recheck readiness under the commit lock; the UI preflight is advisory.
            $this->assertWorkingReady();

            /** @var PublicationCheckpoint|null $parent */
            $parent = PublicationCheckpoint::query()
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->first();
            $workingContext = $this->versions->workingContext();
            $operation = $workingContext['operation'] ?? 'commit';
            $sourceId = $workingContext['source_publication_checkpoint_id'] ?? null;
            /** @var PublicationCheckpoint|null $source */
            $source = is_int($sourceId)
                ? PublicationCheckpoint::query()->find($sourceId)
                : null;

            // TRUNCATE needs ACCESS EXCLUSIVE locks and is not MVCC-safe for
            // existing public snapshots. Remove only altered/missing records
            // first (also covering unique-key swaps), then insert replacements.
            // Compare complete rows including framework timestamps: semantic
            // Pending ignores them, but the committed snapshot hash does not.
            foreach (array_reverse(PublicationSnapshot::RESTORE_TABLES) as $table) {
                DB::statement(
                    "DELETE FROM committed.{$table} AS committed WHERE NOT EXISTS (
                        SELECT 1 FROM public.{$table} AS working
                        WHERE working.id = committed.id
                          AND to_jsonb(working) IS NOT DISTINCT FROM to_jsonb(committed)
                    )",
                );
            }

            foreach (PublicationSnapshot::RESTORE_TABLES as $table) {
                DB::statement(
                    "INSERT INTO committed.{$table}
                     SELECT working.* FROM public.{$table} AS working
                     WHERE NOT EXISTS (
                         SELECT 1 FROM committed.{$table} AS committed
                         WHERE committed.id = working.id
                     )",
                );
            }

            /** @var PublicationCheckpoint $checkpoint */
            $checkpoint = PublicationCheckpoint::query()->create([
                'admin_user_id' => $actor->getKey(),
                'message' => $message,
                'change_count' => $summary['total'],
                'published_at' => now(),
            ]);
            $checkpoint = $this->versions->capture(
                $checkpoint,
                $parent,
                is_string($operation) ? $operation : 'commit',
                $source,
            );
            // Same publication transaction and lock: immutable media choices
            // follow exactly the committed snapshot without changing its hash.
            $this->rightsSelections->captureCheckpoint($checkpoint);

            // Keep the entire Activity association inside the database:
            // a large backlog must not exhaust PHP memory/SQL bind limits.
            DB::statement(
                'INSERT INTO publication_checkpoint_events
                    (publication_checkpoint_id, audit_event_id, created_at)
                 SELECT ?, audit.id, ? FROM audit_events AS audit
                 WHERE NOT EXISTS (
                     SELECT 1 FROM publication_checkpoint_events AS linked
                     WHERE linked.audit_event_id = audit.id
                 )',
                [(int) $checkpoint->getKey(), now()],
            );
            DB::statement(
                'DELETE FROM admin_action_receipts WHERE audit_event_id IN (
                    SELECT audit_event_id FROM publication_checkpoint_events
                    WHERE publication_checkpoint_id = ?
                )',
                [(int) $checkpoint->getKey()],
            );

            $this->versions->clearWorkingContext();

            return $checkpoint;
        }, attempts: 1);

        if ($checkpoint instanceof PublicationCheckpoint) {
            // File cleanup is retryable, and its failure after DB commit
            // cannot turn a successfully published website into a false
            // "Publication failed" response.
            try {
                $this->mediaCleanup->drain();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $checkpoint;
    }

    /** @return array<string,mixed>|null */
    private function decodePayload(mixed $payload): ?array
    {
        if (! is_string($payload) || $payload === '') {
            return null;
        }

        $decoded = json_decode($payload, true);

        return is_array($decoded) ? $decoded : null;
    }

    /** @param array<string,mixed>|null $payload */
    private function publicationRowLabel(?array $payload, string $rowKey): string
    {
        if ($payload !== null) {
            foreach (['title', 'name', 'original_filename', 'navigation_label', 'slug', 'scope', 'storage_key', 'type'] as $key) {
                $value = $payload[$key] ?? null;
                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }
            }
        }

        return '#'.$rowKey;
    }

    /**
     * @param  array<string,mixed>  $working
     * @param  array<string,mixed>  $committed
     * @return list<string>
     */
    private function changedFields(array $working, array $committed): array
    {
        $ignored = ['id' => true, 'created_at' => true, 'updated_at' => true];
        $keys = array_values(array_unique([...array_keys($working), ...array_keys($committed)]));
        sort($keys);

        return array_values(array_filter(
            $keys,
            static fn (string $key): bool => ! isset($ignored[$key])
                && ($working[$key] ?? null) !== ($committed[$key] ?? null),
        ));
    }
}
