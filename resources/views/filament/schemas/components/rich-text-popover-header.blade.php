{{-- One actual Admin header-action control family for the editor popovers. --}}
<div class="admin-rich-text-popover__header">
    <span class="admin-rich-text-popover__title">
        @if (isset($leadingIcon))
            <x-filament::icon :icon="$leadingIcon" class="admin-rich-text-popover__title-icon" aria-hidden="true" />
        @endif
        {{ $title }}
    </span>
    <div class="admin-rich-text-popover__header-actions">
        @if (($removeAction ?? null) === 'link')
            <x-filament::icon-button icon="heroicon-o-link-slash" size="sm" color="gray"
                class="admin-dialog__header-action" :label="__('Remove link')"
                x-show="linkIsExisting" x-on:mousedown.prevent x-on:click.stop="removeLink()" />
        @elseif (($removeAction ?? null) === 'color')
            <x-filament::icon-button icon="heroicon-o-no-symbol" size="sm" color="gray"
                class="admin-dialog__header-action" :label="__('Remove color')"
                x-on:click.stop="applyTextColor(true)" />
        @endif
        @if (isset($doneAction))
            <x-filament::icon-button icon="heroicon-o-check" size="sm" color="gray"
                class="admin-dialog__header-action" :label="__('Done')"
                x-on:mousedown.prevent x-on:click.stop="{{ $doneAction }}" />
        @endif
        <x-filament::icon-button icon="heroicon-o-x-mark" size="sm" color="gray"
            class="admin-dialog__header-action" :label="__('Close')"
            x-on:click.stop="{{ $closeAction }}" />
    </div>
</div>
