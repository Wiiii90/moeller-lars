@php
    $label = $section['navigation_label'] ?: $section['title'];
    $isChild = (int) $section['depth'] === 1;
    $isHome = $section['is_home'];
    $id = $section['id'];
    $commands = [
        'up' => ! $isHome && $section['can_reorder'] ? [
            'action' => \App\Filament\Support\AdminRowAction::MoveUp,
            'disabled' => ! $reorderEnabled || ! $section['can_move_up'],
            'attributes' => ['wire:click' => "moveSection({$id}, 'up')", 'aria-label' => "Move {$label} up"],
        ] : null,
        'down' => ! $isHome && $section['can_reorder'] ? [
            'action' => \App\Filament\Support\AdminRowAction::MoveDown,
            'disabled' => ! $reorderEnabled || ! $section['can_move_down'],
            'attributes' => ['wire:click' => "moveSection({$id}, 'down')", 'aria-label' => "Move {$label} down"],
        ] : null,
        'edit' => [
            'action' => \App\Filament\Support\AdminRowAction::Edit,
            'attributes' => ['wire:click' => "mountAction('editPage', { section: {$id} })"],
        ],
        'publication' => ! $isHome && $section['can_change_publication'] ? [
            'action' => $section['state'] === 'published' ? \App\Filament\Support\AdminRowAction::Unpublish : \App\Filament\Support\AdminRowAction::Publish,
            'attributes' => ['wire:click' => "toggleSectionState({$id})"],
        ] : null,
        'delete' => ! $isHome && $section['can_delete'] ? [
            'action' => \App\Filament\Support\AdminRowAction::Delete,
            'disabled' => ! $section['delete_available'],
            'attributes' => [
                'wire:click' => "mountAction('deletePage', { section: {$id} })",
                'title' => $section['delete_help'] ?? 'Delete page',
            ],
        ] : null,
    ];
@endphp

<div
    class="admin-hierarchy__row admin-pages__row {{ $isChild ? 'is-child' : '' }}"
    role="row"
    data-depth="{{ $section['depth'] }}"
    data-section-id="{{ $section['id'] }}"
    data-parent-id="{{ $section['parent_id'] ?? '' }}"
    data-has-children="{{ $section['has_children'] ? 'true' : 'false' }}"
>
    <div class="admin-pages__primary-grid" role="presentation">
        <div class="admin-hierarchy__position-cell" role="cell" data-cell="position">
            <span class="admin-position">{{ $section['position_label'] }}</span>
        </div>

        <div class="admin-pages__drag-cell" role="cell" data-cell="drag">
            @if ($section['can_reorder'])
                <button
                    class="admin-drag-handle"
                    type="button"
                    data-hierarchy-drag-handle="true"
                    @if ($reorderEnabled) wire:sort:handle @else disabled @endif
                    aria-label="Drag {{ $label }} to a new position"
                    title="Drag to reorder"
                >⋮⋮</button>
            @else
                <span class="admin-pages__drag-placeholder" aria-hidden="true"></span>
            @endif
        </div>

        <div class="admin-hierarchy__content admin-pages__page" role="cell" data-cell="page" title="{{ $label }}">
            @if ($section['workspace_url'])
                <a class="admin-pages__page-link" href="{{ $section['workspace_url'] }}" wire:navigate><strong>{{ $label }}</strong></a>
            @else
                <strong>{{ $label }}</strong>
            @endif
        </div>
    </div>

    <div class="admin-pages__type" role="cell" data-cell="page-type">
        @if ($section['can_convert'])
            <select
                class="admin-inline-select"
                aria-label="Page type for {{ $label }}"
                x-data
                x-on:change="$wire.convertSectionType({{ $section['id'] }}, $event.target.value).then(type => { $el.value = type })"
            >
                @foreach ($editableTypeOptions as $value => $typeLabel)
                    @unless ($isHome && $value === \App\Domain\Content\SiteSectionType::NavigationNode->value)
                        <option value="{{ $value }}" @selected($section['type'] === $value)>{{ $typeLabel }}</option>
                    @endunless
                @endforeach
            </select>
        @else
            <span>{{ $section['type_label'] }}</span>
        @endif
    </div>

    <div class="admin-pages__template" role="cell" data-cell="template">
        @if ($section['type'] === \App\Domain\Content\SiteSectionType::Gallery->value)
            <select
                class="admin-inline-select"
                aria-label="Gallery template for {{ $label }}"
                x-data
                x-on:change="$wire.changeGalleryTemplate({{ $section['id'] }}, $event.target.value).then(template => { $el.value = template })"
            >
                @foreach (\App\Domain\Content\GalleryTemplate::options() as $value => $templateLabel)
                    <option value="{{ $value }}" @selected($section['template'] === $value)>{{ __($templateLabel) }}</option>
                @endforeach
            </select>
        @elseif ($section['type'] === \App\Domain\Content\SiteSectionType::Journal->value)
            <select
                class="admin-inline-select"
                aria-label="Journal template for {{ $label }}"
                x-data
                x-on:change="$wire.changeJournalTemplate({{ $section['id'] }}, $event.target.value).then(template => { $el.value = template })"
            >
                @foreach ($journalTemplateOptions as $value => $templateLabel)
                    <option value="{{ $value }}" @selected($section['template'] === $value)>{{ $templateLabel }}</option>
                @endforeach
            </select>
        @endif
    </div>

    <div class="admin-pages__utility-grid" role="presentation">
        <x-admin.hierarchy-actions :label="__('More actions for :name', ['name' => $label])" :commands="$commands"
            class="admin-pages__row-actions" role="cell" data-cell="actions" aria-label="Actions for {{ $label }}" />

        <label class="admin-hierarchy__selection admin-hierarchy__selection--trailing" role="cell" data-cell="selection">
            <input type="checkbox" aria-label="Select {{ $label }}" value="{{ $section['id'] }}" wire:model.live="selectedSectionIds">
        </label>
    </div>

</div>
