@props(['hierarchySort' => false])

<div {{ $attributes->class(['admin-table']) }}
    @if ($hierarchySort)
        x-data="{
            hierarchySortConfig: {
                animation: 0,
                direction: 'vertical',
                emptyInsertThreshold: 0,
                draggable: '>[data-hierarchy-sort-item]',
                handle: '[data-hierarchy-drag-handle]',
                filter(event, item) {
                    return event.target.closest('[data-hierarchy-sort-item]') !== item;
                },
                onMove({ to, dragged, related, willInsertAfter }) {
                    if (to.hasAttribute('data-drop-target')) {
                        return dragged.dataset.hierarchyCanNest === 'true'
                            && !dragged.contains(to);
                    }
                    // Home remains the first root, and cannot be a parent.
                    return related?.dataset.hierarchyHome !== 'true' || willInsertAfter;
                },
            },
        }"
    @endif
>
    {{ $slot }}
</div>
