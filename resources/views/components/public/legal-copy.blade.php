@props(['text'])

<div class="custom-page__legal-text rich-text">{!! app(\App\Domain\Content\SafeRichTextRenderer::class)->render($text) !!}</div>
