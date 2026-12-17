<x-admin.metrics :columns="6" class="admin-metrics--six-state general-status-metrics" aria-label="General overview">
    <x-admin.metric class="general-metric general-metric--total" label="Total constants" :value="(string) $overview['total']" description="Built-in and custom" />
    <x-admin.metric class="general-metric general-metric--unfilled" label="Unfilled values" :value="(string) $overview['unfilled']" description="Optional settings" />
    <x-admin.metric class="general-metric general-metric--complete" label="Complete editions" :value="(string) $overview['complete']" description="Working copy" />
    <x-admin.metric class="general-metric general-metric--custom" label="Custom constants" :value="(string) $overview['custom']" description="Added to this site" />
    <x-admin.metric class="general-metric general-metric--drafts" label="Languages with text" :value="(string) $overview['drafts']" description="Including partial drafts" />
    <x-admin.metric class="general-metric general-metric--selected" label="Selected sections" :value="(string) $overview['selected']" description="Legal page settings" />
</x-admin.metrics>
