@include('filament.pages.partials.custom-page-component-row', [
    'row' => $row,
    'reorderEnabled' => $reorderEnabled,
    'componentTypeOptions' => $componentTypeOptions,
    'layoutAreaOptions' => $layoutAreaOptions,
    'isChild' => $isChild,
])

@if ($row['embedded_children'] !== [])
    <div class="custom-page-component__embedded-children" role="group"
        aria-label="{{ $row['type_label'] }} contents">
        @foreach ($row['embedded_children'] as $child)
            <div class="custom-page-component__embedded-child"
                wire:key="embedded-content-{{ $row['index'] }}-{{ $child['id'] }}">
                <span class="custom-page-component__embedded-child-title" title="{{ $child['title'] }}">{{ $child['title'] }}</span>
                <span class="custom-page-component__embedded-child-type">{{ $child['kind'] }}</span>
                @if ($child['state'] !== '')
                    <span class="custom-page-component__embedded-child-state">{{ $child['state'] }}</span>
                @endif
            </div>
        @endforeach
    </div>
@endif
