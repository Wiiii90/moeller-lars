@props(['commands'])

<div {{ $attributes->class('admin-hierarchy__action-cell') }}>
    <div class="admin-row-actions admin-row-actions--canonical admin-row-actions--stable admin-row-actions--move-state-delete admin-toolbar">
        @foreach ($commands as $command)
            @if ($command === null)
                <span class="admin-hierarchy__action-placeholder" aria-hidden="true"></span>
            @else
                <x-admin.row-action :action="$command['action']" :disabled="$command['disabled'] ?? false"
                    wire:click="{{ $command['attributes']['wire:click'] }}"
                    aria-label="{{ $command['attributes']['aria-label'] ?? __($command['action']->label()) }}"
                    title="{{ $command['attributes']['title'] ?? __($command['action']->label()) }}" />
            @endif
        @endforeach
    </div>
</div>
