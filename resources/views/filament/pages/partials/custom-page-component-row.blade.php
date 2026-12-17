@php
    $type = $row['type'];
    $index = $row['index'];
    $args = "{ componentIndex: {$index}, componentType: '{$type}' }";
    $label = $row['type_label'];
    $retired = $row['retired'];
@endphp
<div class="custom-page-component__header admin-hierarchy__row{{ ($isChild ?? false) ? ' is-child' : '' }}"
    data-component-index="{{ $index }}" data-component-type="{{ $type }}">
    <div class="admin-hierarchy__position-cell">
        <span class="admin-position" aria-label="Position {{ $row['position_label'] ?? $row['position'] }}">
            {{ $row['position_label'] ?? str_pad((string) $row['position'], 2, '0', STR_PAD_LEFT) }}
        </span>
    </div>
    <button class="admin-drag-handle custom-page-component__drag" type="button" data-hierarchy-drag-handle="true"
        @if ($reorderEnabled && ! $retired) wire:sort:handle @endif
        @disabled(! $reorderEnabled || $retired)
        aria-label="Drag {{ $label }}" title="Drag to reorder"
    >⋮⋮</button>
    @if ($row['workspace_url'] !== null)
        <a class="custom-page-component__name custom-page-component__name--link" href="{{ $row['workspace_url'] }}"
            title="Open {{ $row['name'] }} editor" wire:navigate>{{ $row['name'] }}</a>
    @else
        <div class="custom-page-component__name" title="{{ $row['name'] }}">{{ $row['name'] }}</div>
    @endif
    <div class="custom-page-component__type">
        @if ($retired)
            <span>{{ $label }}</span>
        @else
            <select class="admin-inline-select custom-page-component__type-select"
                aria-label="Component type"
                wire:change="mountAction('changeComponentType', { ...{{ $args }}, targetType: $event.target.value })">
                @foreach ($componentTypeOptions as $value => $typeLabel)
                    <option value="{{ $value }}" @selected($value === $type)>{{ $typeLabel }}</option>
                @endforeach
            </select>
        @endif
    </div>
    <div class="custom-page-component__layout">
        @if ($type !== 'layout' && ! $retired)
            <select class="admin-inline-select custom-page-component__layout-select"
                aria-label="Placement for {{ $label }}"
                wire:change="setTableComponentLayout({{ $index }}, '{{ $type }}', $event.target.value)"
                @disabled(count($layoutAreaOptions) === 1)>
                @foreach ($layoutAreaOptions as $areaId => $areaLabel)
                    <option value="{{ $areaId }}" @selected(($row['layout_area_id'] ?? 'root') === $areaId)>{{ $areaLabel }}</option>
                @endforeach
            </select>
        @endif
    </div>
    <div class="custom-page-component__content admin-hierarchy__content {{ in_array($type, ['contact', 'legal_disclaimer'], true) ? 'custom-page-component__content--two-lines' : '' }}">
        <strong>{{ $row['content']['primary'] }}</strong>
        @if ($row['content']['secondary'] !== '' || $row['content']['meta'] !== '')
            <span>{{ implode(', ', array_filter([$row['content']['secondary'], $row['content']['meta']], static fn (string $value): bool => $value !== '')) }}</span>
        @endif
    </div>
    <div class="admin-row-actions admin-row-actions--canonical admin-row-actions--stable admin-row-actions--move-state-delete custom-page-row-actions custom-page-component__actions admin-toolbar">
        <x-admin.row-action :action="\App\Filament\Support\AdminRowAction::MoveUp"
            wire:click="moveComponent({{ $index }}, '{{ $type }}', 'up')"
            :disabled="$retired || ! $reorderEnabled || ! $row['can_move_up']"
            aria-label="Move component up" />
        <x-admin.row-action :action="\App\Filament\Support\AdminRowAction::MoveDown"
            wire:click="moveComponent({{ $index }}, '{{ $type }}', 'down')"
            :disabled="$retired || ! $reorderEnabled || ! $row['can_move_down']"
            aria-label="Move component down" />
        <x-admin.row-action :action="\App\Filament\Support\AdminRowAction::Edit"
            wire:click="mountAction('editComponent', {{ $args }})"
            :disabled="! $row['editable']" />
        <x-admin.row-action
            :action="$row['published'] ? \App\Filament\Support\AdminRowAction::Unpublish : \App\Filament\Support\AdminRowAction::Publish"
            :disabled="$retired"
            wire:click="setComponentPublished({{ $index }}, '{{ $type }}', {{ $row['published'] ? 'false' : 'true' }})" />
        <x-admin.row-action :action="\App\Filament\Support\AdminRowAction::Delete"
            :disabled="! $row['can_delete']"
            wire:click="mountAction('deleteComponent', {{ $args }})" />
    </div>
    <label class="admin-hierarchy__selection admin-hierarchy__selection--trailing" aria-label="Select {{ $label }}">
        <input type="checkbox" value="{{ $row['target'] }}" wire:model.live="selectedComponentTargets" @disabled($retired)>
    </label>
</div>
