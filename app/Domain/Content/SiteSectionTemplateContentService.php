<?php

namespace App\Domain\Content;

use App\Domain\Admin\AdminAuditService;
use App\Domain\Artwork\ArtworkPublicationService;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\BlogPost;
use App\Models\Exhibition;
use App\Models\GalleryHeroSetting;
use App\Models\JournalSetting;
use App\Models\SiteSection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Native template source discovery and one-time content duplication.
 * The caller creates the new Page through its existing editorial factory.
 * Copying never changes the source identity or duplicates Storage assets.
 */
final class SiteSectionTemplateContentService
{
    private const PROVENANCE = ['legacy_id', 'legacy_source', 'migration_batch_id', 'migrated_at'];

    public function __construct(private readonly AdminAuditService $audit) {}

    /** @return array<int,string> */
    public function sourceOptions(?string $type, ?string $template): array
    {
        if (! $this->supports($type, $template)) {
            return [];
        }

        return SiteSection::query()->where('type', $type)->where('template', $template)
            ->with('parent')->orderBy('title')->orderBy('id')->get()
            ->mapWithKeys(static function (SiteSection $page): array {
                $title = (string) $page->getAttribute('title');
                if ($page->parent !== null) {
                    $title = $page->parent->getAttribute('title').' / '.$title;
                }

                return [(int) $page->getKey() => $title];
            })->all();
    }

    private function supports(?string $type, ?string $template): bool
    {
        return $template !== null && match ($type) {
            SiteSectionType::Gallery->value => GalleryTemplate::tryFrom($template) !== null,
            SiteSectionType::Journal->value => JournalTemplate::tryFrom($template) !== null,
            default => false,
        };
    }

    /**
     * Copy only into an empty, unpublished Page during its creation transaction.
     * All identities, placement and the Page publication preference remain
     * independent; entry states, settings and shared asset usages are retained.
     */
    public function copyFromSelection(SiteSection $target, mixed $sourceId): void
    {
        if ($sourceId === null || $sourceId === '') {
            return;
        }
        $id = filter_var($sourceId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || $id === (int) $target->getKey()) {
            throw ValidationException::withMessages(['copy_from_page_id' => 'Choose another existing Page.']);
        }

        DB::transaction(function () use ($target, $id): void {
            $actor = $this->audit->requireActor();
            $pages = SiteSection::query()->whereKey([$id, $target->getKey()])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $pages->get($id);
            $fresh = $pages->get($target->getKey());
            if (! $source instanceof SiteSection || ! $fresh instanceof SiteSection
                || ! $this->supports($fresh->getAttribute('type'), $fresh->getAttribute('template'))
                || $fresh->getAttribute('state') !== 'hidden'
                || $source->getAttribute('type') !== $fresh->getAttribute('type')
                || $source->getAttribute('template') !== $fresh->getAttribute('template')) {
                throw ValidationException::withMessages(['copy_from_page_id' => 'Choose an existing Page with the same template as the new Page.']);
            }

            if ($fresh->nodeType() === SiteSectionType::Journal) {
                $this->copyJournal($source, $fresh);
            } elseif ($fresh->galleryTemplate() === GalleryTemplate::Standard) {
                $this->copyGallery($source, $fresh);
            } else {
                $original = GalleryHeroSetting::query()->where('site_section_id', $source->getKey())->lockForUpdate()->firstOrFail();
                $setting = GalleryHeroSetting::query()->where('site_section_id', $fresh->getKey())->lockForUpdate()->firstOrFail();
                if ($setting->configuration() !== []) {
                    throw ValidationException::withMessages(['copy_from_page_id' => 'Only a new, empty Page can receive copied content.']);
                }
                $setting->setAttribute('configuration', $original->configuration());
                if ($setting->isDirty()) {
                    $setting->save();
                    $this->audit->record($actor, 'site_section.updated', 'site_section', (int) $fresh->getKey());
                }
            }
        });
    }

    private function copyGallery(SiteSection $source, SiteSection $target): void
    {
        $actor = $this->audit->requireActor();
        $original = $source->artworkCategory()->lockForUpdate()->firstOrFail();
        $gallery = $target->artworkCategory()->lockForUpdate()->firstOrFail();
        if ($gallery->artworks()->exists()) {
            throw ValidationException::withMessages(['copy_from_page_id' => 'Only an empty Gallery can receive copied content.']);
        }

        $this->copySettings($original, $gallery, ['slug', 'name']);
        if ($gallery->isDirty()) {
            $gallery->save();
            $this->audit->record($actor, 'artwork_category.updated', 'artwork_category', (int) $gallery->getKey());
        }

        foreach ($original->artworks()->orderBy('position')->orderBy('id')->lockForUpdate()->get() as $artwork) {
            /** @var Artwork $copy */
            $copy = $artwork->replicate([...self::PROVENANCE, 'analytics_key', 'slug', 'featured_on_home'])->unsetRelations();
            $copy->setAttribute('artwork_category_id', $gallery->getKey());
            $base = mb_substr(Str::slug((string) $artwork->getAttribute('title')), 0, 155);
            do {
                $slug = ($base !== '' ? $base : 'artwork').'-'.Str::lower(Str::random(16));
            } while (Artwork::query()->where('slug', $slug)->exists());
            $copy->setAttribute('slug', $slug);
            $copy->save();

            foreach ($artwork->artworkMedia()->orderBy('position')->orderBy('id')->lockForUpdate()->get() as $usage) {
                $link = $usage->replicate()->unsetRelations();
                $link->setAttribute('artwork_id', $copy->getKey());
                $link->save();
            }
            if ($copy->getAttribute('state') === 'published') {
                $copy->load('artworkMedia.mediaAsset.variants');
                $problem = app(ArtworkPublicationService::class)->readiness($copy, true)['publication_problem'];
                if ($problem !== null) {
                    throw ValidationException::withMessages(['copy_from_page_id' => 'Artwork '.$copy->getAttribute('title').': '.$problem]);
                }
            }
            $this->audit->record($actor, 'artwork.created', 'artwork', (int) $copy->getKey());
        }
    }

    private function copyJournal(SiteSection $source, SiteSection $target): void
    {
        $actor = $this->audit->requireActor();
        $targetId = (int) $target->getKey();
        if (BlogPost::query()->where('site_section_id', $targetId)->exists()
            || Exhibition::query()->where('site_section_id', $targetId)->exists()) {
            throw ValidationException::withMessages(['copy_from_page_id' => 'Only an empty Journal can receive copied content.']);
        }

        $original = JournalSetting::query()->where('site_section_id', $source->getKey())->lockForUpdate()->firstOrFail();
        $setting = JournalSetting::query()->where('site_section_id', $targetId)->lockForUpdate()->firstOrFail();
        $this->copySettings($original, $setting);
        if ($setting->isDirty()) {
            $setting->save();
            $this->audit->record($actor, 'journal_setting.updated', 'journal_setting', (int) $setting->getKey());
        }

        // A Journal may retain inactive entries from a former template.
        // Copy exactly the selected native template, not that unrelated data.
        $blog = $target->journalTemplate() === JournalTemplate::Blog;
        $query = $blog ? BlogPost::query() : Exhibition::query();
        foreach ($query->where('site_section_id', $source->getKey())->orderBy('id')->lockForUpdate()->get() as $entry) {
            /** @var BlogPost|Exhibition $copy */
            $copy = $entry->replicate([...self::PROVENANCE, 'slug'])->unsetRelations();
            $copy->setAttribute('site_section_id', $targetId);
            $copy->setAttribute('custom_page_module_id', null);
            $copy->save();

            foreach ($entry->mediaUsages()->lockForUpdate()->get() as $usage) {
                $link = $usage->replicate()->unsetRelations();
                $link->setAttribute('blog_post_id', $blog ? $copy->getKey() : null);
                $link->setAttribute('exhibition_id', $blog ? null : $copy->getKey());
                $link->save();
            }
            if ($copy instanceof Exhibition && $copy->getAttribute('state') === 'published') {
                app(ExhibitionEditorialService::class)->assertPublicReady($copy);
            } elseif ($copy instanceof BlogPost && in_array($copy->getAttribute('state'), ['published', 'scheduled'], true)) {
                app(JournalEntryMediaService::class)->assertPublicReady($copy);
            }
            $entity = $blog ? 'blog_post' : 'exhibition';
            $this->audit->record($actor, $entity.'.created', $entity, (int) $copy->getKey(), ['site_section_id' => $targetId]);
        }
    }

    /** Use model-owned editable settings; never overwrite target identity. */
    private function copySettings(Model $source, Model $target, array $exclude = []): void
    {
        $fields = array_values(array_diff(
            array_intersect($source->getFillable(), array_keys($source->getAttributes())),
            [...self::PROVENANCE, ...$exclude],
        ));
        $target->fill($source->only($fields));
    }
}
