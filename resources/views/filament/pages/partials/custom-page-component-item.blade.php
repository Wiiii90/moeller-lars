@include('filament.pages.partials.custom-page-component-row', [
    'row' => $row,
    'reorderEnabled' => $reorderEnabled,
    'componentTypeOptions' => $componentTypeOptions,
    'layoutAreaOptions' => $layoutAreaOptions,
    'isChild' => $isChild,
])

@if ($row['module_id'] !== null)
    <div class="custom-page-component__embedded-children" role="group"
        aria-label="{{ $row['type_label'] }} contents">
        <div class="custom-page-component__module-actions admin-toolbar">
            @if ($row['type'] !== 'hero_artworks')
                <button type="button" class="admin-action"
                    wire:click="mountAction('addModuleEntry', { moduleId: {{ $row['module_id'] }} })">
                    Add {{ $row['type'] === 'gallery' ? 'Artwork' : ($row['type'] === 'blog' ? 'Post' : 'Exhibition') }}
                </button>
            @endif
            <button type="button" class="admin-action"
                wire:click="mountAction('moduleSettings', { moduleId: {{ $row['module_id'] }} })">
                Settings
            </button>
        </div>
        @foreach ($row['embedded_children'] as $child)
            <div class="custom-page-component__embedded-child"
                wire:key="embedded-content-{{ $row['module_id'] }}-{{ $child['id'] }}">
                <span class="custom-page-component__embedded-child-title" title="{{ $child['title'] }}">{{ $child['title'] }}</span>
                <span class="custom-page-component__embedded-child-type">{{ $child['kind'] }}</span>
                @if ($child['state'] !== '')
                    <span class="custom-page-component__embedded-child-state">{{ $child['state'] }}</span>
                @endif
                @if ($child['record_id'] !== null && $row['type'] !== 'hero_artworks')
                    <div class="custom-page-component__module-actions admin-toolbar">
                        <button type="button" class="admin-action" title="Move up"
                            @disabled($loop->first)
                            wire:click="moveModuleEntry({{ $row['module_id'] }}, {{ $child['record_id'] }}, 'up')">↑</button>
                        <button type="button" class="admin-action" title="Move down"
                            @disabled($loop->last)
                            wire:click="moveModuleEntry({{ $row['module_id'] }}, {{ $child['record_id'] }}, 'down')">↓</button>
                        <button type="button" class="admin-action"
                            wire:click="mountAction('editModuleEntry', { moduleId: {{ $row['module_id'] }}, entryId: {{ $child['record_id'] }} })">Edit</button>
                        <button type="button" class="admin-action"
                            wire:click="toggleModuleEntry({{ $row['module_id'] }}, {{ $child['record_id'] }})">
                            {{ $child['state'] === 'Published' ? 'Unpublish' : 'Publish' }}
                        </button>
                        <button type="button" class="admin-action admin-action--danger"
                            wire:click="mountAction('deleteModuleEntry', { moduleId: {{ $row['module_id'] }}, entryId: {{ $child['record_id'] }} })">Delete</button>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endif
