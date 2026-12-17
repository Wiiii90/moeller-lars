{{-- The single out-of-flow panel owner; the Storage Select remains a native Filament child schema. --}}
<div class="admin-rich-text-panel-layer">
    @include('filament.schemas.components.rich-text-link-picker')
    @include('filament.schemas.components.rich-text-social-picker')
    @if ($allowConstants ?? false)
        @include('filament.schemas.components.rich-text-constant-picker')
    @endif
    @include('filament.schemas.components.rich-text-color-picker')
    @include('filament.schemas.components.rich-text-spacing-picker')

    @if ($allowEmbeddedMedia)
        @include('filament.schemas.components.rich-text-image-caption-picker')
        <div
            x-ref="richImagePicker"
            data-rich-text-popover-key="{{ $getKey() }}"
            class="admin-rich-text-popover admin-rich-text-popover--storage"
            popover="manual"
            wire:ignore.self
            x-on:change.stop
            x-on:click.outside="closeRichPanel('image')"
            x-on:keydown.escape.capture.stop.prevent="closeRichPanel('image')"
            role="group"
            aria-label="{{ __('Image from Storage') }}"
        >
            @include('filament.schemas.components.rich-text-popover-header', [
                'title' => __('Image from Storage'),
                'closeAction' => "closeRichPanel('image')",
            ])
            {{ $getChildSchema()->getComponent(static fn ($component): bool => $component->getKey(isAbsolute: false) === 'media-picker') }}
        </div>
    @endif
</div>
