<x-admin.stage-switcher
    storage-key="admin-general.appearance"
    default-pane="global"
    :panes="['global' => 'Global', 'title' => 'Title', 'menu' => 'Menu', 'page' => 'Page']"
    aria-label="Appearance"
    external-state="appearanceTab"
    :remembered-state="['previewDevice' => ['desktop', 'mobile']]"
    x-on:click="if ($event.target.closest('[data-admin-stage-slot]')) { const scroll = $el.closest('.general-appearance-stage')?.querySelector('.general-appearance-stage__scroll'); if (scroll) scroll.scrollTop = 0 }"
/>
