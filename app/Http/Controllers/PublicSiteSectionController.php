<?php

namespace App\Http\Controllers;

use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\JournalMediaRenderer;
use App\Domain\Content\ExhibitionChronology;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SafeRichTextRenderer;
use App\Domain\Content\SitePreviewContext;
use App\Domain\Content\SiteSectionPathPolicy;
use App\Domain\Content\SiteSectionType;
use App\Domain\Media\PublicMedia;
use App\Models\BlogPost;
use App\Models\CustomPageSetting;
use App\Models\CustomPageModule;
use App\Domain\Artwork\GalleryPresentation;
use App\Domain\Artwork\PublicArtworkQuery;
use App\Domain\Artwork\PublicArtworkViewerItem;
use App\Models\Exhibition;
use App\Models\JournalSetting;
use App\Models\MediaAsset;
use App\Models\PublicContentSetting;
use App\Models\Redirect;
use App\Models\SiteSection;
use App\Routing\SiteNodeRoute;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;

final class PublicSiteSectionController extends Controller
{
    public function __construct(
        private readonly PublicArtworkController $artworks,
        private readonly SafeRichTextRenderer $richText,
        private readonly PublicMedia $media,
        private readonly JournalMediaRenderer $journalMedia,
        private readonly SitePreviewContext $preview,
        private readonly SiteNodeRoute $siteNodeRoute,
    ) {}

    public function show(string $section): View|RedirectResponse|JsonResponse
    {
        $query = SiteSection::query()->where('slug', $section);
        $this->preview->constrainSectionQuery($query);
        $siteSection = $query->first();

        if ($siteSection === null) {
            if (! $this->preview->active()) {
                $redirect = Redirect::query()
                    ->where('source_path', '/'.$section)
                    ->where('enabled', true)
                    ->where('reason', SiteSectionPathPolicy::CUSTOM_PAGE_SLUG_REDIRECT_REASON)
                    ->first();

                if ($redirect !== null) {
                    return redirect($redirect->getAttribute('target_path'), (int) $redirect->getAttribute('status_code'));
                }
            }

            return $this->artworks->category($section);
        }

        return $this->renderSection($siteSection);
    }

    public function renderSection(SiteSection $section): View|RedirectResponse|JsonResponse
    {
        return match ($section->nodeType()) {
            SiteSectionType::Gallery => $section->galleryTemplate() === \App\Domain\Content\GalleryTemplate::HeroArtworks
                ? view('pages.gallery.hero', app(\App\Domain\Content\GalleryHeroPresentationResolver::class)->presentation($section))
                : $this->artworks->categoryForSection($section),
            SiteSectionType::CustomPage => $this->customPage($section),
            SiteSectionType::Journal => $this->journal($section),
            default => abort(404),
        };
    }

    public function homeJournalEntry(string $slug): View|RedirectResponse
    {
        $query = SiteSection::query()
            ->where('is_home', true)
            ->where('type', SiteSectionType::Journal->value)
            ->where('template', JournalTemplate::Blog->value);
        $this->preview->constrainSectionQuery($query);
        $journal = $query->first();
        abort_unless($journal instanceof SiteSection, 404);
        $post = $this->findJournalPost($journal, $slug);
        if ($slug !== (string) $post->getKey()) {
            return redirect()->route($this->preview->active() ? 'preview.home.journal.show' : 'home.journal.show', [
                'slug' => $post->getKey(),
            ], 301);
        }

        return view('pages.blog.show', [
            'section' => $journal, 'post' => $post,
            'richText' => $this->richText, 'media' => $this->media,
            'journalMedia' => $this->journalMedia, 'siteNodeRoute' => $this->siteNodeRoute,
        ]);
    }

    public function journalEntry(string $section, string $slug): View|RedirectResponse
    {
        $sectionQuery = SiteSection::query()->where('type', SiteSectionType::Journal->value)->where('template', JournalTemplate::Blog->value)->where('slug', $section);
        $this->preview->constrainSectionQuery($sectionQuery);
        $journal = $sectionQuery->first();
        abort_unless($journal instanceof SiteSection, 404);
        $post = $this->findJournalPost($journal, $slug);
        if ($slug !== (string) $post->getKey()) {
            return redirect()->route($this->preview->active() ? 'preview.journal.show' : 'journal.show', [
                'section' => $section, 'slug' => $post->getKey(),
            ], 301);
        }

        return view('pages.blog.show', [
            'section' => $journal, 'post' => $post, 'richText' => $this->richText, 'media' => $this->media,
            'journalMedia' => $this->journalMedia, 'siteNodeRoute' => $this->siteNodeRoute,
        ]);
    }

    /** Numeric entry IDs are canonical; retained legacy Blog slugs redirect. */
    private function findJournalPost(SiteSection $journal, string $identifier): BlogPost
    {
        $post = ctype_digit($identifier)
            ? $this->blogPostsQuery($journal)->whereKey((int) $identifier)
                ->with('mediaUsages.mediaAsset.variants')->first()
            : null;

        $post ??= $this->blogPostsQuery($journal)->where('slug', $identifier)
            ->with('mediaUsages.mediaAsset.variants')->first();
        abort_unless($post instanceof BlogPost, 404);

        return $post;
    }

    /** Private Stage render of unsaved component state, using the Public Page
     * renderer below without any model/database mutation.
     */
    public function stagedCustomPage(int $section, string $token): View
    {
        $snapshot = session()->get('custom-page.stage.preview.'.$token);
        abort_unless(is_array($snapshot)
            && (int) ($snapshot['section_id'] ?? 0) === $section, 404);

        $page = SiteSection::query()->whereKey($section)
            ->where('type', SiteSectionType::CustomPage->value)->firstOrFail();
        $settings = CustomPageSetting::query()->where('site_section_id', $section)->firstOrFail();
        $blocks = $settings->components();
        $mode = $snapshot['mode'] ?? null;
        $block = $snapshot['block'] ?? null;
        $index = filter_var($snapshot['index'] ?? null, FILTER_VALIDATE_INT);

        $editorDraftIndex = null;
        if ($mode === 'create' && $index === count($blocks) && is_array($block)
            && in_array($block['type'] ?? null, CustomPageSetting::COMPONENT_TYPES, true)) {
            $blocks[] = $block;
            $editorDraftIndex = $index;
        } elseif ($mode === 'selected' && is_int($index) && $index >= 0
            && isset($blocks[$index]) && is_array($block)
            && ($blocks[$index]['type'] ?? null) === ($block['type'] ?? null)
            && ($snapshot['type'] ?? null) === ($block['type'] ?? null)) {
            $blocks[$index] = $block;
            $editorDraftIndex = $index;
        }

        return $this->renderCustomPage($page, $settings, $blocks, $editorDraftIndex);
    }

    /** Every public module request is scoped to its actual Custom Page. */
    private function visibleCustomModule(string $slug, int $moduleId): array
    {
        $query = SiteSection::query()->where('type', SiteSectionType::CustomPage->value);
        $slug === 'home' ? $query->where('is_home', true) : $query->where('slug', $slug);
        $this->preview->constrainSectionQuery($query);
        $page = $query->firstOrFail();
        $settings = CustomPageSetting::query()->where('site_section_id', $page->getKey())->firstOrFail();
        $module = CustomPageModule::query()
            ->whereKey($moduleId)->where('custom_page_setting_id', $settings->getKey())->firstOrFail();
        $visible = collect($settings->components())->contains(
            fn (array $block): bool => (int) ($block['module_id'] ?? 0) === $moduleId
                && ($this->preview->active() || CustomPageSetting::componentPublished($block)),
        );
        abort_unless($visible, 404);

        return [$page, $module];
    }

    /** Canonical Gallery batches and full Viewer sequence, scoped to a local
     * module rather than an unrelated standalone Gallery page.
     */
    public function moduleGallery(string $section, int $module): View|JsonResponse
    {
        [, $local] = $this->visibleCustomModule($section, $module);
        abort_unless($local->getAttribute('type') === 'gallery', 404);
        $category = $local->artworkCategory;
        abort_unless($category !== null, 404);
        $query = app(PublicArtworkQuery::class);

        if (request()->query('gallery_viewer') === '1'
            && request()->header('X-Gallery-Viewer') === '1') {
            $items = $query->moduleCategory($category)->map(
                fn ($artwork): array => app(PublicArtworkViewerItem::class)->forArtwork($artwork, $this->media),
            )->values()->all();

            return response()->json(['items' => $items])->header('Cache-Control', 'private, no-store');
        }

        $requested = request()->query('gallery_page', '1');
        abort_unless(is_scalar($requested)
            && preg_match('/^[1-9][0-9]{0,4}$/', (string) $requested) === 1, 404);
        $page = (int) $requested;
        $batch = $query->moduleCategoryBatch($category, $page);
        $data = [
            'category' => $category, 'artworks' => $batch['artworks'],
            'outline' => $batch['outline'], 'page' => $page, 'media' => $this->media,
            'galleryOffsets' => GalleryPresentation::indexCardOffsets($batch['outline'], $category),
            'galleryGaps' => GalleryPresentation::indexCardGapSteps($batch['outline'], $category),
        ];
        if (request()->header('X-Gallery-Chunk') !== '1') {
            return view('pages.artworks.index', [
                ...$data, 'section' => $local->customPageSetting->siteSection,
                'hasMore' => $batch['hasMore'],
                'galleryUrl' => route('custom.module.gallery', [
                    'section' => $section, 'module' => $module,
                ]),
            ]);
        }

        $styles = '';
        $html = view('pages.artworks.partials.batch', $data)
            ->render(function () use (&$styles): void {
                $styles = app('view')->yieldPushContent('public-component-styles');
            });

        return response()->json([
            'html' => $html, 'styles' => $styles,
            'nextPage' => $batch['hasMore'] ? $page + 1 : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function moduleBlogPost(string $section, int $module, int $post): View
    {
        [$page, $local] = $this->visibleCustomModule($section, $module);
        abort_unless($local->getAttribute('type') === 'blog', 404);
        $query = BlogPost::query()->where('custom_page_module_id', $local->getKey())
            ->whereKey($post)->with('mediaUsages.mediaAsset.variants');
        $this->preview->active()
            ? $query->where('state', '<>', 'archived')
            : $query->publiclyVisible();
        $entry = $query->firstOrFail();

        return view('pages.blog.show', [
            'section' => $page, 'post' => $entry,
            'richText' => $this->richText, 'media' => $this->media,
            'journalMedia' => $this->journalMedia, 'siteNodeRoute' => $this->siteNodeRoute,
        ]);
    }

    private function customPage(SiteSection $section): View
    {
        $section->load('customPageSetting');
        $settings = $section->getRelation('customPageSetting');
        abort_unless($settings instanceof CustomPageSetting, 404);

        return $this->renderCustomPage($section, $settings, $settings->components());
    }

    /** @param list<array<string,mixed>> $blocks */
    private function renderCustomPage(SiteSection $section, CustomPageSetting $settings, array $blocks, ?int $editorDraftBlockIndex = null): View
    {
        $mediaIds = collect($blocks)
            ->filter(fn (array $block): bool => in_array($block['type'] ?? null, CustomPageSetting::MEDIA_COMPONENT_TYPES, true))
            ->pluck('media_asset_id')
            ->filter(fn ($id): bool => is_numeric($id))->map(fn ($id): int => (int) $id)->unique()->values();
        /** @var Collection<int, MediaAsset> $assets */
        $assets = MediaAsset::query()->whereKey($mediaIds)->with('variants')->get()->keyBy(fn (MediaAsset $asset): int => (int) $asset->getKey());

        return view('pages.custom', [
            'section' => $section, 'settings' => $settings, 'blocks' => $blocks, 'assets' => $assets,
            'embedded' => app(\App\Domain\Content\CustomPageEmbeddedContent::class)->presentations($blocks, $editorDraftBlockIndex, $settings),
            'editorDraftBlockIndex' => $editorDraftBlockIndex,
            'generalSettings' => PublicContentSetting::general(), 'richText' => $this->richText, 'media' => $this->media, 'siteNodeRoute' => $this->siteNodeRoute,
        ]);
    }

    private function journal(SiteSection $section): View
    {
        return match ($section->journalTemplate()) {
            JournalTemplate::Blog => $this->blogJournal($section),
            JournalTemplate::Exhibitions => $this->exhibitionsJournal($section),
            null => abort(404),
        };
    }

    private function blogJournal(SiteSection $section): View
    {
        $posts = $this->blogPostsQuery($section)->with('mediaUsages.mediaAsset.variants')->orderBy('position')->orderBy('id')->get();

        return view('pages.blog.index', [
            'section' => $section, 'settings' => JournalSetting::forSection($section), 'posts' => $posts,
            'richText' => $this->richText, 'media' => $this->media, 'journalMedia' => $this->journalMedia, 'siteNodeRoute' => $this->siteNodeRoute,
        ]);
    }

    private function exhibitionsJournal(SiteSection $section): View
    {
        $exhibitions = ExhibitionChronology::order(Exhibition::query()
            ->where('site_section_id', $section->getKey())
            ->where('state', 'published')
            ->with(['mediaUsages.mediaAsset.variants', 'siteSection.journalSetting'])->get());

        return view('pages.exhibitions', [
            'section' => $section, 'settings' => JournalSetting::forSection($section), 'exhibitions' => $exhibitions,
            'richText' => $this->richText, 'media' => $this->media, 'journalMedia' => $this->journalMedia, 'siteNodeRoute' => $this->siteNodeRoute,
        ]);
    }

    /** @return Builder<BlogPost> */
    private function blogPostsQuery(SiteSection $section): Builder
    {
        $query = BlogEditorialService::publicQuery();

        return $query->where('site_section_id', $section->getKey());
    }
}
