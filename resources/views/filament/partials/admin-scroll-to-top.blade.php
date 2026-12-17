@if (filament()->auth()->check() && ! request()->routeIs('filament.admin.auth.*'))
    <button
        type="button"
        class="admin-icon-action admin-scroll-to-top"
        data-admin-scroll-to-top
        aria-label="{{ __('Back to top') }}"
        title="{{ __('Back to top') }}"
        x-data="adminScrollToTop()"
        x-bind:hidden="!visible"
        x-bind:data-sidebar-open="$store.sidebar.isOpen"
        x-on:scroll.window.passive="sync()"
        x-on:resize.window.passive="sync()"
        x-on:pageshow.window="sync()"
        x-on:livewire:navigated.document="sync()"
        x-on:click="returnToTop()"
        x-cloak
        hidden
    >
        <x-filament::icon :icon="\App\Filament\Support\AdminIcon::MoveUp" aria-hidden="true" />
    </button>
@endif
