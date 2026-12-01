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
                onMove({ to, dragged, related, willInsertAfter, originalEvent }) {
                    const canNest = dragged.dataset.hierarchyCanNest === 'true';
                    if (to.hasAttribute('data-drop-target')) {
                        return canNest && !dragged.contains(to);
                    }
                    // A nested receiver owns the pointer while it is over
                    // that receiver. Its ancestor must not steal the ghost
                    // on a subsequent dragover of the same insertion opening.
                    const receiver = originalEvent?.target?.closest?.('[data-drop-target]');
                    if (canNest && receiver && to.contains(receiver) && !dragged.contains(receiver)) {
                        return false;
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
