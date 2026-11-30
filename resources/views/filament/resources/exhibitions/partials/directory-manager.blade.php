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
    <form class="journal-directory__create" wire:submit.prevent="createExhibitionDirectory('{{ $type }}')">
        <div class="journal-directory__create-heading">
            <span class="journal-directory__section-heading">New {{ $type }}</span>
            <button type="submit" class="admin-action admin-action--with-icon admin-action--icon-only"
                title="Add {{ $type }}" aria-label="Add {{ $type }}">
                <x-filament::icon icon="heroicon-m-plus" class="admin-action__icon" />
            </button>
        </div>
        <div class="journal-directory__field-grid">
            @foreach ($fields as $field => [$label, $inputType, $limit])
                <label class="admin-data-field journal-directory__field journal-directory__field--{{ $field }}">
                    <span>{{ $label }}</span>
                    <input class="admin-form-control" type="{{ $inputType }}" maxlength="{{ $limit }}"
                        wire:model="{{ $draftPath }}.{{ $field }}"
                        @if ($field === 'name') required @endif
                        autocomplete="off" aria-label="New {{ $type }} {{ strtolower($label) }}">
                </label>
            @endforeach
        </div>
    </form>

    <div class="journal-directory__list" role="list">
        @forelse ($records as $record)
            <div class="journal-directory__item" role="listitem"
                wire:key="exhibition-directory-{{ $type }}-{{ $record->getKey() }}">
                <details class="journal-directory__entry" wire:ignore.self>
                    <summary class="journal-directory__summary">
                        <span class="journal-directory__entry-name">{{ $record->name }}</span>
                        <x-filament::icon icon="heroicon-m-chevron-down" class="journal-directory__chevron" />
                    </summary>
                    <div class="journal-directory__field-grid journal-directory__field-grid--edit">
                        @foreach ($fields as $field => [$label, $inputType, $limit])
                            <label class="admin-data-field journal-directory__field journal-directory__field--{{ $field }}">
                                <span>{{ $label }}</span>
                                <input class="admin-form-control" type="{{ $inputType }}" value="{{ $record->{$field} }}"
                                    maxlength="{{ $limit }}" @if ($field === 'name') required @endif
                                    wire:change="{{ $saveMethod }}({{ $record->getKey() }}, '{{ $field }}', $event.target.value)"
                                    aria-label="{{ $directoryKind }} {{ strtolower($label) }}">
                            </label>
                        @endforeach
                    </div>
                </details>
                <div class="journal-directory__item-actions">
                    <x-admin.row-action :action="\App\Filament\Support\AdminRowAction::Delete"
                        :icon-only="true"
                        wire:click="{{ $deleteMethod }}({{ $record->getKey() }})"
                        aria-label="Delete {{ $type }} {{ $record->name }}" />
                </div>
            </div>
        @empty
            <x-admin.empty-state title="Empty" minimal />
        @endforelse
    </div>
</div>
