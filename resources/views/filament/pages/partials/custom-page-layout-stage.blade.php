@php
    $stageItems = $stageItems ?? $this->stageLayoutItems();
    $stageAreaId = $stageAreaId ?? 'root';
    $stageDepth = $stageDepth ?? 0;
@endphp
@if ($stageDepth === 0)
    <div class="custom-page-layout-stage" aria-label="Page layout canvas">
@endif
<div class="custom-page-layout-stage__flow{{ $stageItems === [] ? ' custom-page-layout-stage__flow--empty' : '' }}"
    wire:key="custom-layout-group-{{ $stageAreaId }}"
    wire:sort="sortStageComponent"
    wire:sort:group="custom-layout-canvas"
    wire:sort:group-id="{{ $stageAreaId }}"
    wire:sort:config="canvasSortConfig">
    @foreach ($stageItems as $component)
        @php
            $type = (string) ($component['type'] ?? '');
            $componentId = (string) $component['id'];
            $isLayout = $type === 'layout';
            $retired = $type === \App\Models\CustomPageSetting::RETIRED_LEGAL_COMPONENT;
            $typeLabel = $retired ? __('Invalid component') : (\App\Filament\Support\ComponentEditorTypes::LABELS[$type] ?? 'Component');
            $name = $isLayout
                ? \App\Models\CustomPageSetting::layoutLabel($component, $this->settings()->components())
                : (trim((string) ($component['name'] ?? ''))
                    ?: ($type === 'text' && filled($component['title'] ?? null)
                        ? (string) $component['title']
                        : ($retired ? __('Legal Disclaimer') : 'Untitled')));
        @endphp
        <div class="custom-page-layout-stage__item"
            wire:key="custom-layout-component-{{ $componentId }}"
            wire:sort:item="{{ $componentId }}"
            data-layout-kind="{{ $type }}">
            @if ($isLayout)
                <section class="custom-page-layout-stage__layout">
                    <div class="custom-page-layout-stage__header">
                        <button class="admin-drag-handle" type="button" wire:sort:handle
                            aria-label="Move layout" title="Move layout">
                            ⋮⋮
                        </button>
                        <span class="custom-page-layout-stage__identity">
                            <span class="custom-page-layout-stage__name">{{ $name }}</span>
                            <span class="custom-page-layout-stage__type">({{ $typeLabel }})</span>
                        </span>
                    </div>
                    <div class="custom-page-layout-stage__cells custom-page-layout-stage__cells--columns-{{ $component['columns'] }} custom-page-layout-stage__cells--layout-{{ $component['column_layout'] ?? 'equal' }}"
                        @if (is_array($component['column_widths'] ?? null))
                            style="--stage-grid-tracks: {{ \App\Domain\Content\LayoutColumnWidths::cssTracks($component) }}"
                        @endif>
                        @foreach ($component['areas'] as $areaIndex => $area)
                            <div class="custom-page-layout-stage__cell">
                                <span class="custom-page-layout-stage__area-label">
                                    {{ ($component['layout_mode'] ?? 'rows') === 'columns' ? __('Column') : __('Area') }} {{ $areaIndex + 1 }}
                                </span>
                                @include('filament.pages.partials.custom-page-layout-stage', [
                                    'stageItems' => $area['blocks'] ?? [],
                                    'stageAreaId' => $area['id'],
                                    'stageDepth' => $stageDepth + 1,
                                ])
                            </div>
                        @endforeach
                    </div>
                </section>
            @else
                <div class="custom-page-layout-stage__component">
                    <button class="admin-drag-handle" type="button"
                        @if (! $retired) wire:sort:handle @endif @disabled($retired)
                        aria-label="Move {{ $name }}" title="Move component">
                        ⋮⋮
                    </button>
                    <span class="custom-page-layout-stage__identity">
                        <span class="custom-page-layout-stage__name">{{ $name }}</span>
                        <span class="custom-page-layout-stage__type">({{ $typeLabel }})</span>
                    </span>
                </div>
            @endif
        </div>
    @endforeach
</div>
@if ($stageDepth === 0)
    </div>
@endif
