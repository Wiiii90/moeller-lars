<?php

namespace App\Http\Controllers;

use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\CanonicalUrl;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionType;
use App\Models\Artwork;
use App\Models\BlogPost;
use App\Models\SiteSection;
use App\Routing\SiteNodeRoute;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Response;

final class PublicSeoController extends Controller
{
    public function __construct(
        private readonly CanonicalUrl $canonical,
        private readonly SiteNodeRoute $siteNodeRoute,
    ) {}

    public function sitemap(): Response
    {
        if (SiteSection::query()->where('is_home', true)->where('public_site_gate', true)->exists()) {
            return $this->sitemapResponse([$this->canonical->forPath('/')]);
        }

        /** @var Collection<int, SiteSection> $sections */
        $sections = SiteSection::query()
            ->where('state', 'published')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $urls = $sections
            ->map(fn (SiteSection $section): ?string => $this->siteNodeRoute->path($section))
            ->filter(fn (?string $path): bool => $path !== null)
            ->map(fn (string $path): string => $this->canonical->forPath($path))
            ->values()
            ->all();

        /** @var Collection<int, Artwork> $artworks */
        $artworks = Artwork::query()
            ->where('state', 'published')
            ->whereHas('category.siteSection', static fn (Builder $query): Builder => $query->where('state', 'published'))
            ->get(['slug']);

        foreach ($artworks as $artwork) {
            $urls[] = $this->canonical->forPath('/artworks/'.$artwork->getAttribute('slug'));
        }

        /** @var Collection<int, SiteSection> $blogJournals */
        $blogJournals = $sections
            ->where('type', SiteSectionType::Journal->value)
            ->where('template', JournalTemplate::Blog->value)
            ->values();

        foreach ($blogJournals as $journal) {
            /** @var Collection<int, BlogPost> $posts */
            $posts = BlogEditorialService::publicQuery()
                ->where('site_section_id', $journal->getKey())
                ->orderBy('position')
                ->orderBy('id')
                ->get(['id']);
            foreach ($posts as $post) {
                $path = $journal->isHome()
                    ? route('home.journal.show', ['slug' => $post->getKey()], absolute: false)
                    : route('journal.show', ['section' => $journal->getAttribute('slug'), 'slug' => $post->getKey()], absolute: false);
                $urls[] = $this->canonical->forPath($path);
            }
        }

        return $this->sitemapResponse(array_values(array_unique($urls)));
    }

    public function robots(): Response
    {
        $body = implode("\n", [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin',
            'Disallow: /preview',
            '',
            // Documented model-training / dataset crawlers only; preserve search bots.
            'User-agent: GPTBot',
            'Disallow: /',
            '',
            'User-agent: Google-Extended',
            'Disallow: /',
            '',
            'User-agent: ClaudeBot',
            'Disallow: /',
            '',
            'User-agent: CCBot',
            'Disallow: /',
            '',
            'Sitemap: '.$this->canonical->forPath('/sitemap.xml'),
            '',
        ]);

        return response($body)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function tdmReservation(): Response
    {
        return response('[{"location":"/","tdm-reservation":1}]'."\n")
            ->header('Content-Type', 'application/json; charset=UTF-8');
    }

    /** @param list<string> $urls */
    private function sitemapResponse(array $urls): Response
    {
        return response()
            ->view('pages.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
