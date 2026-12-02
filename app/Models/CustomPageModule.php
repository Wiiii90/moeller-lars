<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

#[Fillable(['type', 'artwork_category_id'])]
#[Guarded(['id', 'custom_page_setting_id'])]
final class CustomPageModule extends Model
{
    /** @return BelongsTo<CustomPageSetting, $this> */
    public function customPageSetting(): BelongsTo
    {
        return $this->belongsTo(CustomPageSetting::class);
    }

    /** @return BelongsTo<ArtworkCategory, $this> */
    public function artworkCategory(): BelongsTo
    {
        return $this->belongsTo(ArtworkCategory::class);
    }

    /** @return HasMany<BlogPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(BlogPost::class, 'custom_page_module_id');
    }

    /** @return HasMany<Exhibition, $this> */
    public function exhibitions(): HasMany
    {
        return $this->hasMany(Exhibition::class, 'custom_page_module_id');
    }

    /** @return HasOne<GalleryHeroSetting, $this> */
    public function heroSetting(): HasOne
    {
        return $this->hasOne(GalleryHeroSetting::class, 'custom_page_module_id');
    }

    /** @return HasOne<JournalSetting, $this> */
    public function journalSetting(): HasOne
    {
        return $this->hasOne(JournalSetting::class, 'custom_page_module_id');
    }

    /** The component owns an actual module, never a borrowed source Page.
     * @param  array<string,mixed>  $block
     */
    public static function forBlock(array $block, ?CustomPageSetting $owner = null): ?self
    {
        $id = $block['module_id'] ?? null;
        if (! is_int($id) || $id < 1) {
            return null;
        }
        $query = self::query()->whereKey($id)->where('type', $block['type'] ?? null);
        if ($owner !== null) {
            $query->where('custom_page_setting_id', $owner->getKey());
        }

        return $query->first();
    }

    /** Assert a target belongs to this Custom Page, not a different one. */
    public static function owned(int $moduleId, CustomPageSetting $owner): self
    {
        $module = self::query()->whereKey($moduleId)
            ->where('custom_page_setting_id', $owner->getKey())->first();

        if (! $module instanceof self) {
            throw ValidationException::withMessages([
                'module' => 'The selected module is not part of this Custom Page.',
            ]);
        }

        return $module;
    }
}
