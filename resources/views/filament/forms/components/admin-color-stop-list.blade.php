@php
    $items = $repeater->getItems();
    $deleteAction = $repeater->getAction($repeater->getDeleteActionName());
    $canDelete = $repeater->isDeletable() && count($items) > ($repeater->getMinItems() ?? 0);
@endphp

<div class="admin-directory" role="list" aria-label="Saved colors">
    @foreach ($items as $itemKey => $item)
        <div class="admin-directory-row admin-color-stop-row" role="listitem" wire:key="{{ $item->getLivewireKey() }}.item">
            @foreach ($item->getComponents(withHidden: true) as $component)
                {!! $component->toSchemaHtml() !!}
            @endforeach
            <x-admin.row-action
                :action="\App\Filament\Support\AdminRowAction::Delete"
                :icon-only="true"
                :disabled="! $canDelete || ! $deleteAction(['item' => $itemKey])->isVisible()"
                wire:click="{{ $deleteAction(['item' => $itemKey])->getLivewireClickHandler() }}"
                aria-label="Delete color {{ $loop->iteration }}"
            />
        </div>
    @endforeach
</div>
