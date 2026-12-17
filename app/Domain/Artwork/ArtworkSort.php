<?php

namespace App\Domain\Artwork;

use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\MediaAsset;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Shared stable Artwork and primary-Media-added sorting for Gallery and Home. */
final class ArtworkSort
{
    public const NEWEST_ARTWORK = 'newest_artwork';

    public const OLDEST_ARTWORK = 'oldest_artwork';

    public const NEWEST_MEDIA_ADDED = 'newest_media_added';

    public const OLDEST_MEDIA_ADDED = 'oldest_media_added';

    public const NEWEST_CREATED = 'newest_created';

    public const OLDEST_CREATED = 'oldest_created';

    public const SOURCE_RULES = [
        self::NEWEST_MEDIA_ADDED => 'Newest by Media Added',
        self::NEWEST_ARTWORK => 'Newest by Artwork',
        self::OLDEST_MEDIA_ADDED => 'Oldest by Media Added',
        self::OLDEST_ARTWORK => 'Oldest by Artwork',
    ];

    public const DATE_DESC_SQL = 'artworks.year DESC NULLS LAST, artworks.month DESC NULLS LAST, artworks.day DESC NULLS LAST, artworks.created_at DESC, artworks.id DESC';

    public const DATE_ASC_SQL = 'artworks.year ASC NULLS LAST, artworks.month ASC NULLS LAST, artworks.day ASC NULLS LAST, artworks.created_at ASC, artworks.id ASC';

    /**
     * Estimate a draft's insertion rank without writing a provisional Artwork.
     * Actual persistence and public rendering always use apply() in SQL.
     * The new id and created_at are unknown until insertion; ties and
     * concurrent edits can shift this non-authoritative form suggestion.
     */
    public static function suggestedPosition(ArtworkCategory $gallery, ?string $date, ?int $mediaAssetId, ?string $ruleOverride = null): int
    {
        $mode = $ruleOverride ?? GalleryPresentation::sortMode($gallery);
        if ($mode === GalleryPresentation::SORT_MANUAL) {
            return 1;
        }

        $existing = self::apply($gallery->artworks()->getQuery(), $mode)
            ->get(['artworks.id', 'artworks.year', 'artworks.month', 'artworks.day', 'artworks.created_at']);

        return self::insertionRank($existing, $mode, $date, $mediaAssetId);
    }

    /** @param Collection<int, Artwork> $existing Already ordered, excluding the candidate. */
    private static function insertionRank(Collection $existing, string $mode, ?string $date, ?int $mediaAssetId, ?Artwork $candidate = null): int
    {
        $rule = self::canonicalRule($mode);
        $oldest = in_array($rule, [self::OLDEST_ARTWORK, self::OLDEST_MEDIA_ADDED, self::OLDEST_CREATED], true);
        $mediaOrder = in_array($rule, [self::NEWEST_MEDIA_ADDED, self::OLDEST_MEDIA_ADDED], true);
        $createdAt = self::timestamp($candidate?->getAttribute('created_at') ?? CarbonImmutable::now('UTC'));
        $candidateId = $candidate !== null && $candidate->exists ? (int) $candidate->getKey() : PHP_INT_MAX;
        $candidateDate = ArtworkDate::normalize($date);
        $mediaTime = null;
        $mediaByArtwork = [];
        if ($mediaOrder) {
            if ($mediaAssetId !== null && $mediaAssetId > 0) {
                $mediaTime = self::timestamp(MediaAsset::query()->whereKey($mediaAssetId)->value('created_at'));
            }
            $artworkIds = $existing->modelKeys();
            if ($artworkIds !== []) {
                $primaryLinks = DB::table('artwork_media')
                    ->join('media_assets', 'media_assets.id', '=', 'artwork_media.media_asset_id')
                    ->whereIn('artwork_media.artwork_id', $artworkIds)
                    ->where('artwork_media.role', 'primary')
                    ->orderBy('artwork_media.position')
                    ->orderBy('artwork_media.id')
                    ->get(['artwork_media.artwork_id', 'media_assets.created_at']);
                foreach ($primaryLinks as $link) {
                    $mediaByArtwork[$link->artwork_id] ??= self::timestamp($link->created_at);
                }
            }
        }

        foreach ($existing->values() as $index => $artwork) {
            if ($mediaOrder) {
                $comparison = self::compare($mediaTime, $mediaByArtwork[$artwork->getKey()] ?? null, $oldest);
                if ($comparison === 0) {
                    $comparison = self::compare($candidateId, (int) $artwork->getKey(), $oldest);
                }
            } else {
                $comparison = 0;
                if (! in_array($rule, [self::NEWEST_CREATED, self::OLDEST_CREATED], true)) {
                    foreach (['year', 'month', 'day'] as $part) {
                        $comparison = self::compare($candidateDate[$part], $artwork->getAttribute($part), $oldest);
                        if ($comparison !== 0) {
                            break;
                        }
                    }
                }
                if ($comparison === 0) {
                    $comparison = self::compare($createdAt, self::timestamp($artwork->getAttribute('created_at')), $oldest);
                }
                if ($comparison === 0) {
                    $comparison = self::compare($candidateId, (int) $artwork->getKey(), $oldest);
                }
            }

            if ($comparison < 0) {
                return $index + 1;
            }
        }

        return $existing->count() + 1;
    }

    /**
     * Plan insertion before persistence. A zero placeholder identifies a new
     * Artwork without reserving a database identity or writing a draft.
     *
     * @return list<int>
     */
    public static function additionOrder(ArtworkCategory $gallery, Artwork $candidate, ?int $mediaAssetId, ?int $requestedPosition = null): array
    {
        $placement = $requestedPosition !== null ? GalleryPresentation::ADD_FOLLOW : GalleryPresentation::addPlacement($gallery);
        $mode = GalleryPresentation::sortMode($gallery);
        $rule = in_array($placement, [GalleryPresentation::ADD_FIRST, GalleryPresentation::ADD_LAST, GalleryPresentation::ADD_FOLLOW], true)
            ? $mode : $placement;
        $query = $gallery->artworks()->getQuery();
        $query = $rule === GalleryPresentation::SORT_MANUAL
            ? GalleryPresentation::orderArtworks($query, $gallery) : self::apply($query, $rule);
        $ranked = $requestedPosition === null
            && $rule !== GalleryPresentation::SORT_MANUAL
            && ! in_array($placement, [GalleryPresentation::ADD_FIRST, GalleryPresentation::ADD_LAST], true);
        $existing = $query->get($ranked
            ? ['artworks.id', 'artworks.year', 'artworks.month', 'artworks.day', 'artworks.created_at']
            : ['artworks.id']);
        $ids = array_map('intval', $existing->modelKeys());
        if ($requestedPosition !== null && ($requestedPosition < 1 || $requestedPosition > count($ids) + 1)) {
            throw ValidationException::withMessages(['position' => 'Choose a position within the Gallery.']);
        }

        $rank = $requestedPosition ?? match (true) {
            $placement === GalleryPresentation::ADD_LAST => count($ids) + 1,
            $ranked => self::insertionRank($existing, $rule, ArtworkDate::fromArtwork($candidate), $mediaAssetId),
            default => 1,
        };
        array_splice($ids, $rank - 1, 0, [0]);

        return $ids;
    }

    /** @return list<int> */
    public static function editedOrder(ArtworkCategory $gallery, Artwork $candidate, ?int $mediaAssetId, ?int $requestedPosition): array
    {
        $mode = GalleryPresentation::sortMode($gallery);
        $id = (int) $candidate->getKey();
        $query = GalleryPresentation::orderArtworks($gallery->artworks()->getQuery(), $gallery);
        if ($requestedPosition === null && $mode !== GalleryPresentation::SORT_MANUAL) {
            $existing = $query->whereKeyNot($id)->get(['artworks.id', 'artworks.year', 'artworks.month', 'artworks.day', 'artworks.created_at']);
            $ids = array_map('intval', $existing->modelKeys());
            $rank = self::insertionRank($existing, $mode, ArtworkDate::fromArtwork($candidate), $mediaAssetId, $candidate);
        } else {
            $ids = array_map('intval', $query->pluck('id')->all());
            $index = array_search($id, $ids, true);
            if ($index === false) {
                return $ids;
            }
            array_splice($ids, $index, 1);
            $rank = $requestedPosition ?? $index + 1;
        }
        array_splice($ids, min(count($ids), max(0, $rank - 1)), 0, [$id]);

        return $ids;
    }

    /** A non-authoritative Position suggestion matching Gallery creation policy. */
    public static function suggestedAdditionPosition(ArtworkCategory $gallery, ?string $date, ?int $mediaAssetId): int
    {
        $placement = GalleryPresentation::addPlacement($gallery);

        return match ($placement) {
            GalleryPresentation::ADD_FIRST => 1,
            GalleryPresentation::ADD_LAST => $gallery->artworks()->count() + 1,
            GalleryPresentation::ADD_FOLLOW => self::suggestedPosition($gallery, $date, $mediaAssetId),
            default => self::suggestedPosition($gallery, $date, $mediaAssetId, $placement),
        };
    }

    /** NULL always sorts last, including Oldest-first ordering. */
    private static function compare(?int $left, ?int $right, bool $oldest): int
    {
        if ($left === null || $right === null) {
            return $left === $right ? 0 : ($left === null ? 1 : -1);
        }

        return $oldest ? ($left <=> $right) : ($right <=> $left);
    }

    private static function timestamp(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $date = CarbonImmutable::parse($value)->utc();

        return $date->getTimestamp() * 1000000 + (int) $date->format('u');
    }

    /**
     * Gallery persists compact sort keys in varchar(16), whereas Home
     * already stores canonical source-rule keys in JSON. Both resolve here.
     * No second sorting algorithm or compatibility forwarding layer.
     */
    private static function canonicalRule(string $rule): string
    {
        return match ($rule) {
            GalleryPresentation::SORT_NEWEST => self::NEWEST_ARTWORK,
            GalleryPresentation::SORT_NEWEST_MEDIA => self::NEWEST_MEDIA_ADDED,
            GalleryPresentation::SORT_OLDEST_MEDIA => self::OLDEST_MEDIA_ADDED,
            default => $rule,
        };
    }

    /**
     * The single SQL ordering contract shared by ordinary Artwork lists and
     * the per-Gallery representative window. No duplicate date/media rule.
     */
    public static function orderClause(string $rule): string
    {
        $rule = self::canonicalRule($rule);
        if ($rule === self::NEWEST_ARTWORK || $rule === self::OLDEST_ARTWORK) {
            return $rule === self::OLDEST_ARTWORK ? self::DATE_ASC_SQL : self::DATE_DESC_SQL;
        }

        if ($rule === self::NEWEST_CREATED || $rule === self::OLDEST_CREATED) {
            return $rule === self::OLDEST_CREATED
                ? 'artworks.created_at ASC, artworks.id ASC'
                : 'artworks.created_at DESC, artworks.id DESC';
        }

        if ($rule === self::NEWEST_MEDIA_ADDED || $rule === self::OLDEST_MEDIA_ADDED) {
            $direction = $rule === self::OLDEST_MEDIA_ADDED ? 'ASC' : 'DESC';

            return "(SELECT media_assets.created_at FROM media_assets
                    JOIN artwork_media ON artwork_media.media_asset_id = media_assets.id
                    WHERE artwork_media.artwork_id = artworks.id AND artwork_media.role = 'primary'
                    ORDER BY artwork_media.position, artwork_media.id LIMIT 1)
                    {$direction} NULLS LAST, artworks.id {$direction}";
        }

        throw new \InvalidArgumentException('Unsupported Artwork ordering rule.');
    }

    /** @template T of \Illuminate\Database\Eloquent\Model
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    public static function apply(Builder $query, string $rule): Builder
    {
        return $query->orderByRaw(self::orderClause($rule));
    }
}
