<?php

namespace App\Domain\Artwork;

use App\Domain\Admin\AdminAuditService;
use App\Models\ArtworkMaterialPreset;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ArtworkMaterialPresetService
{
    public function __construct(private readonly AdminAuditService $audit) {}

    /** @return EloquentCollection<int, ArtworkMaterialPreset> */
    public function ordered(): EloquentCollection
    {
        return $this->orderedQuery()->get();
    }

    /** @return list<string> */
    public function orderedNames(): array
    {
        return $this->orderedQuery()->pluck('name')->all();
    }

    /** @return Builder<ArtworkMaterialPreset> */
    private function orderedQuery(): Builder
    {
        return ArtworkMaterialPreset::query()->orderByRaw('LOWER(name)')->orderBy('name')->orderBy('id');
    }

    public function add(string $name): bool
    {
        $value = $this->validName($name);
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($value, $actor): bool {
            $presets = $this->lockedPresets();
            $this->assertUniqueName($presets, $value);

            $this->createPreset($value, $actor);

            return true;
        });
    }

    /**
     * Resolve an actual editorial write, never a draft/Preview input change.
     * Preserve the identity of previously encoded historical material names.
     */
    public function resolveName(string $name): string
    {
        $value = $this->validName($name);
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($value, $actor): string {
            $presets = $this->lockedPresets();
            $key = mb_strtolower($value);
            $existing = $presets->first(static fn (ArtworkMaterialPreset $preset): bool =>
                mb_strtolower(trim((string) $preset->getAttribute('name'))) === $key
            );
            if ($existing instanceof ArtworkMaterialPreset) {
                return (string) $existing->getAttribute('name');
            }

            // The original Select showed decoded legacy labels, but persisted
            // their raw names. Typed displayed labels reuse the same presets.
            $displayMatches = $presets->filter(static fn (ArtworkMaterialPreset $preset): bool =>
                mb_strtolower(trim(html_entity_decode((string) $preset->getAttribute('name'), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) === $key
            );
            if ($displayMatches->count() === 1) {
                return (string) $displayMatches->first()->getAttribute('name');
            }
            if ($displayMatches->count() > 1) {
                throw ValidationException::withMessages(['medium' => 'Several saved materials have this label. Choose a saved entry or enter a distinct name.']);
            }

            $this->createPreset($value, $actor);

            return $value;
        });
    }

    private function createPreset(string $value, User $actor): void
    {
        $created = ArtworkMaterialPreset::query()->create(['name' => $value]);
        $this->audit->record($actor, 'artwork_material_preset.created', 'artwork_material_preset', (int) $created->getKey());
    }

    public function rename(int $id, string $name): bool
    {
        $value = $this->validName($name);
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($id, $value, $actor): bool {
            $presets = $this->lockedPresets();
            /** @var ArtworkMaterialPreset|null $preset */
            $preset = $presets->firstWhere('id', $id);
            if (! $preset instanceof ArtworkMaterialPreset) {
                throw ValidationException::withMessages(['name' => 'This material no longer exists.']);
            }
            if ((string) $preset->getAttribute('name') === $value) {
                return false;
            }

            $this->assertUniqueName($presets, $value, $id);
            $preset->forceFill(['name' => $value])->save();
            $this->audit->record($actor, 'artwork_material_preset.renamed', 'artwork_material_preset', $id);

            return true;
        });
    }

    public function delete(int $id): bool
    {
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($id, $actor): bool {
            $presets = $this->lockedPresets();
            /** @var ArtworkMaterialPreset|null $preset */
            $preset = $presets->firstWhere('id', $id);
            if (! $preset instanceof ArtworkMaterialPreset) {
                return false;
            }
            $preset->delete();
            $this->audit->record($actor, 'artwork_material_preset.deleted', 'artwork_material_preset', $id);

            return true;
        });
    }

    /** @return EloquentCollection<int, ArtworkMaterialPreset> */
    private function lockedPresets(): EloquentCollection
    {
        return ArtworkMaterialPreset::query()->orderBy('id')->lockForUpdate()->get();
    }

    private function validName(string $name): string
    {
        $value = trim($name);
        if ($value === '') {
            throw ValidationException::withMessages(['name' => 'Material is required.']);
        }
        if (mb_strlen($value) > 240) {
            throw ValidationException::withMessages(['name' => 'Material may not exceed 240 characters.']);
        }

        return $value;
    }

    /** @param EloquentCollection<int, ArtworkMaterialPreset> $presets */
    private function assertUniqueName(EloquentCollection $presets, string $name, ?int $exceptId = null): void
    {
        $key = mb_strtolower($name);
        $duplicate = $presets->first(static fn (ArtworkMaterialPreset $preset): bool => (int) $preset->getKey() !== $exceptId
            && mb_strtolower(trim((string) $preset->getAttribute('name'))) === $key,
        );
        if ($duplicate instanceof ArtworkMaterialPreset) {
            throw ValidationException::withMessages(['name' => 'This material already exists.']);
        }
    }
}
