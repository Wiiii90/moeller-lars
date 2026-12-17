<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['artwork_category_id', 'slug', 'title', 'medium', 'dimensions', 'description', 'description_enabled', 'artwork_information_override', 'state', 'position', 'legacy_date_raw', 'year', 'month', 'day', 'featured_on_home', 'legacy_id', 'legacy_source', 'migration_batch_id', 'migrated_at', 'published_at'])]
#[Guarded(['id'])]
class Artwork extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'description_enabled' => 'boolean',
            'artwork_information_override' => 'array',
            'year' => 'integer',
            'month' => 'integer',
            'day' => 'integer',
            'featured_on_home' => 'boolean',
            'migrated_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $artwork): void {
            if (blank($artwork->getAttribute('analytics_key'))) {
                $artwork->setAttribute('analytics_key', (string) Str::uuid());
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ArtworkCategory::class, 'artwork_category_id');
    }

    /** @return HasMany<ArtworkMedia, $this> */
    public function artworkMedia(): HasMany
    {
        return $this->hasMany(ArtworkMedia::class);
    }

    public function mediaAssets(): BelongsToMany
    {
        return $this->belongsToMany(MediaAsset::class, 'artwork_media')
            ->withPivot(['role', 'position', 'alt_text_override'])
            ->withTimestamps();
    }
}
