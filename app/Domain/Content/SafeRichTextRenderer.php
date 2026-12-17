<?php

namespace App\Domain\Content;

use App\Domain\Media\PublicMedia;
use App\Domain\Media\MediaTypePolicy;
use App\Filament\Support\RichTextEditorPlugin;
use App\Http\Middleware\SecurityHeaders;
use App\Models\MediaAsset;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListItem;
use League\CommonMark\Extension\CommonMark\Node\Inline\Emphasis;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\HtmlRenderer;
use League\CommonMark\Renderer\NodeRendererInterface;
use LogicException;
use Throwable;

final class SafeRichTextRenderer
{
    private readonly Environment $environment;

    /** @var array<string,true> */
    private array $activeConstants = [];

    public function __construct(
        private readonly SafeLinkPolicy $safeLinkPolicy,
        private readonly PublicMedia $publicMedia,
    ) {
        $this->environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
            'max_delimiters_per_line' => 1000,
            'renderer' => [
                'block_separator' => '',
                'inner_separator' => '',
            ],
        ]);
        $this->environment->addExtension(new CommonMarkCoreExtension);
        // Legacy Markdown's hard and soft breaks both represent a visible
        // line break. Do not emit pretty-print newlines that would become a
        // second visible break under the shared whitespace-preserving style.
        $this->environment->addRenderer(Newline::class, new class implements NodeRendererInterface
        {
            public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
            {
                Newline::assertInstanceOf($node);

                return '<br>';
            }
        }, 100);
        $this->environment->addRenderer(
            Image::class,
            new CanonicalMediaImageRenderer($this->publicMedia, $this->safeLinkPolicy),
            100,
        );
    }

    public function assertValid(
        string $source,
        bool $allowEmbeddedMedia = false,
        bool $requirePublicMedia = false,
    ): void {
        if (RichTextDocument::isVisual($source)) {
            $this->validateVisual($source, $allowEmbeddedMedia, $requirePublicMedia);
            $this->visualVideoAssets($source, $allowEmbeddedMedia, $requirePublicMedia);

            return;
        }
        $this->validate($this->parse($source), $source, $allowEmbeddedMedia, $requirePublicMedia);
    }

    public function render(string $source): HtmlString
    {
        if (RichTextDocument::isVisual($source)) {
            $imageMetadata = $this->validateVisual($source, allowEmbeddedMedia: true, requirePublicMedia: true);
            $videoAssets = $this->visualVideoAssets($source, allowEmbeddedMedia: true, requirePublicMedia: true);
            $imageIndex = 0;

            $html = RichContentRenderer::make($source)
                ->plugins([RichTextEditorPlugin::make(publicRendering: true)])
                ->linkProtocols(['http', 'https', 'mailto'])
                ->processNodesUsing(static function (object &$node) use ($imageMetadata, &$imageIndex): void {
                    // TipTap inserts a view-only trailing break so that the
                    // last authored hardBreak has a visible line after it.
                    // Ordinary HTML omits that final line box. Derive a
                    // display-only marker from the same structured document.
                    if (in_array($node->type ?? null, ['paragraph', 'heading'], true)) {
                        $children = $node->content ?? [];
                        $last = is_array($children) && $children !== [] ? $children[array_key_last($children)] : null;
                        if (($last->type ?? null) === 'hardBreak') {
                            $node->attrs ??= (object) [];
                            $node->attrs->artistTrailingBreak = true;
                        }
                    }

                    if (in_array($node->type ?? null, [ArtistInlineConstant::$name, ArtistBlockConstant::$name], true)) {
                        unset($node->content);
                        // A token may itself resolve to a link; don't nest it in another link.
                        if (is_array($node->marks ?? null)) {
                            $node->marks = array_values(array_filter(
                                $node->marks,
                                static fn (object $mark): bool => ($mark->type ?? null) !== 'link',
                            ));
                        }

                        return;
                    }

                    if (in_array($node->type ?? null, [ArtistSocialIcon::$name, ArtistVideo::$name], true)) {
                        // Editor atoms are not containers.
                        unset($node->content);
                        if (($node->type ?? null) === ArtistVideo::$name) {
                            unset($node->marks);
                        }

                        return;
                    }

                    if (($node->type ?? null) !== 'image') {
                        return;
                    }

                    $entry = $imageMetadata[$imageIndex++] ?? null;
                    if (! is_array($entry)
                        || (int) ($node->attrs->id ?? 0) !== $entry['media_asset_id']) {
                        throw UnsafeRichTextException::unsupportedSyntax();
                    }

                    // The public ALT is resolved from canonical Storage metadata
                    // and any validated override, never from an old editor URL.
                    $node->attrs->alt = $entry['alt'];
                })
                ->toHtml();

            $html = ArtistImageLayout::decorateHtml($html, $source, $imageMetadata);
            $html = $this->resolveVideos($html, $videoAssets);
            $html = $this->resolveConstants($html);

            return $this->withPublicTextColors($this->withPublicTextAlignment($html));
        }

        $document = $this->parse($source);
        $this->validate(
            $document,
            $source,
            allowEmbeddedMedia: true,
            requirePublicMedia: true,
        );

        if ($source === '') {
            return new HtmlString('');
        }

        return new HtmlString((new HtmlRenderer($this->environment))->renderDocument($document));
    }

    /** @param Collection<int, MediaAsset> $assets */
    private function resolveVideos(string $html, Collection $assets): string
    {
        if ($assets->isEmpty()) {
            return $html;
        }

        return preg_replace_callback(
            RichTextMediaReference::VIDEO_NODE_PATTERN,
            function (array $match) use ($assets): string {
                $id = RichTextMediaReference::videoIdFromAttributes($match['attributes']);
                if ($id === null) {
                    return $match[0];
                }

                $asset = $assets->get($id);
                if (! $asset instanceof MediaAsset) {
                    throw UnsafeRichTextException::unsupportedSyntax();
                }

                return view('components.rich-text-video', [
                    'url' => $this->publicMedia->originalUrlForAsset($asset),
                    'poster' => $this->publicMedia->posterUrlForAsset($asset),
                    'label' => $this->publicMedia->altTextForAsset($asset),
                ])->render();
            },
            $html,
        ) ?? $html;
    }

    /** @return Collection<int, MediaAsset> */
    private function visualVideoAssets(string $source, bool $allowEmbeddedMedia, bool $requirePublicMedia): Collection
    {
        $ids = RichTextMediaReference::videoIds($source);
        $authored = preg_match_all('~<[^<>]*\sdata-artist-video-id\s*=~i', $source);
        if ($authored !== count($ids) || (! $allowEmbeddedMedia && $ids !== [])) {
            throw UnsafeRichTextException::unsupportedSyntax();
        }

        if ($ids === []) {
            return collect();
        }

        $ids = array_values(array_unique($ids));
        $assets = MediaAsset::query()->whereIn('id', $ids)
            ->where('state', 'available')
            ->whereIn('mime_type', MediaTypePolicy::VIDEO_MIME_TYPES)
            ->with('variants')
            ->get()->keyBy(static fn (MediaAsset $asset): int => (int) $asset->getKey());
        if ($assets->count() !== count($ids)) {
            throw UnsafeRichTextException::unsupportedSyntax();
        }

        if ($requirePublicMedia) {
            foreach ($assets as $asset) {
                try {
                    $this->publicMedia->altTextForAsset($asset);
                } catch (LogicException) {
                    throw UnsafeRichTextException::unsupportedSyntax();
                }
            }
        }

        return $assets;
    }

    private function resolveConstants(string $html): string
    {
        if (! str_contains($html, 'data-artist-constant=')) {
            return $html;
        }

        $entries = array_replace(...array_values(PublicConstantReferences::groups()));

        return preg_replace_callback(
            '~<(span|div)\\b[^>]*\\sdata-artist-constant="([a-z0-9_-]{1,60})"[^>]*>[^<]*</\\1>~',
            function (array $match) use ($entries): string {
                $id = $match[2];
                $entry = $entries[$id] ?? null;
                if ($entry === null || isset($this->activeConstants[$id]) || count($this->activeConstants) >= 4
                    || ($entry['format'] === 'rich-text') !== ($match[1] === 'div')) {
                    return '';
                }

                $value = $entry['value'];
                if ($entry['format'] === 'rich-text') {
                    $this->activeConstants[$id] = true;
                    try {
                        return $this->render($value)->toHtml();
                    } finally {
                        unset($this->activeConstants[$id]);
                    }
                }
                if ($entry['format'] === 'link' && $this->safeLinkPolicy->isAllowed($value)) {
                    return '<a href="'.e($value).'">'.e($entry['label']).'</a>';
                }
                if ($entry['format'] === 'email' && $value !== '' && $this->safeLinkPolicy->isAllowed('mailto:'.$value)) {
                    return '<a href="'.e('mailto:'.$value).'">'.e($value).'</a>';
                }

                return e($value);
            },
            $html,
        ) ?? $html;
    }

    /** Project only the native block alignment onto a fixed, CSP-safe attribute. */
    private function withPublicTextAlignment(string $html): string
    {
        return preg_replace_callback('/<(?:p|h[1-6])\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', static function (array $match): string {
            $tag = $match[0];
            if (preg_match('/\sstyle="([^"]*)"/i', $tag, $style) !== 1
                || preg_match('/(?:^|;)\s*text-align\s*:\s*(start|left|center|end|right|justify)\s*(?:;|$)/i', html_entity_decode($style[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $alignment) !== 1) {
                return $tag;
            }

            return preg_replace('/\sstyle="[^"]*"/i', ' data-artist-text-align="'.strtolower($alignment[1]).'"', $tag, 1) ?? $tag;
        }, $html) ?? $html;
    }

    /**
     * Filament renders color marks with inline CSS variables, but Public CSP
     * forbids style attributes. Only verified hexadecimal values from the
     * already-sanitized editor HTML may become nonce-authorized color rules.
     */
    private function withPublicTextColors(string $html): HtmlString
    {
        $nonce = request()->attributes->get(SecurityHeaders::STYLE_NONCE_ATTRIBUTE);
        if (! is_string($nonce) || $nonce === '') {
            return new HtmlString($html);
        }

        $colors = [];
        $html = preg_replace_callback(
            '/<span\\b(?=[^>]*\\bclass="[^"]*\\bcolor\\b[^"]*")(?=[^>]*\\bdata-color="(#[0-9a-f]{6})")[^>]*>/i',
            static function (array $matches) use (&$colors): string {
                $color = strtolower($matches[1]);
                $colors[$color] = true;

                // Remove the unusable inline variable at the canonical output boundary.
                return preg_replace('/\\sstyle="[^"]*"/i', '', $matches[0]) ?? $matches[0];
            },
            $html,
        ) ?? $html;

        if ($colors === []) {
            return new HtmlString($html);
        }

        $rules = '';
        foreach (array_keys($colors) as $color) {
            $rules .= '.rich-text .color[data-color="'.$color.'" i]{color:'.$color.';}';
        }

        // Keep style elements in the existing public layout head stack, not
        // inside Rich Text: inserting a style as the first or last child would
        // change :first-child / :last-child paragraph spacing.
        view()->startPush('public-component-styles', '<style nonce="'.e($nonce).'">'.$rules.'</style>');

        return new HtmlString($html);
    }

    private function parse(string $source): Document
    {
        try {
            return (new MarkdownParser($this->environment))->parse($source);
        } catch (Throwable) {
            throw UnsafeRichTextException::unsupportedSyntax();
        }
    }

    private function validate(
        Document $document,
        string $source,
        bool $allowEmbeddedMedia,
        bool $requirePublicMedia,
    ): void {
        $parsedImageIds = [];
        $walker = $document->walker();

        while ($event = $walker->next()) {
            if (! $event->isEntering()) {
                continue;
            }

            $node = $event->getNode();
            if (! $node instanceof Document
                && ! $node instanceof Paragraph
                && ! $node instanceof Heading
                && ! $node instanceof BlockQuote
                && ! $node instanceof ListBlock
                && ! $node instanceof ListItem
                && ! $node instanceof Text
                && ! $node instanceof Newline
                && ! $node instanceof Emphasis
                && ! $node instanceof Strong
                && ! $node instanceof Link
                && ! $node instanceof Image) {
                throw UnsafeRichTextException::unsupportedSyntax();
            }

            if ($node instanceof Link && ! $this->safeLinkPolicy->isAllowed($node->getUrl())) {
                throw UnsafeRichTextException::unsafeLink();
            }

            if ($node instanceof Image) {
                if (! $allowEmbeddedMedia) {
                    throw UnsafeRichTextException::unsupportedSyntax();
                }

                $url = $node->getUrl();
                $mediaAssetId = RichTextMediaReference::idFromUrl($url);
                if ($mediaAssetId !== null) {
                    $parsedImageIds[] = $mediaAssetId;

                    continue;
                }

                if (! $this->safeLinkPolicy->isAllowedExternalImageUrl($url)) {
                    throw UnsafeRichTextException::unsupportedSyntax();
                }
            }
        }

        $references = RichTextMediaReference::references($source);
        $sourceImageIds = array_map(
            static fn (array $reference): int => $reference['media_asset_id'],
            $references,
        );
        if ($parsedImageIds !== $sourceImageIds) {
            throw UnsafeRichTextException::unsupportedSyntax();
        }

        foreach ($references as $reference) {
            $override = $reference['alt_text_override'];
            if ($override !== null && (trim($override) === '' || mb_strlen($override) > 500)) {
                throw UnsafeRichTextException::unsupportedSyntax();
            }
        }

        $uniqueIds = array_values(array_unique($sourceImageIds));
        if ($uniqueIds === []) {
            return;
        }

        $assets = $this->availableImageAssets($uniqueIds);

        if (! $requirePublicMedia) {
            return;
        }

        foreach ($references as $reference) {
            /** @var MediaAsset|null $asset */
            $asset = $assets->get($reference['media_asset_id']);
            if (! $asset instanceof MediaAsset) {
                throw UnsafeRichTextException::unsupportedSyntax();
            }

            try {
                $this->publicMedia->altTextForAsset($asset, $reference['alt_text_override']);
                $this->publicMedia->thumbnailVariantForAsset($asset);
            } catch (LogicException) {
                throw UnsafeRichTextException::unsupportedSyntax();
            }
        }
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, MediaAsset>
     */
    private function availableImageAssets(array $ids): Collection
    {
        $assets = MediaAsset::query()
            ->whereIn('id', $ids)
            ->where('state', 'available')
            ->where('mime_type', 'like', 'image/%')
            ->with('variants')
            ->get()
            ->keyBy(fn (MediaAsset $asset): int => (int) $asset->getKey());

        if ($assets->count() !== count($ids)) {
            throw UnsafeRichTextException::unsupportedSyntax();
        }

        return $assets;
    }

    /** @return list<array{media_asset_id: int, alt: string, width: int, height: int}> */
    private function validateVisual(string $source, bool $allowEmbeddedMedia, bool $requirePublicMedia): array
    {
        // Reject active and remote-embed payloads before TipTap's normal HTML
        // normalization. All public rendering additionally goes through its
        // server-side sanitized renderer, never raw stored HTML.
        if (preg_match('/<\\s*(?:script|iframe|object|embed|svg|form|style|meta|link|video|audio|source|track)\\b/i', $source)) {
            throw UnsafeRichTextException::unsupportedSyntax();
        }
        if (preg_match('/\\son[a-z]+\\s*=/i', $source)) {
            throw UnsafeRichTextException::unsupportedSyntax();
        }

        preg_match_all('/<img\\b[^>]*>/i', $source, $visualImageTags);
        $images = RichTextMediaReference::imageIds($source);
        if (! $allowEmbeddedMedia && $visualImageTags[0] !== []) {
            throw UnsafeRichTextException::unsupportedSyntax();
        }

        // Every visual-editor image must identify a canonical Storage asset.
        // A bare external <img> would bypass the asset's publication,
        // availability and ALT checks.
        $visualImageIds = [];
        foreach ($visualImageTags[0] as $imageTag) {
            if (preg_match('/\\bdata-id\\s*=\\s*(["\\\'])([1-9]\\d*)\\1/i', $imageTag, $idMatch) !== 1) {
                throw UnsafeRichTextException::unsupportedSyntax();
            }
            $visualImageIds[] = (int) $idMatch[2];
        }
        $resolvedImages = [];
        if ($images !== []) {
            $assets = $this->availableImageAssets($images);

            if ($requirePublicMedia) {
                // Resolve in document order: repeated references to one asset
                // may have different editorial ALT overrides.
                foreach ($visualImageTags[0] as $index => $imageTag) {
                    $asset = $assets->get($visualImageIds[$index]);
                    if (! $asset instanceof MediaAsset) {
                        throw UnsafeRichTextException::unsupportedSyntax();
                    }

                    $override = null;
                    if (preg_match('/\\balt\\s*=\\s*(["\\\'])(.*?)\\1/i', $imageTag, $altMatch) === 1) {
                        $value = trim(html_entity_decode($altMatch[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        $override = $value !== '' ? $value : null;
                        if ($override !== null && mb_strlen($override) > 500) {
                            throw UnsafeRichTextException::unsupportedSyntax();
                        }
                    }

                    try {
                        $alt = $this->publicMedia->altTextForAsset($asset, $override);
                        $variant = $this->publicMedia->thumbnailVariantForAsset($asset);
                    } catch (LogicException) {
                        throw UnsafeRichTextException::unsupportedSyntax();
                    }

                    $resolvedImages[] = [
                        'media_asset_id' => (int) $asset->getKey(),
                        'alt' => $alt,
                        'width' => (int) $variant->getAttribute('width'),
                        'height' => (int) $variant->getAttribute('height'),
                    ];
                }
            }
        }

        // Validate any external links and images in addition to canonical IDs.
        if (preg_match_all('/\\b(?:href|src)\\s*=\\s*([\"\\\'])(.*?)\\1/i', $source, $attributes, PREG_SET_ORDER)) {
            foreach ($attributes as $attribute) {
                $url = html_entity_decode($attribute[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($url !== '' && ! $this->safeLinkPolicy->isAllowed($url)) {
                    throw UnsafeRichTextException::unsafeLink();
                }
            }
        }

        return $resolvedImages;
    }
}
