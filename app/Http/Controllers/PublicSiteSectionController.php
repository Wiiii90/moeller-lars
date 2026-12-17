<?php

namespace App\Http\Controllers;

use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\CustomPageEditorialService;
use App\Domain\Content\CustomPageEmbeddedContent;
use App\Domain\Content\ExhibitionChronology;
use App\Domain\Content\GalleryHeroPresentationResolver;
use App\Domain\Content\GalleryTemplate;
use App\Domain\Content\JournalMediaRenderer;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SafeRichTextRenderer;
use App\Domain\Content\SitePreviewContext;
use App\Domain\Content\SiteSectionPathPolicy;
use App\Domain\Content\SiteSectionType;
use App\Domain\Media\PublicMedia;
use App\Models\BlogPost;
use App\Models\CustomPageSetting;
use App\Models\Exhibition;
use App\Models\JournalSetting;
use App\Models\MediaAsset;
use App\Models\PublicContentSetting;
use App\Models\Redirect;
use App\Models\SiteSection;
use App\Routing\SiteNodeRoute;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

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
            SiteSectionType::Gallery => $section->galleryTemplate() === GalleryTemplate::HeroArtworks
                ? view('pages.gallery.hero', app(GalleryHeroPresentationResolver::class)->presentation($section))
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

        $savedBlocks = $blocks;
        $editorDraftIndex = null;
        if ($mode === 'create' && $index === count($blocks) && is_array($block)
            && CustomPageSetting::isEditorComponentType($block['type'] ?? null)) {
            $blocks[] = $block;
            $editorDraftIndex = $index;
        } elseif ($mode === 'selected' && is_int($index) && $index >= 0
            && isset($blocks[$index]) && is_array($block)
            && CustomPageSetting::isEditorComponentType($block['type'] ?? null)
            && ($blocks[$index]['type'] ?? null) === ($block['type'] ?? null)
            && ($snapshot['type'] ?? null) === ($block['type'] ?? null)
            && ($snapshot['component_id'] ?? null) === ($blocks[$index]['id'] ?? null)) {
            $blocks[$index] = $block;
            $editorDraftIndex = $index;
        }

        if ($editorDraftIndex !== null) {
            $placement = $snapshot['placement'] ?? null;
            $areaId = $block['layout_area_id'] ?? null;
            try {
                if ($areaId !== null) {
                    $validArea = false;
                    foreach ($savedBlocks as $candidate) {
                        if (($candidate['type'] ?? null) === 'layout'
                            && in_array($areaId, array_column($candidate['areas'] ?? [], 'id'), true)) {
                            $validArea = true;
                            break;
                        }
                    }
                    if (! $validArea) {
                        throw ValidationException::withMessages(['layout_area_id' => 'The selected Layout Area no longer exists.']);
                    }
                }
                if (is_string($placement)) {
                    // Preserve the Stage's existing anchor/draft identity even
                    // when the pure ordering operation changes array positions.
                    foreach ($blocks as $originalIndex => &$candidate) {
                        $candidate['_root_index'] = $originalIndex;
                    }
                    unset($candidate);
                    $blocks = CustomPageEditorialService::placeRelativeToLayout($blocks, $editorDraftIndex, $placement);
                }
            } catch (ValidationException) {
                // A stale destination is not a request to preview at Full width.
                $blocks = $savedBlocks;
                $editorDraftIndex = null;
            }
        }

        return $this->renderCustomPage($page, $settings, $blocks, $editorDraftIndex);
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
            'embedded' => app(CustomPageEmbeddedContent::class)->presentations($blocks, $editorDraftBlockIndex, $settings),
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
