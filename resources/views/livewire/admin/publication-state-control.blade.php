<div class="contents" x-on:publication-commit.window="$wire.commitPublication()"></div>

@script
<script>
    if (! window.__publicationStateControlRegistered) {
        window.__publicationStateControlRegistered = true

        Livewire.interceptRequest(({ onResponse }) => {
            onResponse(({ response }) => {
                const pending = response.headers.get('X-Publication-Pending')

                if (pending !== '0' && pending !== '1') {
                    return
                }

                Livewire.dispatch('publication-state-changed', { pending: pending === '1' })
            })
        })
    }
</script>
@endscript
