<?php

namespace App\Domain\Artwork;

use App\Domain\Admin\AdminAuditService;
use App\Models\ArtworkMaterialPreset;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ArtworkMaterialPresetService
{
    public function __construct(private readonly AdminAuditService $audit) {}

    /** @return EloquentCollection<int, ArtworkMaterialPreset> */
    public function ordered(): EloquentCollection
    {
        return ArtworkMaterialPreset::query()->orderByRaw('LOWER(name)')->orderBy('name')->orderBy('id')->get();
    }

    public function add(string $name): bool
    {
        $value = $this->validName($name);
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($value, $actor): bool {
            $presets = $this->lockedPresets();
            $this->assertUniqueName($presets, $value);

            // The former manual Position is historical schema only: Material
            // presets are a name directory, like Exhibition directories.
            $created = ArtworkMaterialPreset::query()->create(['name' => $value]);
            $this->audit->record($actor, 'artwork_material_preset.created', 'artwork_material_preset', (int) $created->getKey());

            return true;
        });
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
