@php
    $isOrganizer = $directoryKind === 'Organizer';
    $type = $isOrganizer ? 'organizer' : 'venue';
    $saveMethod = $isOrganizer ? 'saveExhibitionOrganizerField' : 'saveExhibitionVenueField';
    $deleteMethod = $isOrganizer ? 'deleteExhibitionOrganizerPreset' : 'deleteExhibitionVenuePreset';
    $draftPath = 'directoryDrafts.'.$type;
    // The top draft and saved entries share exactly these five optional fields.
    $detailFields = [
        'website' => ['Website', 'text', 2048],
        'street' => ['Street address', 'text', 500],
        'postal_code' => ['Postal code', 'text', 16],
        'city' => ['City', 'text', 160],
        'country' => ['Country', 'text', 160],
    ];
@endphp

<div class="journal-directory" aria-label="Exhibition {{ $type }} directory">
    <div class="journal-directory__create">
        <x-admin.disclosure-row
            label="New {{ $type }}"
            panel-id="exhibition-directory-new-details-{{ $type }}"
        >
            <x-slot:title>
                <input
                    type="text"
                    class="admin-inline-input"
                    placeholder="Name"
                    maxlength="240"
                    required
                    autocomplete="off"
                    wire:model="{{ $draftPath }}.name"
                    aria-label="New {{ $type }} name"
                />
            </x-slot:title>
            <x-slot:actions>
                <button
                    type="button"
                    class="admin-icon-action"
                    wire:click="createExhibitionDirectory('{{ $type }}')"
                    wire:loading.attr="disabled"
                    wire:target="createExhibitionDirectory"
                    title="Add {{ $type }}"
                    aria-label="Add {{ $type }}"
                >
                    <x-filament::icon
                        :icon="\App\Filament\Support\AdminIcon::Add->mini()"
                        aria-hidden="true"
                    />
                </button>
            </x-slot:actions>
            <div class="journal-directory__fields">
                @foreach ($detailFields as $field => [$label, $inputType, $limit])
                    <label class="admin-data-field journal-directory__field journal-directory__field--{{ $field }}">
                        <span>{{ $label }}</span>
                        @if ($field === 'website')
                            <x-admin.web-url-input
                                wire:model="{{ $draftPath }}.{{ $field }}"
                                aria-label="New {{ $type }} {{ strtolower($label) }}"
                            />
                        @else
                            <input
                                type="{{ $inputType }}"
                                maxlength="{{ $limit }}"
                                wire:model="{{ $draftPath }}.{{ $field }}"
                                autocomplete="off"
                                aria-label="New {{ $type }} {{ strtolower($label) }}"
                            />
                        @endif
                    </label>
                @endforeach
            </div>
        </x-admin.disclosure-row>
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
                    <div class="journal-directory__fields">
                        @foreach ($detailFields as $field => [$label, $inputType, $limit])
                            <label class="admin-data-field journal-directory__field journal-directory__field--{{ $field }}">
                                <span>{{ $label }}</span>
                                @if ($field === 'website')
                                    <x-admin.web-url-input
                                        :value="$record->{$field}"
                                        wire:change="{{ $saveMethod }}({{ $record->getKey() }}, '{{ $field }}', $event.target.value)"
                                        aria-label="{{ $directoryKind }} {{ strtolower($label) }}"
                                    />
                                @else
                                    <input
                                        type="{{ $inputType }}"
                                        value="{{ $record->{$field} }}"
                                        maxlength="{{ $limit }}"
                                        wire:change="{{ $saveMethod }}({{ $record->getKey() }}, '{{ $field }}', $event.target.value)"
                                        aria-label="{{ $directoryKind }} {{ strtolower($label) }}"
                                    />
                                @endif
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
