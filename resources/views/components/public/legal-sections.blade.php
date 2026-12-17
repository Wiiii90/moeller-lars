@props(['sections'])

<div class="custom-page__legal-sections" data-layout-flow="stream">
    @foreach ($sections as $section)
        <details data-layout-flow="unit" id="legal-{{ $section['slug'] }}" class="custom-page__legal-section">
            <summary><span>{{ $section['label'] }}</span></summary>
            <x-public.legal-copy :text="$section['text']" />
        </details>
    @endforeach
</div>
