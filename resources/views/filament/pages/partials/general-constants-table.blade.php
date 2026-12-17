@php
    use App\Domain\Content\ExternalLinks;
    use App\Domain\Content\PublicLegalContent;
    use App\Domain\Content\TextConstants;
    use App\Filament\Support\AdminIcon;
    use App\Filament\Support\AdminRowAction;

    $pagination = $this->constantTable;
    $groups = $this::CONSTANT_GROUPS;
    $members = $pagination['members'];
    $filtered = filled($this->constantSearch) || $this->constantType !== 'all';
    $selectedCount = array_sum(array_map('count', $this->selectedConstantRows));
    $selectableGroups = $pagination['selectableIds'];
@endphp

<div class="admin-visual-stage-followup" data-constant-selection-workspace aria-label="{{ __('Constants') }}"
    x-data="{
        openGroups: {},
        temporaryGroups: {},
        init() {
            window.adminRememberedPresentation.connectDisclosures(this, {
                property: 'openGroups',
                key: @js('moeller.admin.general.constants.groups.'.auth()->id()),
                groups: @js(array_keys($groups)),
            })
            this.$watch('$wire.constantType', () => this.temporaryGroups = {})
            this.$watch('$wire.constantSearch', () => this.temporaryGroups = {})
        },
        groupIsOpen(group) {
            return this.temporaryGroups[group] ?? (
                $wire.constantSearch.trim() !== '' || $wire.constantType === group || this.openGroups[group] === true
            )
        },
        toggleGroup(group) {
            const expanded = ! this.groupIsOpen(group)
            this.openGroups[group] = expanded
            this.temporaryGroups[group] = expanded
        },
        revealGroups(groups) {
            groups.forEach(group => this.temporaryGroups[group] = true)
        },
    }">
    <x-admin.controls class="admin-data-controls--dashboard-responsive admin-data-controls--filters-compact"
        aria-label="General controls" metric-grid :filter-count="1">
        <x-slot:search>
            <label class="admin-data-field">
                <span>{{ __('Search') }}</span>
                <x-admin.search-input model="constantSearch" placeholder="Name, type or value" />
            </label>
        </x-slot:search>
        <x-slot:filters>
            <label class="admin-data-field">
                <span>{{ __('Type') }}</span>
                <select aria-label="{{ __('Constant type') }}"
                    x-on:change="await $wire.selectConstantType($el.value); $el.value = $wire.constantType">
                    <option value="all" @selected($this->constantType === 'all')>{{ __('Any') }}</option>
                    @foreach ($groups as $group => $title)
                        <option value="{{ $group }}" @selected($this->constantType === $group)>{{ __($title) }}</option>
                    @endforeach
                </select>
            </label>
        </x-slot:filters>
        <x-slot:reset>
            <div class="admin-data-control-group">
                <span class="admin-data-control-label">{{ __('Filter') }}</span>
                <x-admin.clear-filters wire:click="clearConstantFilters" :disabled="! $filtered" />
            </div>
        </x-slot:reset>
        <x-slot:actions>
            <div class="admin-data-control-group">
                <span class="admin-data-control-label">{{ __('General') }}</span>
                <x-admin.toolbar class="admin-editorial-actions">
                    <button class="admin-action admin-action--with-icon" type="button" wire:click="mountAction('constantsSettings')" aria-label="{{ __('Settings') }}" title="{{ __('Settings') }}">
                        <x-filament::icon :icon="AdminIcon::Settings->mini()" class="admin-action__icon" />
                        <span class="admin-action__label">{{ __('Settings') }}</span>
                    </button>
                    <button class="admin-action admin-action--with-icon" type="button" wire:click="mountAction('addConstant')" aria-label="{{ __('Add constant') }}" title="{{ __('Add constant') }}">
                        <x-filament::icon :icon="AdminIcon::Add->mini()" class="admin-action__icon" />
                        <span class="admin-action__label">{{ __('Add constant') }}</span>
                    </button>
                </x-admin.toolbar>
            </div>
        </x-slot:actions>
        <x-slot:selection>
            <div class="admin-data-control-group admin-selection" x-data="{ open: false }" x-on:keydown.escape.window="open = false">
                <div class="admin-selection__anchor">
                    <button class="admin-action admin-selection__trigger" type="button" aria-haspopup="menu"
                        x-on:click="open = !open" x-bind:aria-expanded="open"
                        aria-label="{{ __('Selected constants') }}: {{ $selectedCount }}" @disabled($selectedCount === 0)>
                        <x-admin.selection-trigger-label>{{ __('Selected') }}</x-admin.selection-trigger-label>
                    </button>
                    <div class="admin-selection__menu" x-cloak x-show="open" x-on:click.outside="open = false" role="menu">
                        @foreach (['links' => __('Delete selected links'), 'texts' => __('Delete selected texts'), 'media' => __('Delete selected media constants')] as $group => $label)
                            @if (($this->selectedConstantRows[$group] ?? []) !== [])
                                <button class="admin-action is-danger" type="button" role="menuitem"
                                    wire:click="mountAction('deleteSelectedConstants', { group: '{{ $group }}' })" x-on:click="open = false">
                                    {{ $label }}
                                </button>
                            @endif
                        @endforeach
                    </div>
                </div>
                <span class="admin-selection__count" aria-label="{{ $selectedCount }} {{ __('selected') }}">{{ $selectedCount }}</span>
            </div>
        </x-slot:selection>
    </x-admin.controls>
    <x-admin.table class="admin-table--data admin-table--no-row-hover admin-table--compact-rows">
        <table class="admin-table--six-grid admin-constants-table" aria-label="{{ __('Constants') }}">
            <colgroup>
                <col class="admin-constants-table__name-column">
                <col>
                <col class="admin-table__col-actions-two-static">
                <col class="admin-table__selection-col">
            </colgroup>
            <thead>
                <tr>
                    <th scope="col">{{ __('Group / Name') }}</th>
                    <th scope="col">{{ __('Value') }}</th>
                    <th scope="col" class="admin-table__actions"><span class="admin-row-actions-heading">{{ __('Actions') }}</span></th>
                    <th scope="col" class="admin-table__selection admin-table__selection--trailing" aria-label="{{ __('Selection') }}">
                        @include('filament.pages.partials.general-constant-selection-box', [
                            'selectionGroups' => $selectableGroups,
                            'revealSelectionGroups' => true,
                            'selectionAction' => 'toggleAllVisibleConstantGroups',
                            'selectionLabel' => __('Select all visible constants'),
                        ])
                    </th>
                </tr>
            </thead>
            @forelse ($members as $group => $groupRows)
                @php
                    $title = $groups[$group];
                @endphp
                <tbody wire:key="constant-heading-{{ $group }}">
                    <tr class="admin-constants-table__row">
                        <td>
                            <button id="constant-group-{{ $group }}" class="admin-dashboard__group-toggle" type="button"
                                x-on:click="toggleGroup(@js($group))"
                                x-bind:aria-expanded="groupIsOpen(@js($group)).toString()"
                                aria-controls="constant-rows-{{ $group }}">
                                <x-filament::icon icon="heroicon-m-chevron-right" class="admin-dashboard__group-chevron" aria-hidden="true" />
                                <strong>{{ __($title) }}</strong>
                                <span class="admin-dashboard__group-count" aria-hidden="true">{{ $pagination['counts'][$group] }}</span>
                            </button>
                        </td>
                        <td></td>
                        <td class="admin-table__actions"></td>
                        <td class="admin-table__selection admin-table__selection--trailing">
                            @if (isset($selectableGroups[$group]))
                                @include('filament.pages.partials.general-constant-selection-box', [
                                    'selectionGroups' => [$group => $selectableGroups[$group]],
                                    'revealSelectionGroups' => true,
                                    'selectionAction' => 'toggleVisibleConstantGroup', 'selectionArguments' => [$group],
                                    'selectionLabel' => __('Select all visible items in :group', ['group' => __($title)]),
                                ])
                            @endif
                        </td>
                    </tr>
                </tbody>
                <tbody id="constant-rows-{{ $group }}" aria-labelledby="constant-group-{{ $group }}"
                    x-bind:hidden="!groupIsOpen(@js($group))" x-cloak wire:key="constant-rows-{{ $group }}">
                    @foreach ($groupRows as $row)
                        @php
                            $fixed = $row['fixed'];
                            $isLegal = $group === 'legal';
                            $isFavicon = $row['id'] === 'favicon_media_asset_id';
                            $legalExpanded = $isLegal && $this->legalEditorOpen && $this->legalTab === $row['id'];
                            $quickActive = $this->inlineConstantId === $row['id'];
                            $richExpanded = $quickActive && $row['type'] === 'rich-text';
                            $expanded = $legalExpanded || $richExpanded;
                            $selected = ! $fixed && in_array($row['id'], $this->selectedConstantRows[$group] ?? [], true);
                        @endphp
                        <tr wire:key="constant-{{ $row['id'] }}" data-constant-id="{{ $row['id'] }}"
                            @class(['admin-constants-table__row', 'admin-table__row--expanded' => $expanded, 'is-selected' => $selected])>
                            <td>
                                <div class="admin-table__identity admin-table__identity--ellipsis-meta admin-constants-table__member-identity">
                                    @if ($fixed)
                                        <strong>{{ $row['name'] }}</strong>
                                    @else
                                        @include('filament.pages.partials.general-constant-cell', [
                                            'id' => $row['id'], 'field' => 'name', 'value' => $row['name'], 'fixed' => false,
                                            'label' => __('Name').': '.$row['name'], 'maxLength' => 120, 'icon' => $row['icon'] ?? null, 'iconColor' => $row['icon_color'] ?? null,
                                            'iconUrl' => $row['icon_url'] ?? null,
                                        ])
                                        <small>{{ __(($group === 'links' ? ExternalLinks::TYPES : TextConstants::TYPES)[$row['type']]) }}</small>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if ($isLegal)
                                    <div class="admin-constants-table__localized-value">
                                        <div class="admin-constants-table__locale-control">
                                            <span class="admin-constants-table__locale-label" aria-hidden="true">
                                                <x-admin.language-flag :locale="$row['locale']" />
                                                <span class="admin-constants-table__locale-code">{{ strtoupper($row['locale']) }}</span>
                                            </span>
                                            <select class="admin-inline-select admin-inline-select--bare" aria-label="{{ __('Language: :section', ['section' => $row['name']]) }}"
                                                x-on:change="$el.value = await $wire.selectLegalRowLocale('{{ $row['id'] }}', $el.value)"
                                                wire:loading.attr="disabled" wire:target="selectLegalRowLocale">
                                                @foreach (['en', 'de', 'es', 'fr'] as $code)
                                                    <option value="{{ $code }}" title="{{ PublicLegalContent::LOCALES[$code] }}" @selected($row['locale'] === $code)>{{ strtoupper($code) }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <button class="admin-table__inline-edit-trigger" type="button"
                                            wire:click="selectLegalPane('{{ $row['id'] }}')" aria-expanded="{{ $legalExpanded ? 'true' : 'false' }}"
                                            aria-label="{{ __('Quick edit :name', ['name' => $row['name']]) }}">
                                            <span>{{ $row['value'] !== '' ? $row['value'] : '—' }}</span>
                                        </button>
                                    </div>
                                @elseif ($isFavicon)
                                    <div wire:key="inline-favicon-{{ $row['assetId'] ?? 'none' }}">
                                        {{ $getChildSchema()->getComponent(static fn ($component): bool => $component->getKey(isAbsolute: false) === 'inline-favicon') }}
                                    </div>
                                @elseif ($quickActive && $group === 'media')
                                    <div wire:key="quick-media-{{ $row['id'] }}" x-data
                                        x-init="$nextTick(() => $el.querySelector('[role=combobox]')?.click())">
                                        {{ $getChildSchema()->getComponent(static fn ($component): bool => $component->getKey(isAbsolute: false) === 'inline-constant-editor') }}
                                    </div>
                                @elseif (! $fixed && ($group === 'media' || $row['type'] === 'rich-text'))
                                    <button class="admin-table__inline-edit-trigger" type="button"
                                        wire:click="selectInlineConstant('{{ $row['id'] }}')" aria-expanded="{{ $richExpanded ? 'true' : 'false' }}"
                                        aria-label="{{ __('Quick edit :name', ['name' => $row['name']]) }}"><span>{{ $row['value'] ?: '—' }}</span></button>
                                @else
                                    @include('filament.pages.partials.general-constant-cell', [
                                        'id' => $row['id'], 'field' => $group === 'links' ? 'url' : 'value',
                                        'value' => $group === 'links' ? $row['url'] : $row['value'], 'fixed' => $fixed,
                                        'label' => $fixed ? $row['name'] : __($group === 'links' ? 'Link address' : 'Value').': '.$row['name'],
                                        'maxLength' => $fixed ? $row['maxLength'] : 2048,
                                        'valuePlaceholder' => $row['valuePlaceholder'] ?? null,
                                    ])
                                @endif
                            </td>
                            <td class="admin-table__actions">
                                <x-admin.toolbar class="admin-row-actions admin-row-actions--canonical admin-row-actions--stable admin-row-actions--two-static admin-row-actions--edit-secondary">
                                    @if ($isLegal)
                                        <x-admin.row-action :action="AdminRowAction::Edit" wire:click="mountAction('editLegalConstant', { pane: '{{ $row['id'] }}' })" aria-label="{{ __('Edit') }} {{ $row['name'] }}" />
                                    @elseif ($isFavicon)
                                        <x-admin.row-action :action="AdminRowAction::Edit" wire:click="mountAction('editFavicon')" aria-label="{{ __('Edit Favicon') }}" />
                                    @elseif ($fixed)
                                        <x-admin.row-action :action="AdminRowAction::Edit" wire:click="mountAction('editFixedConstant', { id: '{{ $row['id'] }}' })" aria-label="{{ __('Edit') }} {{ $row['name'] }}" />
                                    @else
                                        <x-admin.row-action :action="AdminRowAction::Edit" wire:click="mountAction('editConstant', { id: '{{ $row['id'] }}' })" aria-label="{{ __('Edit') }} {{ $row['name'] }}" />
                                        <x-admin.row-action :action="AdminRowAction::Delete" wire:click="mountAction('deleteConstant', { id: '{{ $row['id'] }}' })" aria-label="{{ __('Delete') }} {{ $row['name'] }}" />
                                    @endif
                                </x-admin.toolbar>
                            </td>
                            <td class="admin-table__selection admin-table__selection--trailing">
                                @unless ($fixed)
                                    @include('filament.pages.partials.general-constant-selection-box', [
                                        'selectionGroups' => [$group => [$row['id']]],
                                        'selectionAction' => 'toggleConstantSelection', 'selectionArguments' => [$group, $row['id']],
                                        'selectionLabel' => __('Select :name', ['name' => $row['name']]),
                                    ])
                                @endunless
                            </td>
                        </tr>
                        @if ($legalExpanded)
                            <tr class="admin-table__row-continuation" wire:key="legal-constant-editor-{{ $row['id'] }}-{{ $this->legalLanguage }}">
                                <td colspan="4">
                                    {{ $getChildSchema()->getComponent(static fn ($component): bool => $component->getKey(isAbsolute: false) === 'legal-editor') }}
                                </td>
                            </tr>
                        @elseif ($richExpanded)
                            <tr class="admin-table__row-continuation" wire:key="inline-constant-editor-{{ $row['id'] }}">
                                <td colspan="4" class="general-legal-editor" x-data
                                    x-on:artist-rich-editor-commit.stop="$wire.persistInlineConstantRichText('{{ $row['id'] }}')">
                                    {{ $getChildSchema()->getComponent(static fn ($component): bool => $component->getKey(isAbsolute: false) === 'inline-constant-editor') }}
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            @empty
                <tbody>
                    <tr><td colspan="4"><x-admin.empty-state minimal :title="__('No matching constants')" /></td></tr>
                </tbody>
            @endforelse
        </table>
    </x-admin.table>
    <x-admin.add-row wire:click="mountAction('addConstant')">{{ __('Add constant') }}</x-admin.add-row>
    <x-admin.pager
        :start="$pagination['start']"
        :end="$pagination['end']"
        :total="$pagination['total']"
        :page="$pagination['page']"
        :pages="$pagination['pages']"
        :page-size="$this->constantPageSize"
        page-size-wire-action="setConstantPageSize"
        page-size-aria-label="Constants per page"
        previous-wire-action="moveConstantPage(-1)"
        next-wire-action="moveConstantPage(1)"
        aria-label="Constants pagination"
    />
</div>
