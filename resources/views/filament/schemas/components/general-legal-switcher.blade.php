<x-admin.stage-switcher
    storage-key="admin-general.legal"
    default-pane="copyright"
    :panes="$panes"
    aria-label="Legal section"
    :livewire-active-pane="$activePane"
    livewire-action="selectLegalPane"
    :pane-help="$help"
/>
