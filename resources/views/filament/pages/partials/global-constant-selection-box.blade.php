{{-- Alpine owns the input properties for every scope. Keep the morph from
     reverting those derived properties when a different row changes. --}}
<input type="checkbox"
    aria-label="{{ $selectionLabel }}"
    wire:key="constant-selection-{{ sha1($selectionAction.$selectionLabel.json_encode([$selectionGroups, $selectionArguments ?? []], JSON_THROW_ON_ERROR)) }}"
    wire:ignore.self
    aria-checked="false"
    @disabled($selectionGroups === [])
    x-data="{ visible: @js($selectionGroups) }"
    x-on:click.prevent="
        @if ($revealSelectionGroups ?? false) revealGroups(Object.keys(visible)); @endif
        window.queueConstantSelection($el, $wire, @js($selectionAction), @js($selectionArguments ?? []))
    "
    x-effect="
        const selected = $wire.selectedConstantRows
        const groups = Object.entries(visible)
        const total = groups.reduce((count, [, ids]) => count + ids.length, 0)
        const checked = groups.reduce((count, [group, ids]) => count + ids.filter(id => (selected[group] ?? []).includes(id)).length, 0)
        $el.checked = total > 0 && checked === total
        $el.indeterminate = checked > 0 && checked < total
        $el.setAttribute('aria-checked', $el.indeterminate ? 'mixed' : String($el.checked))
    ">
