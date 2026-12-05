<div class="admin-auth-back">
    <x-filament::icon-button
        tag="a"
        :href="route('home')"
        :icon="\App\Filament\Support\AdminIcon::OpenPublic->value"
        :label="__('View Site')"
        :tooltip="__('View Site')"
        color="gray"
    />
</div>
