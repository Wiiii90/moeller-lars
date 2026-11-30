<?php

namespace App\Domain\Content;

use App\Models\ArtworkCategory;
use App\Models\CustomPageModule;
use App\Models\CustomPageSetting;
use App\Models\GalleryHeroSetting;
use App\Models\JournalSetting;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** One local module owns native records without creating hidden SiteSections.
 * Called inside its parent component editor's audited transaction.
 */
final class CustomPageModuleService
{
    public function create(CustomPageSetting $page, string $type, string $name = ''): CustomPageModule
    {
        if (! in_array($type, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
            throw ValidationException::withMessages(['type' => 'Choose a supported module type.']);
        }

        $module = new CustomPageModule;
        $module->setAttribute('custom_page_setting_id', $page->getKey());
        $module->setAttribute('type', $type);
        $module->save();

        if ($type === 'gallery') {
            $category = ArtworkCategory::query()->create([
                'slug' => 'custom-module-'.Str::uuid(),
                'name' => trim($name) !== '' ? mb_substr($name, 0, 160) : 'Gallery',
                'state' => 'published',
                'show_in_navigation' => false,
                'show_on_home' => false,
                'artwork_pages_enabled' => false,
                'position' => 0,
            ]);
            $module->forceFill(['artwork_category_id' => $category->getKey()])->save();
        } elseif ($type === 'hero_artworks') {
            $settings = new GalleryHeroSetting;
            $settings->setAttribute('custom_page_module_id', $module->getKey());
            $settings->setAttribute('configuration', []);
            $settings->save();
        } else {
            $settings = new JournalSetting;
            $settings->setAttribute('custom_page_module_id', $module->getKey());
            $settings->save();
        }

        return $module;
    }

    public function delete(CustomPageModule $module): void
    {
        // Preserve the Gallery media assets; remove only local Artwork records
        // and their attachment pivots before deleting the owner category.
        $category = $module->artworkCategory;
        if ($category instanceof ArtworkCategory) {
            foreach ($category->artworks()->get() as $artwork) {
                $artwork->artworkMedia()->delete();
                $artwork->delete();
            }
        }

        // Journal entry media references are owned by the entries and never
        // imply deletion of the underlying Storage files.
        foreach ($module->posts()->get() as $post) {
            $post->mediaUsages()->delete();
            $post->delete();
        }
        foreach ($module->exhibitions()->get() as $entry) {
            $entry->mediaUsages()->delete();
            $entry->delete();
        }
        $module->heroSetting()->delete();
        $module->journalSetting()->delete();
        $module->delete();
        $category?->delete();
    }
}
