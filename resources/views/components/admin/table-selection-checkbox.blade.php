@props(['selectionProperty', 'selectionIds', 'selectionAction', 'selectionArguments'])

<input type="checkbox"
    {{ $attributes }}
    wire:key="table-selection-{{ sha1($selectionProperty.$selectionAction.json_encode($selectionIds, JSON_THROW_ON_ERROR)) }}"
    wire:ignore.self
    aria-checked="false"
    @disabled($selectionIds === [])
    x-data="{ visible: @js($selectionIds), property: @js($selectionProperty) }"
    x-on:click.prevent="window.queueTableSelection($el, $wire, @js($selectionAction), @js($selectionArguments))"
    x-effect="
        const selected = $wire[property].map(Number)
        const checked = visible.filter(id => selected.includes(id)).length
        $el.checked = visible.length > 0 && checked === visible.length
        $el.indeterminate = checked > 0 && checked < visible.length
        $el.setAttribute('aria-checked', $el.indeterminate ? 'mixed' : String($el.checked))
    ">
