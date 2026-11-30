@php
    $isOrganizer = $directoryKind === 'Organizer';
    $type = $isOrganizer ? 'organizer' : 'venue';
    $saveMethod = $isOrganizer ? 'saveExhibitionOrganizerField' : 'saveExhibitionVenueField';
    $deleteMethod = $isOrganizer ? 'deleteExhibitionOrganizerPreset' : 'deleteExhibitionVenuePreset';
    $addAction = $isOrganizer ? 'addExhibitionOrganizer' : 'addExhibitionVenue';
    $fields = [
        'name' => ['Name', 'text', 240],
        'website' => ['Website', 'url', 2048],
        'street' => ['Street address', 'text', 500],
        'postal_code' => ['Postal code', 'text', 16],
        'city' => ['City', 'text', 160],
        'country' => ['Country', 'text', 160],
    ];
@endphp

<div class="journal-directory" aria-label="Exhibition {{ $type }} directory">
    <div class="journal-directory__toolbar">
        <span class="journal-directory__count">{{ $records->count() }} {{ $records->count() === 1 ? $type : $type.'s' }}</span>
        <button
            type="button"
            class="admin-action"
            wire:click="mountAction('{{ $addAction }}')"
            aria-label="Add {{ $type }}"
        >Add {{ $type }}</button>
    </div>
    <div class="journal-directory__entries" role="list">
        @forelse ($records as $record)
            <div role="listitem" wire:key="exhibition-directory-{{ $type }}-{{ $record->getKey() }}">
                <x-admin.disclosure-row
                    :label="$record->name"
                    panel-id="exhibition-directory-details-{{ $type }}-{{ $record->getKey() }}"
                >
                    <x-slot:actions>
                        <x-admin.row-action
                            :action="\App\Filament\Support\AdminRowAction::Delete"
                            :icon-only="true"
                            wire:click="{{ $deleteMethod }}({{ $record->getKey() }})"
                            aria-label="Delete {{ $type }} {{ $record->name }}"
                        />
                    </x-slot:actions>
                    <div class="journal-directory__fields">
                        @foreach ($fields as $field => [$label, $inputType, $limit])
                            <label class="admin-data-field journal-directory__field journal-directory__field--{{ $field }}">
                                <span>{{ $label }}</span>
                                <input
                                    type="{{ $inputType }}"
                                    value="{{ $record->{$field} }}"
                                    maxlength="{{ $limit }}"
                                    @if ($field === 'name') required @endif
                                    wire:change="{{ $saveMethod }}({{ $record->getKey() }}, '{{ $field }}', $event.target.value)"
                                    aria-label="{{ $directoryKind }} {{ strtolower($label) }}"
                                />
                            </label>
                        @endforeach
                    </div>
                </x-admin.disclosure-row>
            </div>
        @empty
            <x-admin.empty-state title="Empty" minimal />
        @endforelse
    </div>
</div>
