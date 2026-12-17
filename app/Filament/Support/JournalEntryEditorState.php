<?php

namespace App\Filament\Support;

use App\Domain\Content\JournalEntryMediaService;
use App\Models\BlogPost;
use App\Models\Exhibition;
use App\Models\MediaAsset;

final class JournalEntryEditorState
{
    public function __construct(private readonly JournalEntryMediaService $media) {}

    /**
     * Read persisted record and media state for edit conflict detection and
     * mutation feedback. Always query the current rows, not editor state or
     * cached relations; keep the existing deterministic relation ordering.
     *
     * @return array{record:array<string,mixed>,media:list<array<string,mixed>>}
     */
    public static function mutationSnapshot(BlogPost|Exhibition $entry): array
    {
        $fresh = $entry->newQuery()->findOrFail($entry->getKey());
        $media = $fresh->mediaUsages()
            ->orderBy('id')
            ->get()
            ->map(static fn ($usage): array => $usage->getAttributes())
            ->values()
            ->all();

        return [
            'record' => $fresh->getAttributes(),
            'media' => $media,
        ];
    }

    /** @return array<string, mixed> */
    public function for(BlogPost|Exhibition $entry, bool $editingBlog = false): array
    {
        $entry->loadMissing('mediaUsages.mediaAsset.variants');

        foreach ($entry->mediaUsages as $usage) {
            $asset = $usage->getRelationValue('mediaAsset');
            if ($asset instanceof MediaAsset) {
                MediaAssetSelect::primeOptionLabel($asset);
            }
        }

        return [
            ...$this->media->structuredEditorState($entry),
            ...($entry instanceof BlogPost ? [
                'state' => $entry->effectiveState(),
                'schedule_enabled' => $entry->getAttribute('state') === 'scheduled',
                'publication_schedule' => $entry->getAttribute('state') === 'scheduled'
                    ? $entry->getAttribute('scheduled_at') : null,
            ] : []),
            ...($editingBlog && $entry instanceof BlogPost ? [
                'override_defaults_enabled' => $entry->overridesDefaults(),
                'image_viewer_enabled' => $entry->shouldEnableImageViewer(),
                'video_controls_enabled' => $entry->shouldShowVideoPlaybackControls(),
            ] : []),
        ];
    }
}
