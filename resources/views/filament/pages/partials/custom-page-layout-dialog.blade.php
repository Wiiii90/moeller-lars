<div class="custom-page-layout-dialog" aria-label="Custom Page layout editor">
    @include('filament.pages.partials.custom-page-layout-stage')
    @if ($this->stageSelectedLayoutId !== null)
        <div class="custom-page-layout-stage__inspector fi-fixed-positioning-context"
            wire:key="layout-dialog-inspector-{{ $this->stageSelectedLayoutId }}"
            aria-label="Selected Layout controls">
            {{ $this->customStageLayoutForm }}
        </div>
    @endif
</div>
