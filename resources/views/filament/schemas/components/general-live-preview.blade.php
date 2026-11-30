{{-- General supplies its Working page; frame and preview behavior are shared. --}}
<div class="admin-visual-stage__pane admin-visual-stage__preview-pane">
    <h2 class="admin-section__kicker admin-visual-stage__heading">{{ __('Live preview') }}</h2>
    <x-admin.live-preview
        class="general-appearance-stage__preview"
        :heading="false"
        wire:key="general-live-preview"
        :url="route('preview.home')"
        frame-title="Interactive live preview of the public homepage"
        :refresh-on-appearance="true"
    />
</div>
