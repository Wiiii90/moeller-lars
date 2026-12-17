<div class="admin-option-panel__settings-header">
    <span class="admin-option-panel__heading">{{ __($title) }}</span>
    @if ($disclosure ?? true)
        @include('filament.support.admin-panel-disclosure')
    @endif
</div>
