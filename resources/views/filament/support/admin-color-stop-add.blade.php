<div class="admin-color-stop-add"
    x-data="{ saving: false }"
>
    <button type="button" class="admin-icon-action"
        x-bind:disabled="saving || ! $wire.$get(@js('data.'.$surface.'_enabled')) || ! $wire.$get(@js('data.'.$surface.'_new_stop_color')) || $wire.$get(@js('data.'.$surface.'_new_stop_position')) == null || $wire.$get(@js('data.'.$surface.'_new_stop_position')) === '' || Object.keys($wire.$get(@js('data.'.$surface.'_gradient_stops')) ?? {}).length >= {{ \App\Domain\Content\PublicAppearance::MAX_STOPS }}"
        x-on:click="saving = true; try { await $wire.addAppearanceStop(@js($surface)) } finally { saving = false }"
        aria-label="Add color" title="Add color">
        <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Add->mini()" aria-hidden="true" />
    </button>
</div>
