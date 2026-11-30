        <x-admin.table>
            <section class="custom-page-component-sequence admin-hierarchy" aria-label="Page component sequence">
            <div class="custom-page-component-sequence__header admin-hierarchy__header">
                <span class="admin-hierarchy__ordering-heading">Position</span>
                <span>Name</span>
                <span>Component</span>
                <span class="custom-page-component-sequence__layout-heading">Layout Area</span>
                <span>Content</span>
                <span class="custom-page-component-sequence__actions-heading admin-row-actions-heading">Actions</span>
                <label class="admin-hierarchy__selection admin-hierarchy__selection--trailing" aria-label="Select all visible components">
                    <input
                        type="checkbox"
                        wire:change="selectAllVisible($event.target.checked)"
                        x-data
                        x-bind:checked="$wire.selectedComponentTargets.length === {{ $visibleSelectableCount }} && {{ $visibleSelectableCount }} > 0"
                        x-effect="$el.indeterminate = ($wire.selectedComponentTargets.length > 0) && ($wire.selectedComponentTargets.length < {{ $visibleSelectableCount }})"
                    >
                </label>
            </div>

            @if ($components === [] && $unfilteredComponentCount === 0)
                <x-admin.empty-state title="Empty" :minimal="true" />
            @elseif ($components === [])
                <x-admin.empty-state title="No matches" :minimal="true">
                    <x-slot:actions>
                        <x-admin.clear-filters label="Clear filters" wire:click="resetComponentFilters" />
                    </x-slot:actions>
                </x-admin.empty-state>
            @else
                @php($layoutAreaOptions = $this->layoutAreaOptions())
                <div class="custom-page-component-sequence__rows admin-pages__root-rows"
                    @if ($reorderEnabled)
                        wire:sort="sortComponent"
                        wire:sort:group="custom-components"
                        wire:sort:group-id="root"
                    @endif
                >
                    @foreach ($this->componentHierarchyItems() as $item)
                        @php($root = $item['row'])
                        <div class="custom-page-component admin-hierarchy__group"
                            wire:key="custom-component-root-{{ $root['target'] }}"
                            @if ($reorderEnabled) wire:sort:item="{{ $root['target'] }}" @endif>
                            @include('filament.pages.partials.custom-page-component-item', [
                                'row' => $root, 'reorderEnabled' => $reorderEnabled,
                                'componentTypeOptions' => $componentTypeOptions,
                                'layoutAreaOptions' => $layoutAreaOptions,
                                'isChild' => false,
                            ])

                            @if ($root['type'] === 'layout'
                                && ($item['children'] !== [] || $reorderEnabled))
                                <div class="admin-hierarchy__children custom-page-component__children{{ $item['children'] === [] && $reorderEnabled ? ' custom-page-component__children-empty' : '' }}">
                                    <div class="admin-hierarchy__children-rows custom-page-component__children-rows{{ $item['children'] === [] && $reorderEnabled ? ' custom-page-component__empty-child-rows' : '' }}"
                                        aria-label="Components inside {{ $root['name'] }}"
                                        @if ($reorderEnabled)
                                            data-drop-target="true"
                                            wire:sort="sortComponent"
                                            @if ($item['children'] === [])
                                                wire:sort:config="{ emptyInsertThreshold: 0 }"
                                            @endif
                                            wire:sort:group="custom-components"
                                            wire:sort:group-id="layout:{{ $root['layout_id'] }}"
                                        @endif>
                                        @foreach ($item['children'] as $child)
                                            <div wire:key="custom-component-child-{{ $child['target'] }}"
                                                @if ($reorderEnabled) wire:sort:item="{{ $child['target'] }}" @endif>
                                                @include('filament.pages.partials.custom-page-component-item', [
                                                    'row' => $child, 'reorderEnabled' => $reorderEnabled,
                                                    'componentTypeOptions' => $componentTypeOptions,
                                                    'layoutAreaOptions' => $layoutAreaOptions,
                                                    'isChild' => true,
                                                ])
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
            </section>
        </x-admin.table>
