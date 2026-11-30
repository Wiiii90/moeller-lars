<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        class="admin-catalog-combo"
        x-id="['catalog-options']"
        x-data="{
            value: $wire.entangle('{{ $getStatePath() }}'),
            options: @js($options),
            open: false,
            committedValue: null,
            init() {
                this.committedValue = String(this.value ?? '');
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
                this.showAll = all;
                this.highlighted = -1;
                this.open = true;
                this.$nextTick(() => this.place());
            },
            shift(delta) {
                if (!this.open) { this.reveal(false); return; }
                if (!this.matches.length) return;
                this.highlighted = (this.highlighted + delta + this.matches.length) % this.matches.length;
            },
            choose(name) {
                this.value = name;
                this.open = false;
                this.$nextTick(() => {
                    this.commit();
                    this.$refs.input.blur();
                });
            },
            commit() {
                const current = String(this.value ?? '');
                if (current === this.committedValue) return;
                this.committedValue = current;
                this.$refs.input.dispatchEvent(new Event('change', { bubbles: true }));
            },
        }"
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
                x-on:input="reveal(false)"
                x-on:blur="commit()"
                x-on:keydown.arrow-down.prevent="shift(1)"
                x-on:keydown.arrow-up.prevent="shift(-1)"
                x-on:keydown.enter.prevent="if (open && matches.length) choose(matches[highlighted >= 0 ? highlighted : 0])"
                x-on:keydown.escape.stop="open = false"
                x-on:keydown.tab="open = false"
                x-bind:aria-expanded="open.toString()"
                x-bind:aria-controls="$id('catalog-options')"
                aria-autocomplete="list"
                aria-haspopup="listbox"
                role="combobox"
                aria-label="{{ $accessibleLabel }}"
                placeholder="{{ $placeholder }}"
                autocomplete="off"
            />
            <button type="button" class="admin-catalog-combo__trigger" x-ref="trigger"
                x-on:mousedown.prevent
                x-on:click.stop="open ? open = false : reveal(true)"
                x-bind:aria-expanded="open.toString()"
                x-bind:aria-controls="$id('catalog-options')"
                aria-label="Show saved {{ strtolower($accessibleLabel) }} entries"
                aria-haspopup="listbox">
                <x-filament::icon icon="heroicon-o-chevron-down" />
            </button>
        </div>
        <template x-teleport="body">
            <div class="admin-catalog-combo__options" x-cloak x-show="open" x-bind:style="position"
                x-bind:id="$id('catalog-options')" role="listbox"
                aria-label="Saved {{ strtolower($accessibleLabel) }} entries"
                x-on:click.outside="if (!$refs.field.contains($event.target)) open = false">
                <template x-for="(item, index) in matches" :key="item">
                    <button type="button" class="admin-catalog-combo__option" role="option"
                        x-text="item" x-bind:aria-selected="(highlighted === index).toString()"
                        x-on:mousedown.prevent
                        x-on:click="choose(item)"></button>
                </template>
                <div class="admin-catalog-combo__empty" x-show="matches.length === 0">No saved entries</div>
            </div>
        </template>
    </div>
</x-dynamic-component>
