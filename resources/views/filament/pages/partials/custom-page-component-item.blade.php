@include('filament.pages.partials.custom-page-component-row', [
    'row' => $row,
    'reorderEnabled' => $reorderEnabled,
    'componentTypeOptions' => $componentTypeOptions,
    'layoutAreaOptions' => $layoutAreaOptions,
    'isChild' => $isChild,
])

@if ($row['embedded_children'] !== [])
    <div class="custom-page-component__embedded-children" role="group"
        aria-label="{{ $row['type_label'] }} page template">
        @foreach ($row['embedded_children'] as $child)
            <div class="custom-page-component__embedded-child"
                wire:key="embedded-page-{{ $row['index'] }}-{{ $child['id'] }}">
                <span class="custom-page-component__embedded-child-title">
                    {{ __('Source page') }}: {{ $child['title'] }}
                </span>
                @if ($child['workspace_url'])
                    <a class="admin-action" href="{{ $child['workspace_url'] }}">
                        {{ __('Open source editor') }}
                    </a>
                @endif
            </div>
        @endforeach
    </div>
@endif
