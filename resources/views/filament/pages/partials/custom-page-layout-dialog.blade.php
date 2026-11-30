<div class="custom-page-layout-dialog" aria-label="Custom Page layout editor"
    x-data="{
        canvasSortConfig: {
            // Moving a Layout into another Layout is forbidden by the document
            // model. Reject it before Sortable draws a misleading drop preview.
            onMove: ({ to, dragged }) =>
                to.getAttribute('wire:sort:group-id') === 'root'
                || dragged.getAttribute('data-layout-kind') !== 'layout',
            // Cross-Area placeholders must not animate the grid underneath the
            // cursor. The real drop position remains native Sortable's owner.
            animation: 0,
            emptyInsertThreshold: 0,
        },
    }">
    @include('filament.pages.partials.custom-page-layout-stage')
    @if ($this->stageSelectedLayoutId !== null)
        <div class="custom-page-layout-stage__inspector fi-fixed-positioning-context"
            wire:key="layout-dialog-inspector-{{ $this->stageSelectedLayoutId }}"
            aria-label="Selected Layout controls">
            {{ $this->customStageLayoutForm }}
        </div>
    @endif
</div>
