<?php

namespace App\Domain\Artwork;

use App\Domain\Admin\AdminAuditService;
use App\Domain\Admin\EditorialRichTextValidator;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ArtworkDraftService
{
    public function __construct(
        private readonly AdminAuditService $audit,
        private readonly ArtworkGalleryAssignmentService $assignments,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, ?int $primaryMediaAssetId = null): Artwork
    {
        if (! array_key_exists('artwork_category_id', $data)) {
            throw ValidationException::withMessages(['artwork' => 'Required artwork form data is missing.']);
        }

        $galleryId = (int) $data['artwork_category_id'];
        if ($galleryId <= 0) {
            throw ValidationException::withMessages(['artwork_category_id' => 'The Gallery is required.']);
        }

        // A submitted Position is an explicit override. The ordinary Create
        // form drops its live suggestion before calling this service, so
        // source-driven creation never accidentally switches to Manual.
        $requestedPosition = array_key_exists('position', $data)
            ? filter_var($data['position'], FILTER_VALIDATE_INT)
            : null;
        if ($requestedPosition === false || ($requestedPosition !== null && $requestedPosition < 1)) {
            throw ValidationException::withMessages(['position' => 'Choose a positive Artwork position.']);
        }

        // Drafts may be created without any editorial input. Preserve the
        // database's stable public identity requirements without imposing
        // publishing requirements on unfinished Artworks.
        $data['title'] = trim((string) ($data['title'] ?? '')) ?: 'Untitled';
        if (blank($data['slug'] ?? null)) {
            $base = mb_substr(Str::slug($data['title']), 0, 155);
            $base = $base !== '' ? $base : 'artwork';
            $slug = $base;
            $suffix = 2;
            while (Artwork::query()->where('slug', $slug)->exists()) {
                $slug = $base.'-'.$suffix++;
            }
            $data['slug'] = $slug;
        }

        $data = $this->validatedEditorialData($data);
        unset($data['position']);
        $data['artwork_category_id'] = $galleryId;
        $data['state'] = 'draft';
        $data['published_at'] = null;

        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($galleryId, $data, $actor, $requestedPosition, $primaryMediaAssetId): Artwork {
            /** @var ArtworkCategory|null $gallery */
            $gallery = ArtworkCategory::query()->whereKey($galleryId)->lockForUpdate()->first();
            if (! $gallery instanceof ArtworkCategory) {
                throw ValidationException::withMessages(['artwork_category_id' => 'The Gallery is invalid.']);
            }

            $payload = $this->resolveMaterialName($data);
            $maxPosition = $gallery->artworks()->max('position');
            $payload['position'] = $maxPosition === null ? 0 : ((int) $maxPosition) + 1;

            $artwork = new Artwork;
            $artwork->fill($payload);

            // Automatic order is evaluated by the canonical query after
            // attachment. Fixed placement and explicit rank own Manual order.
            $placement = GalleryPresentation::addPlacement($gallery);
            $manual = GalleryPresentation::sortMode($gallery) === GalleryPresentation::SORT_MANUAL;
            $plan = $requestedPosition !== null || $placement !== GalleryPresentation::ADD_FOLLOW
                || ($manual && $maxPosition !== null)
                ? ArtworkSort::additionOrder($gallery, $artwork, $primaryMediaAssetId, $requestedPosition)
                : null;

            $artwork->save();
            $this->audit->record($actor, 'artwork.created', 'artwork', $artwork->getKey());

            if ($plan !== null) {
                $ids = array_map(fn (int $id): int => $id === 0 ? (int) $artwork->getKey() : $id, $plan);
                app(GalleryEditorialService::class)->reorderArtworks($gallery, $ids);
            }

            return $artwork->fresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Artwork $artwork, array $data): Artwork
    {
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($artwork, $data, $actor): Artwork {
            /** @var Artwork $fresh */
            $fresh = Artwork::query()->whereKey($artwork->getKey())->lockForUpdate()->firstOrFail();
            $payload = $this->validatedEditorialData($data, $fresh);

            if (
                $fresh->getAttribute('published_at') !== null
                && array_key_exists('slug', $payload)
                && (string) $payload['slug'] !== (string) $fresh->getAttribute('slug')
            ) {
                throw ValidationException::withMessages([
                    'slug' => 'The public URL slug is locked after first publication.',
                ]);
            }

            $fresh->fill($this->resolveMaterialName($payload, $fresh));

            if ($fresh->isDirty()) {
                $fresh->save();
                $this->audit->record($actor, 'artwork.updated', 'artwork', $fresh->getKey());
            }

            return $fresh->fresh(['category', 'artworkMedia.mediaAsset']);
        });
    }

    public function delete(Artwork $artwork): void
    {
        $actor = $this->audit->requireActor();

        DB::transaction(function () use ($artwork, $actor): void {
            /** @var Artwork $fresh */
            $fresh = Artwork::query()->whereKey($artwork->getKey())->lockForUpdate()->firstOrFail();
            // Working Published rows must be deletable directly after
            // Submit. Committed visibility is removed by the later Site
            // Commit; immutable publication snapshots remain separate.
            if (! in_array((string) $fresh->getAttribute('state'), ['draft', 'published'], true)) {
                throw ValidationException::withMessages([
                    'artwork' => 'This Artwork is not in a deletable working state.',
                ]);
            }

            $artworkId = (int) $fresh->getKey();
            $galleryId = $fresh->getAttribute('artwork_category_id');
            $fresh->artworkMedia()->delete();
            $fresh->delete();
            if (is_numeric($galleryId)) {
                // The existing Gallery assignment service owns canonical
                // position compaction for detach, move AND draft deletion.
                $this->assignments->normalizeGalleryPositions((int) $galleryId);
            }
            $this->audit->record($actor, 'artwork.deleted', 'artwork', $artworkId);
        });
    }

    /** @param array<string, mixed> $payload */
    private function resolveMaterialName(array $payload, ?Artwork $artwork = null): array
    {
        if (! array_key_exists('medium', $payload)) {
            return $payload;
        }

        $name = trim((string) ($payload['medium'] ?? ''));
        if ($name === '') {
            $payload['medium'] = null;

            return $payload;
        }
        if ($artwork !== null && $name === trim((string) $artwork->getAttribute('medium'))) {
            // An unchanged historical value must not restore a removed preset.
            unset($payload['medium']);

            return $payload;
        }

        $payload['medium'] = app(ArtworkMaterialPresetService::class)->resolveName($name);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validatedEditorialData(array $data, ?Artwork $artwork = null): array
    {
        $allowed = [
            'artwork_category_id',
            'slug',
            'title',
            'medium',
            'dimensions',
            'description',
            'description_enabled',
            'artwork_information_override',
            'year',
            'month',
            'day',
        ];
        $payload = array_intersect_key($data, array_flip($allowed));

        $validator = Validator::make($payload, [
            'artwork_category_id' => [$artwork === null ? 'required' : 'nullable', 'integer', 'min:1'],
            'slug' => [
                'required',
                'string',
                'max:180',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('artworks', 'slug')->ignore($artwork?->getKey()),
            ],
            'title' => ['required', 'string', 'max:240'],
            'medium' => ['nullable', 'string', 'max:240'],
            'dimensions' => ['nullable', 'string', 'max:240'],
            'description' => ['nullable', 'string', 'max:10000'],
            'description_enabled' => ['sometimes', 'boolean'],
            'artwork_information_override' => ['nullable', 'array'],
            'year' => ['nullable', 'integer', 'min:1000', 'max:9999'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'day' => ['nullable', 'integer', 'between:1,31'],
        ]);
        $validator->validate();
        if (is_array($payload['artwork_information_override'] ?? null)) {
            $override = $payload['artwork_information_override'];
            if (array_key_exists('visible', $override) && ! is_array($override['visible'])) {
                throw ValidationException::withMessages(['artwork_information_override' => 'Invalid individual Artwork field selection.']);
            }
            foreach ($override['visible'] ?? [] as $field => $state) {
                if (! array_key_exists($field, ArtworkInformation::FIELDS)
                    || ! in_array($state, [true, false, 0, 1, '0', '1'], true)) {
                    throw ValidationException::withMessages(['artwork_information_override' => 'Invalid individual Artwork field override.']);
                }
            }
            if (array_key_exists('enabled', $override) && ! is_bool($override['enabled'])) {
                throw ValidationException::withMessages(['artwork_information_override' => 'Invalid individual Artwork information state.']);
            }
            $payload['artwork_information_override'] = $override;
        }
        ArtworkDate::validateParts(array_merge([
            'year' => $artwork?->getAttribute('year'),
            'month' => $artwork?->getAttribute('month'),
            'day' => $artwork?->getAttribute('day'),
        ], array_intersect_key($payload, array_flip(['year', 'month', 'day']))));
        if (array_key_exists('description', $payload)) {
            app(EditorialRichTextValidator::class)->validate(
                $payload['description'],
                'description',
                allowEmbeddedMedia: true,
            );
        }

        return $payload;
    }
}
