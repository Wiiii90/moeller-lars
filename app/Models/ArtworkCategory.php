<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['video_autoplay_enabled', 'video_sound_on_start', 'slug', 'name', 'edge_navigation_mode', 'sort_mode', 'add_placement', 'show_artwork_information', 'show_media_credits', 'show_media_copyright', 'caption_layout', 'artwork_information', 'media_viewer_enabled', 'artwork_pages_enabled', 'viewer_navigation_enabled', 'viewer_navigation_cyclic', 'legacy_id', 'legacy_source', 'migration_batch_id', 'migrated_at'])]
#[Guarded(['id'])]
class ArtworkCategory extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'video_autoplay_enabled' => 'boolean',
            'video_sound_on_start' => 'boolean',
            'show_artwork_information' => 'boolean',
            'show_media_credits' => 'boolean',
            'show_media_copyright' => 'boolean',
            'artwork_information' => 'array',
            'media_viewer_enabled' => 'boolean',
            'artwork_pages_enabled' => 'boolean',
            'viewer_navigation_enabled' => 'boolean',
            'viewer_navigation_cyclic' => 'boolean',
        ];
    }

    /** @return HasOne<SiteSection, $this> */
    public function siteSection(): HasOne
    {
        return $this->hasOne(SiteSection::class, 'artwork_category_id');
    }

    /** @return HasMany<Artwork, $this> */
    public function artworks(): HasMany
    {
        return $this->hasMany(Artwork::class);
    }
}
