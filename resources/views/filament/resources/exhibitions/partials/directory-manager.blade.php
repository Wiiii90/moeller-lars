@php
    $isOrganizer = $directoryKind === 'Organizer';
    $type = $isOrganizer ? 'organizer' : 'venue';
    $saveMethod = $isOrganizer ? 'saveExhibitionOrganizerField' : 'saveExhibitionVenueField';
    $deleteMethod = $isOrganizer ? 'deleteExhibitionOrganizerPreset' : 'deleteExhibitionVenuePreset';
    $draftPath = 'directoryDrafts.'.$type;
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
    <div class="journal-directory__create">
        <div class="journal-directory__fields journal-directory__fields--new">
            @foreach ($fields as $field => [$label, $inputType, $limit])
                <label class="admin-data-field journal-directory__field journal-directory__field--{{ $field }}">
                    <span>{{ $label }}</span>
                    <input type="{{ $inputType }}"
                        maxlength="{{ $limit }}"
                        wire:model="{{ $draftPath }}.{{ $field }}"
                        @if ($field === 'name') required @endif
                        autocomplete="off"
                        aria-label="New {{ $type }} {{ strtolower($label) }}"
                    />
                </label>
            @endforeach
        </div>
        <div class="journal-directory__create-actions">
            <button type="button" class="admin-action is-success"
                wire:click="createExhibitionDirectory('{{ $type }}')"
                wire:loading.attr="disabled"
                wire:target="createExhibitionDirectory"
                aria-label="Submit new {{ $type }}">
                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::DialogSubmit->mini()" class="admin-action__icon" />
                <span>Submit</span>
            </button>
        </div>
    </div>

    <div class="journal-directory__entries" role="list">
        @forelse ($records as $record)
            <div role="listitem" wire:key="exhibition-directory-{{ $type }}-{{ $record->getKey() }}">
                <x-admin.disclosure-row
                    :label="$record->name"
                    panel-id="exhibition-directory-details-{{ $type }}-{{ $record->getKey() }}"
                >
                    <x-slot:title>
                        <input
                            type="text"
                            class="admin-inline-input"
                            value="{{ $record->name }}"
                            maxlength="240"
                            required
                            wire:change="{{ $saveMethod }}({{ $record->getKey() }}, 'name', $event.target.value)"
                            aria-label="Name of {{ $type }} {{ $record->name }}"
                        />
                    </x-slot:title>
                    <x-slot:actions>
                        <x-admin.row-action
                            :action="\App\Filament\Support\AdminRowAction::Delete"
                            :icon-only="true"
                            wire:click="{{ $deleteMethod }}({{ $record->getKey() }})"
                            aria-label="Delete {{ $type }} {{ $record->name }}"
                        />
                    </x-slot:actions>
                    <div class="journal-directory__fields journal-directory__fields--details">
                        @foreach (array_diff_key($fields, ['name' => true]) as $field => [$label, $inputType, $limit])
                            <label class="admin-data-field journal-directory__field journal-directory__field--{{ $field }}">
                                <span>{{ $label }}</span>
                                <input
                                    type="{{ $inputType }}"
                                    value="{{ $record->{$field} }}"
                                    maxlength="{{ $limit }}"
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
