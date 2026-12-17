@php
    $position = $pinned ? ($item['pin_position'] ?? null) : ($item['feed_position'] ?? null);
    $mutable = is_int($item['contact_id'] ?? null) || is_int($item['notification_id'] ?? null);
    $read = str_starts_with((string) $item['status'], 'Read');
    $selected = in_array((string) $item['key'], $selectedFeedKeys, true);
    $groupMember = $groupMember ?? false;
@endphp

<tr
    @class([
        'admin-data-row',
        'admin-dashboard__feed-row',
        'is-selected' => $selected,
        'is-pinned' => $pinned,
        'is-unread' => ! $read,
        'admin-dashboard__feed-row--group-member' => $groupMember,
    ])
    wire:key="dashboard-feed-{{ $item['key'] }}"
    @if ($groupMember) x-show="expanded" x-cloak @endif
    @if ($pinned) wire:sort:item="{{ $item['key'] }}" @endif
>
    <td class="admin-table__position">
        <div class="admin-dashboard__ordering">
            <span
                @class(['admin-position', 'admin-dashboard__priority-position' => $pinned])
                @if ($pinned) title="Pinned priority {{ $position }}" @endif
            >{{ $pinned ? 'P'.$position : $position }}</span>
            @if ($pinned)
                <button
                    class="admin-drag-handle"
                    type="button"
                    wire:sort:handle
                    aria-label="Drag pinned entry to a new priority"
                    title="Reorder pinned priority"
                >⋮⋮</button>
            @endif
        </div>
    </td>
    <td class="admin-data-nowrap admin-dashboard__col-type">{{ $item['type_label'] }}</td>
    <td class="admin-data-nowrap admin-dashboard__col-date"><time datetime="{{ $item['date'] }}">{{ $item['date_display'] }}</time></td>
    <td class="admin-data-nowrap admin-dashboard__col-time">{{ $item['time_display'] }}</td>
    <td class="admin-data-title admin-dashboard__col-title">
        <span class="admin-dashboard__feed-title">{{ $item['title'] }}</span>
        <small class="admin-dashboard__feed-meta">
            <span>{{ $item['type_label'] }}</span>
            <time datetime="{{ $item['date'] }}">{{ $item['date_display'] }}</time>
            <span>{{ $item['time_display'] }}</span>
        </small>
    </td>
    <td class="admin-data-sender admin-dashboard__col-sender">
        @if ($item['type'] === 'contact')
            <strong>{{ $item['sender_name'] !== '' ? $item['sender_name'] : $item['sender_email'] }}</strong>
            @if ($item['sender_name'] !== '')
                <small>{{ $item['sender_email'] }}</small>
            @endif
        @else
            <strong>{{ __('System') }}</strong>
        @endif
    </td>
    <td class="admin-table__actions">
        <x-admin.toolbar class="admin-row-actions admin-row-actions--canonical admin-row-actions--stable admin-dashboard__feed-actions">
            <x-admin.row-action
                :action="\App\Filament\Support\AdminRowAction::Open"
                wire:click="openFeedEntry('{{ $item['key'] }}')"
                aria-label="Open {{ $item['type_label'] }} entry {{ $item['title'] }}"
                title="Open"
            />

            <x-admin.row-action
                :action="$pinned ? \App\Filament\Support\AdminRowAction::Unpin : \App\Filament\Support\AdminRowAction::Pin"
                class="admin-dashboard__pin-action {{ $pinned ? 'is-active' : '' }}"
                wire:click="toggleFeedPin('{{ $item['key'] }}')"
                aria-label="{{ $pinned ? 'Unpin' : 'Pin' }} {{ $item['type_label'] }} entry {{ $item['title'] }}"
                title="{{ $pinned ? 'Unpin' : 'Pin' }}"
            />

            <x-admin.row-action
                :action="$read ? \App\Filament\Support\AdminRowAction::MarkUnread : \App\Filament\Support\AdminRowAction::MarkRead"
                wire:click="{{ $read ? 'markFeedUnread' : 'markFeedRead' }}('{{ $item['key'] }}')"
                aria-label="{{ $read ? 'Mark unread' : 'Mark read' }}"
                title="{{ $read ? 'Mark unread' : 'Mark read' }}"
            />

            @if ($mutable)
                @if ($deleteWithoutConfirmation)
                    <x-admin.row-action
                        :action="\App\Filament\Support\AdminRowAction::Delete"
                        wire:click="deleteFeedEntry('{{ $item['key'] }}')"
                        title="Delete"
                    />
                @else
                    <x-admin.row-action
                        :action="\App\Filament\Support\AdminRowAction::Delete"
                        wire:click="mountAction('deleteFeedEntry', { key: '{{ $item['key'] }}' })"
                        title="Delete"
                    />
                @endif
            @endif
        </x-admin.toolbar>
    </td>
    <td class="admin-table__selection admin-table__selection--trailing">
        <input
            type="checkbox"
            wire:model.live="selectedFeedKeys"
            value="{{ $item['key'] }}"
            aria-label="Select {{ $item['type_label'] }} entry {{ $item['title'] }}"
        >
    </td>
</tr>
