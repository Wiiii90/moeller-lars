<x-filament-panels::page>
    <x-admin.workspace :title="$pageTitle" class="custom-page-workspace">
        <x-admin.metrics :columns="6" class="custom-page-status-metrics admin-metrics--six-state" aria-label="Custom page overview">
            @foreach ($metrics as $metric)
                @php
                    $metricRole = match ($metric['label']) {
                        'Components' => 'components',
                        'Rich Text' => 'entries',
                        'Media' => 'images',
                        'Visits' => 'visits',
                        'Views' => 'views',
                        'Contact messages' => 'contact',
                        default => 'secondary',
                    };
                @endphp
                <x-admin.metric class="custom-page-metric custom-page-metric--{{ $metricRole }}" :label="$metric['label']" :value="$metric['value']">{{ $metric['description'] }}</x-admin.metric>
            @endforeach
        </x-admin.metrics>

        @php
            $reorderEnabled = trim($componentSearch) === ''
                && $componentType === 'any'
                && $page === 1
                && $total <= $pageSize;
            $selectedItemCount = count($selectedComponentTargets);
            $selectedParents = collect($components)->filter(static fn (array $component): bool =>
                in_array($component['target'] ?? null, $selectedComponentTargets, true)
            )->values();
            $canMoveSelected = $selectedItemCount > 0 && $reorderEnabled;
            $canPublishSelected = $selectedParents->contains(static fn (array $component): bool => ($component['published'] ?? false) === false);
            $canUnpublishSelected = $selectedParents->contains(static fn (array $component): bool => ($component['published'] ?? false) === true);
            $canDeleteSelected = $this->canDeleteSelectedComponents();
            $visibleSelectableCount = count($components);
            $resultStart = $total === 0 ? 0 : (($page - 1) * $pageSize) + 1;
            $resultEnd = $total === 0 ? 0 : min($total, $page * $pageSize);
        @endphp

        <section class="admin-visual-stage admin-visual-stage--split admin-visual-stage--editor-preview"
            aria-label="Custom Page editor and live public preview">
            @php($customSelectedStageTargets = $this->customStageSelectedTargets())
            @php($customSelectedStageTotal = count($customSelectedStageTargets))
            @php($customSelectedStagePosition = $this->customStageSelectedPosition())
            <div class="gallery-stage__workspace admin-visual-stage__pane admin-visual-stage__editor-pane">
                <header class="gallery-stage__workspace-header">
                    <h2 class="admin-section__kicker admin-visual-stage__heading">{{ __('Editor') }}</h2>
                    <div class="admin-stage-tabs gallery-stage__workspace-tabs" role="group"
                        aria-label="Custom Page editor mode and selected component navigation">
                        <button class="admin-action {{ $customStagePanel === 'create' ? 'is-primary' : '' }}"
                            type="button" wire:click="showCustomStagePanel('create')"
                            aria-pressed="{{ $customStagePanel === 'create' ? 'true' : 'false' }}">New</button>
                        <div class="admin-action gallery-stage__queue-control {{ $customStagePanel === 'selected' ? 'is-primary' : '' }}"
                            role="group" aria-label="Selected component navigation">
                            <button class="gallery-stage__queue-arrow" type="button"
                                wire:click="navigateSelectedCustomComponent(-1)"
                                @disabled($customSelectedStageTotal <= 1) aria-label="Previous selected component">
                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Previous->mini()" />
                            </button>
                            <button class="gallery-stage__queue-tab" type="button"
                                wire:click="showCustomStagePanel('selected')"
                                @disabled($customSelectedStageTotal === 0)
                                aria-pressed="{{ $customStagePanel === 'selected' ? 'true' : 'false' }}">
                                Selected ({{ $customSelectedStagePosition }}/{{ $customSelectedStageTotal }})
                            </button>
                            <button class="gallery-stage__queue-arrow" type="button"
                                wire:click="navigateSelectedCustomComponent(1)"
                                @disabled($customSelectedStageTotal <= 1) aria-label="Next selected component">
                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Next->mini()" />
                            </button>
                        </div>
                        <button class="admin-action {{ $customStagePanel === 'settings' ? 'is-primary' : '' }}"
                            type="button" wire:click="showCustomStagePanel('settings')"
                            aria-pressed="{{ $customStagePanel === 'settings' ? 'true' : 'false' }}">Settings</button>
                    </div>
                </header>
                @if ($customStagePanel === 'create')
                    <div class="gallery-stage__form-scroll admin-visual-stage__field-scroll fi-fixed-positioning-context"
                        wire:key="custom-stage-new-editor">
                        {{ $this->customStageNewForm }}
                    </div>
                    <div class="gallery-stage__editor-actions admin-toolbar" aria-label="New component actions">
                        <div class="gallery-stage__action-group">
                            <button class="admin-action is-danger" type="button" wire:click="discardStageComponent"
                                wire:loading.attr="disabled" wire:target="discardStageComponent,createStageComponent">
                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Clear->mini()" />
                                <span class="gallery-stage__action-label">Discard</span>
                            </button>
                            <button class="admin-action is-success" type="button" wire:click="createStageComponent"
                                wire:loading.attr="disabled" wire:target="discardStageComponent,createStageComponent">
                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::DialogSubmit->mini()" />
                                <span class="gallery-stage__action-label">Submit</span>
                            </button>
                        </div>
                    </div>
                @elseif ($customStagePanel === 'selected' && $selectedCustomComponentTarget !== null)
                    <div class="gallery-stage__form-scroll admin-visual-stage__field-scroll fi-fixed-positioning-context"
                        wire:key="custom-selected-editor-{{ $selectedCustomComponentTarget }}"
                        wire:change="rememberCustomSelectedEdit"
                        x-on:artist-rich-editor-commit="$wire.rememberCustomSelectedEdit()">
                        {{ $this->customStageSelectedForm }}
                    </div>
                    <div class="gallery-stage__editor-actions admin-toolbar" aria-label="Selected component actions">
                        <div class="gallery-stage__action-group">
                            <button class="admin-action is-danger" type="button"
                                wire:click="discardCustomSelectedEdit" wire:loading.attr="disabled"
                                wire:target="discardCustomSelectedEdit,submitCustomSelectedEdit">
                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Clear->mini()" />
                                <span class="gallery-stage__action-label">Discard</span>
                            </button>
                            <button class="admin-action is-success" type="button"
                                wire:click="submitCustomSelectedEdit" wire:loading.attr="disabled"
                                wire:target="discardCustomSelectedEdit,submitCustomSelectedEdit">
                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::DialogSubmit->mini()" />
                                <span class="gallery-stage__action-label">Submit</span>
                            </button>
                        </div>
                    </div>
                @else
                    <div class="gallery-stage__settings admin-visual-stage__field-scroll"
                        aria-label="Custom Page settings"></div>
                @endif
            </div>
            <div class="admin-visual-stage__pane admin-visual-stage__preview-pane">
                <h2 class="admin-section__kicker admin-visual-stage__heading">{{ __('Live preview') }}</h2>
                <x-admin.live-preview
                    :heading="false"
                    :url="$this->customStagePreviewUrl()"
                    frame-title="Interactive Custom Page preview"
                    wire:key="custom-page-live-preview"
                >
                    <x-slot:focusAction>
                        <button class="admin-action admin-stage-tool-icon {{ $customPreviewAutoFocus ? 'is-primary' : '' }}"
                            type="button" wire:click="toggleCustomPreviewAutoFocus"
                            aria-label="Auto-focus preview to selection"
                            aria-pressed="{{ $customPreviewAutoFocus ? 'true' : 'false' }}"
                            title="{{ $customPreviewAutoFocus ? 'Auto-focus selection on' : 'Auto-focus selection off' }}">
                            <x-filament::icon icon="heroicon-m-cursor-arrow-rays" />
                        </button>
                    </x-slot:focusAction>
                </x-admin.live-preview>
            </div>
        </section>

        <div class="admin-visual-stage-followup">
        @include('filament.pages.partials.custom-page-workspace-controls')

        @include('filament.pages.partials.custom-page-workspace-sequence')

        @include('filament.pages.partials.custom-page-workspace-footer')
        </div>
    </x-admin.workspace>

    <x-filament-actions::modals />
</x-filament-panels::page>
