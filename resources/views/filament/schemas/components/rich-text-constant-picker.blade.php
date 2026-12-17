<div x-ref="richConstantPanel" class="admin-rich-text-popover" popover="manual" wire:ignore.self
    x-on:click.outside="closeRichPanel('constant')" x-on:keydown.escape.stop.prevent="closeRichPanel('constant')"
    role="group" aria-label="{{ __('Insert constant') }}">
    @include('filament.schemas.components.rich-text-popover-header', [
        'title' => __('Insert constant'),
        'leadingIcon' => 'heroicon-o-variable',
        'closeAction' => "closeRichPanel('constant')",
    ])
    <div class="admin-rich-text-popover__form">
        {{ $getChildSchema()->getComponent(static fn ($component): bool => $component->getKey(isAbsolute: false) === 'constant-picker') }}
    </div>
</div>
