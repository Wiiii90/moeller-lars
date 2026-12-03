<?php

namespace App\Domain\Content;

use App\Domain\Admin\AdminAuditService;
use App\Models\BlogPost;
use App\Models\SiteSection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class JournalEntryOrderService
{
    public function __construct(private readonly AdminAuditService $audit) {}

    /**
     * Reserve the first canonical position for a newly-created Journal entry.
     *
     * Blog lists are editorial timelines: new drafts open at the top,
     * while Move up/down remains a manual override. Existing rows are
     * normalized through temporary positions first so the unique
     * (site_section_id, position) indexes are
     * never violated and the sequence stays contiguous.
     */
    public function nextPosition(Model $model, int $siteSectionId): int
    {
        $this->assertSupported($model);

        return DB::transaction(function () use ($model, $siteSectionId): int {
            SiteSection::query()->whereKey($siteSectionId)->lockForUpdate()->firstOrFail();

            $records = $model->newQuery()
                ->where('site_section_id', $siteSectionId)
                ->orderBy('position')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'position']);

            if ($records->isEmpty()) {
                return 1;
            }

            $maximum = (int) ($records->max('position') ?? 0);
            $temporaryBase = $maximum + $records->count() + 1;

            foreach ($records as $offset => $record) {
                DB::table($model->getTable())
                    ->where('id', $record->getKey())
                    ->update(['position' => $temporaryBase + $offset]);
            }

            foreach ($records as $offset => $record) {
                DB::table($model->getTable())
                    ->where('id', $record->getKey())
                    ->update(['position' => $offset + 2]);
            }

            return 1;
        });
    }

    public function canMove(Model $record, string $direction): bool
    {
        $this->assertDirection($direction);

        return $this->movementAvailability($record)[$direction];
    }

    /** @return array{up:bool,down:bool} */
    public function movementAvailability(Model $record): array
    {
        $this->assertSupported($record);
        $scope = $record->newQuery()->where('site_section_id', $this->sectionId($record));
        $fresh = (clone $scope)->whereKey($record->getKey())->first(['id', 'position']);
        if ($fresh === null) {
            return ['up' => false, 'down' => false];
        }

        // Availability is a read of the current timeline, not a mutation or a
        // materialization of every ID. Preserve the canonical position/id order.
        $position = $fresh->getAttribute('position');
        $id = $fresh->getKey();
        $available = [];
        foreach (['up' => '<', 'down' => '>'] as $direction => $operator) {
            $available[$direction] = (clone $scope)->where(function ($query) use ($operator, $position, $id): void {
                $query->where('position', $operator, $position)
                    ->orWhere(function ($tie) use ($operator, $position, $id): void {
                        $tie->where('position', $position)->where('id', $operator, $id);
                    });
            })->exists();
        }

        return ['up' => $available['up'], 'down' => $available['down']];
    }

    public function move(Model $record, string $direction): bool
    {
        $this->assertSupported($record);
        $this->assertDirection($direction);
        $sectionId = $this->sectionId($record);
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($record, $direction, $sectionId, $actor): bool {
            $records = $this->lockedRecords($record, $sectionId);
            $ordered = $records->values()->all();
            $index = $this->indexOf($ordered, (int) $record->getKey());
            if ($index === null) {
                return false;
            }
            $targetIndex = $direction === 'up' ? $index - 1 : $index + 1;
            if (! array_key_exists($targetIndex, $ordered)) {
                return false;
            }
            [$ordered[$index], $ordered[$targetIndex]] = [$ordered[$targetIndex], $ordered[$index]];

            return $this->persistOrder($record, $records, $ordered, $sectionId, $actor);
        });
    }

    public function moveToPosition(Model $record, int $position): bool
    {
        $this->assertSupported($record);
        $sectionId = $this->sectionId($record);
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($record, $position, $sectionId, $actor): bool {
            $records = $this->lockedRecords($record, $sectionId);
            $ordered = $records->values()->all();
            $from = $this->indexOf($ordered, (int) $record->getKey());
            if ($from === null || $position < 0 || $position >= count($ordered)) {
                return false;
            }
            $to = $position;
            if ($from === $to) {
                return false;
            }

            $moving = $ordered[$from];
            array_splice($ordered, $from, 1);
            array_splice($ordered, $to, 0, [$moving]);

            return $this->persistOrder($record, $records, $ordered, $sectionId, $actor);
        });
    }

    /** @return Collection<int, Model> */
    private function lockedRecords(Model $record, int $sectionId): Collection
    {
        return $record->newQuery()
            ->where('site_section_id', $sectionId)
            ->orderBy('position')->orderBy('id')
            ->lockForUpdate()->get();
    }

    /** @param list<Model> $ordered */
    private function indexOf(array $ordered, int $id): ?int
    {
        foreach ($ordered as $index => $candidate) {
            if ((int) $candidate->getKey() === $id) {
                return $index;
            }
        }

        return null;
    }

    /** @param list<Model> $ordered */
    private function persistOrder(Model $record, Collection $records, array $ordered, int $sectionId, $actor): bool
    {
        $beforeOrder = $records
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
        $afterOrder = array_map(static fn (Model $candidate): int => (int) $candidate->getKey(), $ordered);

        if (! $this->writePositions($record, $records, $ordered)) {
            return false;
        }

        $this->audit->recordOrdering(
            $actor,
            $record instanceof BlogPost ? 'blog_post.reordered' : 'exhibition.reordered',
            $record instanceof BlogPost ? 'blog_post' : 'exhibition',
            (int) $record->getKey(),
            ($record instanceof BlogPost ? 'journal-blog:' : 'journal-exhibitions:').$sectionId,
            $beforeOrder,
            $afterOrder,
            ['site_section_id' => $sectionId],
        );

        return true;
    }

    /** Compact the surviving sequence as part of the caller's logical deletion. */
    public function compactAfterDeletion(Model $record): void
    {
        $this->assertSupported($record);
        DB::transaction(function () use ($record): void {
            $records = $this->lockedRecords($record, $this->sectionId($record));
            $this->writePositions($record, $records, $records->values()->all());
        });
    }

    /** @param list<Model> $ordered */
    private function writePositions(Model $record, Collection $records, array $ordered): bool
    {
        $changes = [];
        foreach ($ordered as $index => $candidate) {
            $position = $index + 1;
            if ((int) $candidate->getAttribute('position') !== $position) {
                $changes[] = [$candidate, $position];
            }
        }
        if ($changes === []) {
            return false;
        }

        $maximum = (int) ($records->max('position') ?? 0);
        $temporaryBase = $maximum + count($records) + 1;
        foreach ($changes as $offset => [$candidate]) {
            DB::table($record->getTable())->where('id', $candidate->getKey())->update(['position' => $temporaryBase + $offset]);
        }
        foreach ($changes as [$candidate, $position]) {
            DB::table($record->getTable())->where('id', $candidate->getKey())->update(['position' => $position, 'updated_at' => now()]);
        }

        return true;
    }

    private function assertSupported(Model $record): void
    {
        if (! $record instanceof BlogPost) {
            throw new InvalidArgumentException('Manual Journal ordering supports BlogPost records only.');
        }
    }

    private function assertDirection(string $direction): void
    {
        if (! in_array($direction, ['up', 'down'], true)) {
            throw new InvalidArgumentException('Journal ordering direction must be up or down.');
        }
    }

    private function sectionId(Model $record): int
    {
        $sectionId = $record->getAttribute('site_section_id');
        if (! is_numeric($sectionId) || (int) $sectionId <= 0) {
            throw new InvalidArgumentException('Journal entries must belong to a SiteSection.');
        }

        return (int) $sectionId;
    }
}
