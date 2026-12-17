<div wire:key="constant-cell-{{ $id }}-{{ $field }}-{{ sha1($value) }}"
    x-data="{
        editing: false, saving: false, fixed: @js($fixed), original: @js($value), draft: @js($value),
        open() {
            if (this.saving) return
            this.draft = this.original
            this.editing = true
            this.$nextTick(() => this.$refs.input.select())
        },
        cancel() {
            if (!this.saving) this.editing = false
        },
        async save() {
            if (!this.editing || this.saving) return
            if (this.draft === this.original) { this.editing = false; return }
            this.saving = true
            try {
                const saved = this.fixed
                    ? await $wire.updateFixedConstant(@js($id), this.draft, this.original)
                    : await $wire.updateConstantCell(@js($id), @js($field), this.draft, this.original)
                if (saved !== null) this.original = saved
            } finally {
                this.saving = false
                this.editing = false
            }
        },
    }">
    <button class="admin-table__inline-edit-trigger" type="button" aria-label="{{ $label }}"
        x-show="!editing" x-on:click="open">
        @if (filled($iconUrl ?? null))
            <img class="admin-table__inline-link-icon" src="{{ $iconUrl }}" alt="" width="16" height="16" loading="lazy" decoding="async">
        @elseif (isset($icon))
            <span data-artist-social-icon="{{ $icon }}" @if (($iconColor ?? null) === 'brand') data-artist-icon-color="brand" @endif aria-hidden="true"></span>
        @endif
        @if ($field === 'name')
            <strong x-text="original || '—'">{{ $value !== '' ? $value : '—' }}</strong>
        @else
            <span x-text="original || @js($valuePlaceholder ?? '—')">{{ $value !== '' ? $value : ($valuePlaceholder ?? '—') }}</span>
        @endif
    </button>
    <input class="admin-inline-input" type="text" x-ref="input" x-model="draft" x-show="editing" x-cloak
        aria-label="{{ $label }}" @if ($maxLength !== null) maxlength="{{ $maxLength }}" @endif
        @if ($field === 'url') inputmode="url" @endif
        @if (isset($valuePlaceholder)) placeholder="{{ $valuePlaceholder }}" @endif
        x-bind:readonly="saving"
        x-on:blur="save" x-on:keydown.enter.prevent="save" x-on:keydown.escape.stop.prevent="cancel">
</div>
