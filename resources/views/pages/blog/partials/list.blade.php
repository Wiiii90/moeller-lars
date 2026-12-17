    @php
        $preview = app(\App\Domain\Content\SitePreviewContext::class);
        $blogTimeZone = \App\Domain\Content\RegionalFormats::publicTimeZone();
    @endphp
    <section class="blog-page" data-layout-flow="stream" aria-label="Blog posts">
        @foreach ($posts as $post)
            @php
                $entrySection = ($embeddedListing ?? false) ? ($post->siteSection ?? $section) : $section;
                $postUrl = $preview->url(
                    $entrySection->isHome()
                        ? route('home.journal.show', ['slug' => $post->getKey()])
                        : route('journal.show', ['section' => $entrySection->slug, 'slug' => $post->getKey()])
                );
                $cover = $post->mediaUsages->firstWhere('role', \App\Models\JournalEntryMedia::ROLE_COVER);
                $hasCover = $cover instanceof \App\Models\JournalEntryMedia;
                $postDate = $post->publicationDate()?->copy()->setTimezone($blogTimeZone);
                $excerpt = $post->excerpt_enabled ? trim((string) ($post->excerpt ?? '')) : '';
                $excerptFallback = $excerpt === '';
                if ($excerptFallback && $post->text_enabled) {
                    $excerpt = \Illuminate\Support\Str::limit(
                        \App\Domain\Content\RichTextDocument::plainText((string) ($post->body ?? '')), 220,
                    );
                }
            @endphp
            <article class="blog-entry @if ($hasCover) blog-entry--illustrated @else blog-entry--text-only @endif" data-layout-flow="unit" {!! \App\Domain\Content\VideoPlaybackPolicy::attributes(\App\Domain\Content\VideoPlaybackPolicy::forEntry($post)) !!}>
                <div class="blog-entry__body">
                    @if ($hasCover)
                        <x-blog-cover :post="$post" :cover="$cover" :journal-media="$journalMedia" :post-url="$postUrl" :priority="$loop->first" />
                    @endif
                    <header class="blog-entry__header">
                        @if ($postDate instanceof \DateTimeInterface)
                            <time class="blog-entry__date" datetime="{{ $postDate->format('Y-m-d') }}">{{ \App\Domain\Content\RegionalFormats::publicDate($postDate) }}</time>
                        @endif
                        <h2 class="blog-entry__title"><a href="{{ $postUrl }}">{{ $post->title }}</a></h2>
                    </header>
                    @if ($excerpt !== '')
                        <div class="blog-entry__excerpt {{ $excerptFallback ? '' : 'rich-text' }}">{!! $excerptFallback ? e($excerpt) : $richText->render($excerpt) !!}</div>
                    @endif
                    <a class="blog-entry__read-more" href="{{ $postUrl }}">Read more <x-public-icon name="arrow-right" /></a>
                </div>
            </article>
        @endforeach
    </section>
