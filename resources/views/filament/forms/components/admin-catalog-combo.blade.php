<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @php($optionsId = 'catalog-options-'.hash('sha256', $getLivewire()->getId().'|'.$getStatePath()))
    <div
        class="admin-catalog-combo"
        id="{{ $optionsId }}-owner"
        wire:key="admin-catalog-combo-{{ $getStatePath() }}"
        data-catalog-options="{{ json_encode($options, JSON_THROW_ON_ERROR) }}"
        x-data="{
            value: $wire.entangle('{{ $getStatePath() }}'),
            options: [],
            optionsSource: null,
            open: false,
            committedValue: null,
            init() {
                this.committedValue = String(this.value ?? '');
                this.readOptions();
                this.$watch('value', next => {
                    if (!this.open && document.activeElement !== this.$refs.input) {
                        this.committedValue = String(next ?? '');
                    }
                });
            },
            readOptions() {
                const source = this.$root.dataset.catalogOptions;
                if (source === this.optionsSource) return;
                this.options = JSON.parse(source);
                this.optionsSource = source;
            },
            closeOptions() {
                // A Filament Action dialog can be closed while a dropdown is
                // still teleported to body. Never carry that visual state into
                // the underlying Stage or a reopened Action.
                this.open = false;
                this.showAll = false;
                this.highlighted = -1;
            },
            // The options are teleported to body. Alpine refs are not a
            // reliable outside-click boundary across that teleport.
            containsOption(target) {
                const list = document.getElementById(@js($optionsId));
                return target instanceof Node && !!list?.contains(target);
            },
            showAll: false,
            highlighted: -1,
            position: {},
            get matches() {
                const query = String(this.value ?? '').toLocaleLowerCase().trim();
                return this.showAll || !query
                    ? this.options
                    : this.options.filter(name => name.toLocaleLowerCase().includes(query));
            },
            place() {
                if (!this.open) return;
                const rect = this.$refs.field.getBoundingClientRect();
                const width = Math.min(rect.width, window.innerWidth - 16);
                const height = Math.min(244, Math.max(50, this.matches.length * 36 + 8));
                const below = window.innerHeight - rect.bottom;
                const top = below < height && rect.top > below ? rect.top - height - 4 : rect.bottom + 4;
                this.position = {
                    left: Math.max(8, Math.min(rect.left, window.innerWidth - width - 8)) + 'px',
                    top: Math.max(8, Math.min(top, window.innerHeight - height - 8)) + 'px',
                    width: width + 'px',
                };
            },
            reveal(all = false) {
                this.readOptions();
                this.showAll = all;
                this.highlighted = -1;
                this.open = true;
                this.$nextTick(() => this.place());
            },
            shift(delta) {
                if (!this.open) { this.reveal(false); return; }
                if (!this.matches.length) return;
                this.highlighted = this.highlighted < 0
                    ? (delta > 0 ? 0 : this.matches.length - 1)
                    : (this.highlighted + delta + this.matches.length) % this.matches.length;
            },
            choose(name) {
                // Keep one focused combobox while choosing from a teleported
                // list; a subsequent move to Venue must not race a morph.
                this.$refs.input.focus({ preventScroll: true });
                this.value = name;
                this.commit();
                this.open = false;
            },
            commit() {
                const current = String(this.value ?? '');
                if (current === this.committedValue) return;
                this.committedValue = current;

                // Both directory fields belong to one coherent input row.
                // Keep each text choice in its existing entangled state and
                // synchronize once when leaving the row, not between Organizer
                // and Venue. Creation belongs to the owning editorial save.
                const batch = this.$root.closest('[data-admin-catalog-batch]');
                if (batch) {
                    batch.dataset.catalogDirty = 'true';
                    return;
                }
                // Independent catalog inputs continue using their existing
                // owning form's change event without a second event source.
                this.$nextTick(() => {
                    if (this.$root.closest('.admin-dialog--edit, .admin-visual-stage__field-scroll')) {
                        this.$root.dispatchEvent(new Event('change', { bubbles: true }));
                    } else {
                        this.$wire.$commit();
                    }
                });
            },
        }"
        x-on:pointerdown.window.capture="if (open && !$refs.field.contains($event.target) && !containsOption($event.target)) open = false"
        x-on:catalog-select="choose($event.detail)"
        x-on:keydown.escape.window="closeOptions()"
        x-on:close-modal.window="closeOptions()"
        x-on:close-modal-quietly.window="if ($root.closest('.fi-modal')?.id === $event.detail.id) closeOptions()"
        x-on:resize.window="place()"
        x-on:scroll.window.capture="place()"
    >
        <div class="admin-catalog-combo__field" x-ref="field">
            <input
                x-ref="input"
                class="admin-catalog-combo__input"
                type="text"
                maxlength="240"
                x-model="value"
                x-on:focus="reveal(false)"
                x-on:click="reveal(false)"
                x-on:input="value = $event.target.value; reveal(false)"
                x-on:change.stop
                x-on:blur="commit(); if (!$refs.field.contains($event.relatedTarget) && !containsOption($event.relatedTarget)) open = false"
                x-on:keydown.arrow-down.prevent="shift(1)"
                x-on:keydown.arrow-up.prevent="shift(-1)"
                x-on:keydown.enter.prevent="if (open && highlighted >= 0 && matches[highlighted]) { choose(matches[highlighted]); } else { commit(); open = false; }"
                x-on:keydown.escape.stop="open = false"
                x-on:keydown.tab="open = false"
                x-bind:aria-expanded="open.toString()"
                aria-controls="{{ $optionsId }}"
                aria-autocomplete="list"
                aria-haspopup="listbox"
                role="combobox"
                aria-label="{{ $accessibleLabel }}"
                placeholder="{{ $placeholder }}"
                autocomplete="off"
            />
            <button type="button" class="admin-catalog-combo__trigger" x-ref="trigger"
                x-on:mousedown.prevent
                x-on:click.stop="open && showAll ? open = false : reveal(true)"
                x-bind:aria-expanded="open.toString()"
                aria-controls="{{ $optionsId }}"
                aria-label="Show saved {{ strtolower($accessibleLabel) }} entries"
                aria-haspopup="listbox">
                <x-filament::icon icon="heroicon-o-chevron-down" />
            </button>
        </div>
        <template x-teleport="body">
            {{-- The Action modal may stay mounted after its native close.
                 Do not leave an inactive dropdown node in the body at all. --}}
            <template x-if="open">
                <div class="admin-catalog-combo__options" x-bind:style="position"
                    id="{{ $optionsId }}" role="listbox"
                    aria-label="Saved {{ strtolower($accessibleLabel) }} entries">
                    <template x-for="(item, index) in matches" :key="item">
                        <button type="button" class="admin-catalog-combo__option" role="option"
                            x-text="item" x-bind:aria-selected="(highlighted === index).toString()"
                            x-on:mousedown.prevent
                            x-on:click="document.getElementById(@js($optionsId.'-owner')).dispatchEvent(new CustomEvent('catalog-select', { detail: item }))"></button>
                    </template>
                    <div class="admin-catalog-combo__empty" x-show="matches.length === 0">No saved entries</div>
                </div>
            </template>
        </template>
    </div>
</x-dynamic-component>
