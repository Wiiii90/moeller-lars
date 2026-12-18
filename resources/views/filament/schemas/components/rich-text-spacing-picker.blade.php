<div
    x-ref="richSpacingPanel"
    class="admin-rich-text-popover"
    popover="manual"
    wire:ignore.self
    x-on:change.stop
    x-on:click.outside="closeRichPanel('spacing')"
    x-on:keydown.escape.stop.prevent="closeRichPanel('spacing')"
    role="group"
    tabindex="-1"
    aria-label="{{ __('Line spacing') }}"
>
    @include('filament.schemas.components.rich-text-popover-header', [
        'title' => __('Line spacing'),
        'closeAction' => "closeRichPanel('spacing')",
    ])
    <div class="admin-rich-text-popover__form">
        <x-admin.inline-select x-model="spacingValue" class="admin-form-control"
            aria-label="{{ __('Line spacing') }}" x-on:change="applySpacing()">
            @foreach (\App\Domain\Content\ArtistTextSpacing::OPTIONS as $spacing)
                <option value="{{ $spacing }}">{{ str_replace('.', ',', $spacing) }}</option>
            @endforeach
        </x-admin.inline-select>
    </div>
</div>
