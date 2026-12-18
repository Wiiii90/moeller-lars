        <x-admin.table :hierarchy-sort="$reorderEnabled">
            <section class="custom-page-component-sequence admin-hierarchy" aria-label="Page component sequence">
            <div class="custom-page-component-sequence__header admin-hierarchy__header">
                <span class="admin-hierarchy__ordering-heading">Position</span>
                <span>Name</span>
                <span class="custom-page-component-sequence__component-heading">Component</span>
                <span class="custom-page-component-sequence__layout-heading">Placement</span>
                <span class="custom-page-component-sequence__content-heading">Content</span>
                <span class="custom-page-component-sequence__actions-heading admin-row-actions-heading">Actions</span>
                <label class="admin-hierarchy__selection admin-hierarchy__selection--trailing" aria-label="Select all visible components">
                    <input
                        type="checkbox"
                        wire:change="selectAllVisible($event.target.checked)"
                        x-data
                        x-effect="
                            const visible = $wire.components.map(row => row.target);
                            const selected = $wire.selectedComponentTargets;
                            const count = visible.filter(target => selected.includes(target)).length;
                            $el.checked = visible.length > 0 && count === visible.length;
                            $el.indeterminate = count > 0 && count < visible.length;
                            $el.disabled = visible.length === 0;
                            $el.setAttribute('aria-checked', $el.indeterminate ? 'mixed' : ($el.checked ? 'true' : 'false'));
                        "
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
                @php($layoutAreaOptions = $this->componentPlacementOptions())
                <div class="custom-page-component-sequence__rows admin-pages__root-rows"
                    @if ($reorderEnabled)
                        wire:sort="sortComponent"
                        wire:sort:config="hierarchySortConfig"
                        wire:sort:group="custom-components"
                        wire:sort:group-id="root"
                    @endif
                >
                    @foreach ($this->componentHierarchyItems() as $item)
                        @php($root = $item['row'])
                        <div class="custom-page-component admin-hierarchy__group"
                            wire:key="custom-component-root-{{ $root['component_id'] }}"
                            @if ($reorderEnabled)
                                data-hierarchy-sort-item
                                data-hierarchy-can-nest="{{ $root['type'] !== 'layout' ? 'true' : 'false' }}"
                                wire:sort:item="{{ $root['component_id'] }}"
                            @endif>
                            @include('filament.pages.partials.custom-page-component-item', [
                                'row' => $root, 'reorderEnabled' => $reorderEnabled,
                                'componentTypeOptions' => $componentTypeOptions,
                                'layoutAreaOptions' => $layoutAreaOptions,
                                'isChild' => false,
                            ])

                            @if ($root['type'] === 'layout'
                                && ($item['children'] !== [] || $reorderEnabled))
                                <div class="admin-hierarchy__children custom-page-component__children">
                                    <div class="admin-hierarchy__children-rows custom-page-component__children-rows"
                                        aria-label="Components inside {{ $root['name'] }}"
                                        @if ($reorderEnabled)
                                            data-drop-target="true"
                                            wire:sort="sortComponent"
                                            wire:sort:config="hierarchySortConfig"
                                            wire:sort:group="custom-components"
                                            wire:sort:group-id="layout:{{ $root['layout_id'] }}"
                                        @endif>
                                        @foreach ($item['children'] as $child)
                                            <div wire:key="custom-component-child-{{ $child['component_id'] }}"
                                                @if ($reorderEnabled)
                                                    data-hierarchy-sort-item
                                                    data-hierarchy-can-nest="true"
                                                    wire:sort:item="{{ $child['component_id'] }}"
                                                @endif>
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
