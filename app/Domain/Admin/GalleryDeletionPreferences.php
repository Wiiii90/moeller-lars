<?php

namespace App\Domain\Admin;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Per-administrator opt-in for deleting a single Working Artwork immediately.
 * It never authorizes deleting an original Storage file without review.
 */
final class GalleryDeletionPreferences
{
    public function enabled(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            && (bool) $user->getAttribute('gallery_delete_without_confirmation');
    }

    public function update(bool $enabled): bool
    {
        $user = Filament::auth()->user();
        if (! $user instanceof User || ! (bool) $user->getAttribute('is_admin')) {
            throw new RuntimeException('An authenticated administrator is required to update Gallery preferences.');
        }

        return DB::transaction(function () use ($user, $enabled): bool {
            /** @var User $persisted */
            $persisted = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            if ((bool) $persisted->getAttribute('gallery_delete_without_confirmation') === $enabled) {
                return false;
            }

            $persisted->forceFill(['gallery_delete_without_confirmation' => $enabled])->save();
            $user->setAttribute('gallery_delete_without_confirmation', $enabled);

            return true;
        });
    }
}
