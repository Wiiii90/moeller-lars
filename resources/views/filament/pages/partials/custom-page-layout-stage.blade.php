@php
    $stageItems = $stageItems ?? $this->stageLayoutItems();
    $stageAreaId = $stageAreaId ?? 'root';
    $stageDepth = $stageDepth ?? 0;
@endphp
@if ($stageDepth === 0)
    <div class="custom-page-layout-stage admin-visual-stage__field-scroll" aria-label="Page layout canvas">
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
            $index = (int) ($component['_root_index'] ?? -1);
            $target = $index.':'.$type;
            $isLayout = $type === 'layout';
            $selected = $this->stageLayoutFocusedTarget === $target;
            $typeLabel = \App\Filament\Support\ComponentEditorTypes::LABELS[$type] ?? 'Component';
            $name = $isLayout
                ? \App\Models\CustomPageSetting::layoutLabel($component, $this->settings()->components())
                : (trim((string) ($component['name'] ?? ''))
                    ?: ($type === 'text' && filled($component['title'] ?? null)
                        ? (string) $component['title']
                        : 'Untitled'));
            $published = \App\Models\CustomPageSetting::componentPublished($component);
            $canDelete = \App\Models\CustomPageSetting::canDeleteComponent(
                $component, $this->settings()->components(),
            );
        @endphp
        <div class="custom-page-layout-stage__item{{ $selected ? ' is-selected' : '' }}"
            wire:key="custom-layout-component-{{ $index }}-{{ $type }}"
            wire:sort:item="{{ $target }}"
            data-layout-kind="{{ $type }}">
            @if ($isLayout)
                <section class="custom-page-layout-stage__layout">
                    <div class="custom-page-layout-stage__header">
                        <button class="admin-drag-handle" type="button" wire:sort:handle
                            aria-label="Move layout" title="Move layout">
                            ⋮⋮
                        </button>
                        <button class="custom-page-layout-stage__identity" type="button"
                            wire:click="focusStageComponent({{ $index }}, 'layout')"
                            aria-pressed="{{ $selected ? 'true' : 'false' }}">
                            <span class="custom-page-layout-stage__name">{{ $name }}</span>
                            <span class="custom-page-layout-stage__type">({{ $typeLabel }})</span>
                        </button>
                        @include('filament.pages.partials.custom-page-layout-item-actions')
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
                    <button class="admin-drag-handle" type="button" wire:sort:handle
                        aria-label="Move {{ $name }}" title="Move component">
                        ⋮⋮
                    </button>
                    <button class="custom-page-layout-stage__identity" type="button"
                        wire:click="focusStageComponent({{ $index }}, '{{ $type }}')"
                        aria-pressed="{{ $selected ? 'true' : 'false' }}">
                        <span class="custom-page-layout-stage__name">{{ $name }}</span>
                        <span class="custom-page-layout-stage__type">({{ $typeLabel }})</span>
                    </button>
                    @include('filament.pages.partials.custom-page-layout-item-actions')
                </div>
            @endif
        </div>
    @endforeach
</div>
@if ($stageDepth === 0)
    </div>
@endif
