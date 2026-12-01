<?php

namespace App\Domain\Content;

use App\Domain\Admin\AdminAuditService;
use App\Domain\Artwork\GalleryEditorialService;
use App\Filament\Support\SiteNodePresentation;
use App\Models\CustomPageSetting;
use App\Models\SiteSection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * An embedded complete template is a real SiteSection owned by its Custom
 * Page. It has one canonical Gallery/Hero/Journal workspace and settings.
 * It cannot borrow or mutate an unrelated Page through a source selector.
 */
final class CustomPageComponentPageService
{
    /** @return array{string,string} */
    public static function template(string $type): array
    {
        return match ($type) {
            'gallery' => [SiteSectionType::Gallery->value, GalleryTemplate::Standard->value],
            'hero_artworks' => [SiteSectionType::Gallery->value, GalleryTemplate::HeroArtworks->value],
            'blog' => [SiteSectionType::Journal->value, JournalTemplate::Blog->value],
            'exhibitions' => [SiteSectionType::Journal->value, JournalTemplate::Exhibitions->value],
            default => throw ValidationException::withMessages([
                'type' => 'Choose a supported complete page component.',
            ]),
        };
    }

    /** Create an actual child page using the existing canonical factories. */
    public function create(CustomPageSetting $owner, string $type, string $name): SiteSection
    {
        self::template($type);
        $parent = $owner->siteSection;
        if (! $parent instanceof SiteSection || $parent->nodeType() !== SiteSectionType::CustomPage) {
            throw ValidationException::withMessages(['component' => 'The Custom Page owner is unavailable.']);
        }

        $title = trim($name);
        if ($title === '') {
            $title = match ($type) {
                'gallery' => 'Gallery',
                'hero_artworks' => 'Hero Artworks',
                'blog' => 'Blog',
                'exhibitions' => 'Exhibitions',
            };
        }
        $title = mb_substr($title, 0, 160);
        // Slugs are stable identities. Component renames do not rewrite URLs.
        $base = rtrim(mb_substr(Str::slug($title), 0, 67), '-');
        $slug = ($base !== '' ? $base : 'component').'-'.Str::lower(Str::random(12));
        $editorial = app(SiteSectionEditorialService::class);

        if ($type === 'gallery') {
            $gallery = app(GalleryEditorialService::class)->create([
                'name' => $title, 'slug' => $slug,
                // The native Gallery factory only accepts Gallery parents.
                // Create the real Page first, then use the canonical Pages
                // placement service to parent it under its Custom Page.
                'parent_section_id' => null,
            ]);
            $page = $gallery->siteSection()->firstOrFail();
            app(SiteSectionOrderService::class)->attachComponentPage($page, $owner);
        } else {
            $page = match ($type) {
                'hero_artworks' => $editorial->createHeroGallery($title, $slug),
                'blog', 'exhibitions' => $editorial->createJournal(
                    $title, $slug, $type === 'blog' ? JournalTemplate::Blog->value : JournalTemplate::Exhibitions->value,
                ),
            };
            app(SiteSectionOrderService::class)->attachComponentPage($page, $owner);
        }

        return $page->refresh();
    }

    /** @param array<string,mixed> $block */
    public function resolve(CustomPageSetting $owner, array $block, bool $required = true): ?SiteSection
    {
        [$type, $template] = self::template((string) ($block['type'] ?? ''));
        $id = $block['page_id'] ?? null;
        if (! is_int($id) || $id < 1) {
            if (! $required) {
                return null;
            }
            throw ValidationException::withMessages(['page_id' => 'The component page is unavailable.']);
        }
        $page = SiteSection::query()
            ->whereKey($id)->where('parent_id', $owner->getAttribute('site_section_id'))
            ->where('type', $type)->where('template', $template)->first();
        if (! $page instanceof SiteSection && $required) {
            throw ValidationException::withMessages([
                'page_id' => 'The component page is missing, has moved or does not match its template.',
            ]);
        }

        return $page;
    }

    /** Synchronize component visibility to its actual page publication state. */
    public function synchronize(CustomPageSetting $owner, array $block): void
    {
        $page = $this->resolve($owner, $block);
        $published = CustomPageSetting::componentPublished($block);
        $state = $published ? 'published' : 'hidden';
        if ((string) $page->getAttribute('state') !== $state) {
            app(SiteSectionEditorialService::class)->updatePlacement(
                $page, $state, (int) $owner->getAttribute('site_section_id'),
            );
        }
    }

    /** Renaming the component renames its own canonical page, not another page. */
    public function rename(CustomPageSetting $owner, array $block): void
    {
        $page = $this->resolve($owner, $block);
        $title = trim((string) ($block['name'] ?? ''));
        if ($title === '' || $title === (string) $page->getAttribute('title')) {
            return;
        }
        if (mb_strlen($title) > 160) {
            throw ValidationException::withMessages(['name' => 'The name must not exceed 160 characters.']);
        }
        if (($block['type'] ?? null) === 'gallery') {
            app(GalleryEditorialService::class)->update(
                $page->artworkCategory()->firstOrFail(), ['name' => $title],
            );

            return;
        }
        $oldTitle = (string) $page->getAttribute('title');
        $page->setAttribute('title', $title);
        if ((string) $page->getAttribute('navigation_label') === $oldTitle) {
            $page->setAttribute('navigation_label', $title);
        }
        $page->save();
        app(AdminAuditService::class)->record(
            app(AdminAuditService::class)->requireActor(),
            'site_section.updated', 'site_section', $page->getKey(),
        );
    }

    /** Never silently delete a Gallery's Artworks or Journal's entries. */
    public function delete(CustomPageSetting $owner, array $block): void
    {
        $page = $this->resolve($owner, $block, required: false);
        if ($page === null) {
            // Removing an obsolete reference must not delete an unrelated
            // Page or cascade through the historical local-module content.
            // The caller removes the block from the owning document.
            return;
        }
        $editorial = app(SiteSectionEditorialService::class);
        if ((string) $page->getAttribute('state') !== 'hidden') {
            $page = $editorial->updatePlacement(
                $page, 'hidden', (int) $owner->getAttribute('site_section_id'),
            );
        }
        if (($block['type'] ?? null) === 'gallery') {
            app(GalleryEditorialService::class)->delete($page->artworkCategory()->firstOrFail());

            return;
        }
        $editorial->deleteConfigurableSection($page);
    }

    /** @param array<string,mixed> $block */
    public function workspaceUrl(CustomPageSetting $owner, array $block): string
    {
        return app(SiteNodePresentation::class)->workspaceUrl($this->resolve($owner, $block));
    }
}
