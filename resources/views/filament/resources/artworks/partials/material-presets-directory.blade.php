{{-- A Material is only a name: no rank, drag target, table header or disclosure. --}}
<div class="admin-directory"
    aria-label="Material presets"
    x-data="{
        newName: '',
        saving: false,
        async add() {
            const value = this.newName.trim();
            if (! value || this.saving) return;
            this.saving = true;
            try {
                if (await this.$wire.addMaterialPreset(value)) this.newName = '';
            } finally {
                this.saving = false;
            }
        },
    }"
>
    <div class="admin-directory-row admin-directory-row--create">
        <input type="text" class="admin-inline-input"
            x-model="newName"
            placeholder="Material name"
            maxlength="240" autocomplete="off"
            aria-label="New material name"
            x-on:keydown.enter.prevent="add()">
        <button type="button" class="admin-icon-action"
            x-on:click="add()"
            x-bind:disabled="saving || !newName.trim()"
            aria-label="Add material" title="Add material">
            <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Add->mini()" aria-hidden="true" />
        </button>
    </div>

    <div role="list" aria-label="Saved materials">
        @foreach ($presets as $preset)
            <div role="listitem" class="admin-directory-row" wire:key="material-preset-{{ $preset->getKey() }}">
                <input type="text" class="admin-inline-input"
                    maxlength="240" autocomplete="off"
                    value="{{ html_entity_decode((string) $preset->name, ENT_QUOTES | ENT_HTML5, 'UTF-8') }}"
                    aria-label="Rename material {{ html_entity_decode((string) $preset->name, ENT_QUOTES | ENT_HTML5, 'UTF-8') }}"
                    wire:change="renameMaterialPreset({{ $preset->getKey() }}, $event.target.value)"
                    x-on:keydown.enter.prevent="$el.blur()">
                <x-admin.row-action
                    :action="\App\Filament\Support\AdminRowAction::Delete"
                    :icon-only="true"
                    wire:click="deleteMaterialPreset({{ $preset->getKey() }})"
                    aria-label="Delete material {{ html_entity_decode((string) $preset->name, ENT_QUOTES | ENT_HTML5, 'UTF-8') }}"
                />
            </div>
        @endforeach
    </div>
</div>
