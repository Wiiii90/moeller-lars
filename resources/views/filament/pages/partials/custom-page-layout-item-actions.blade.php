{{-- Existing component actions and deletion guard: identical to the table. --}}
<div class="custom-page-layout-stage__actions admin-toolbar" role="group"
    aria-label="Actions for {{ $name }}">
    <x-admin.row-action
        :action="$published ? \App\Filament\Support\AdminRowAction::Unpublish : \App\Filament\Support\AdminRowAction::Publish"
        :icon-only="true"
        wire:click="setComponentPublished({{ $index }}, '{{ $type }}', {{ $published ? 'false' : 'true' }})"
        aria-label="{{ $published ? 'Unpublish' : 'Publish' }} {{ $name }}"
    />
    <x-admin.row-action
        :action="\App\Filament\Support\AdminRowAction::Delete"
        :icon-only="true"
        :disabled="! $canDelete"
        wire:click="mountAction('deleteComponent', { componentIndex: {{ $index }}, componentType: '{{ $type }}' })"
        aria-label="Delete {{ $name }}"
        title="{{ $canDelete ? 'Delete '.$name : ($published ? 'Unpublish before deleting '.$name : 'Empty this Layout before deleting it') }}"
    />
</div>
