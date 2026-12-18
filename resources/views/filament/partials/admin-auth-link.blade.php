<a @class(['admin-action', 'admin-auth-link', 'admin-action--with-icon' => $icon !== null]) href="{{ $url }}" title="">
    @if ($icon !== null)
        <x-filament::icon :icon="$icon" :size="\Filament\Support\Enums\IconSize::Small" class="admin-action__icon" />
    @endif
    <span class="admin-action__label">{{ $label }}</span>
</a>
