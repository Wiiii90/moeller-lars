<x-filament-panels::page>
    <x-admin.workspace title="Activity" class="activity-workspace">
        @php
            $activityBaseUrl = \App\Filament\Pages\Activity::getUrl();
            $currentQuery = [
                'view' => $viewMode === 'commits' ? 'commits' : null,
                'search' => $search,
                'area' => $area,
                'family' => $family,
                'calendar_year' => $calendarYear,
                'calendar_date' => $activeDate,
                'hour' => $activeHour,
                'per_page' => $perPage,
            ];
            $activityUrl = static function (array $values = []) use ($currentQuery, $activityBaseUrl): string {
                $query = array_filter(
                    array_replace($currentQuery, $values),
                    static fn (mixed $value): bool => $value !== null && $value !== '',
                );

                return $activityBaseUrl.($query === [] ? '' : '?'.http_build_query($query));
            };
            $liveCommit = $publicationContext['latest'];
            $calendarYearUrl = static fn (int $year): string => $activityUrl([
                'calendar_year' => $year,
                'calendar_date' => null,
                'page' => null,
                'commits_page' => null,
            ]);
            $calendarDateUrl = static fn (string $date): string => $activityUrl([
                'calendar_year' => $calendarYear,
                'calendar_date' => $date,
                'page' => null,
                'commits_page' => null,
            ]);
            $hourUrls = [];
            foreach (range(0, 23) as $hour) {
                $hourUrls[$hour] = $activityUrl([
                    'calendar_year' => $calendarYear,
                    'calendar_date' => $selectedCalendarDate,
                    'hour' => $hour,
                    'page' => null,
                    'commits_page' => null,
                ]);
            }
            $visiblePublicationGroups = array_slice($publicationContext['staged_groups'], 0, 4);
            $hiddenPublicationGroups = max(0, count($publicationContext['staged_groups']) - count($visiblePublicationGroups));
            $resetUrl = $activityUrl([
                'search' => null,
                'area' => null,
                'family' => null,
                'calendar_date' => null,
                'hour' => null,
                'page' => null,
                'commits_page' => null,
            ]);

            $visibleActivityIds = array_values(array_map(
                static fn (array $event): int => (int) $event['id'],
                $activity,
            ));
            $visibleCommitIds = array_values(array_map(
                static fn (array $commit): int => (int) $commit['id'],
                $commits,
            ));
            $selectedIds = $viewMode === 'commits' ? $selectedCommitIds : $selectedActivityIds;
            $selectedCount = count($selectedIds);
            $selectedActivityUndoCount = count(array_filter(
                $activity,
                static fn (array $event): bool => in_array((int) $event['id'], $selectedActivityIds, true)
                    && is_array($event['undo'] ?? null),
            ));
            $selectedCommit = $selectedCount === 1 && $viewMode === 'commits'
                ? collect($commits)->first(
                    static fn (array $commit): bool => (int) $commit['id'] === (int) $selectedCommitIds[0],
                )
                : null;
            $selectedCommitCanRestore = is_array($selectedCommit) && ($selectedCommit['can_restore'] ?? false) === true;
            $selectedCommitCanRevert = is_array($selectedCommit) && ($selectedCommit['can_revert'] ?? false) === true;
        @endphp

        <x-admin.metrics :columns="6" class="activity-status-metrics admin-metrics--six-state" aria-label="Activity statistics">
            @foreach ($workspaceMetrics as $metric)
                @php
                    $metricRole = match ($metric['label']) {
                        'Changes' => 'changes',
                        'Commits' => 'commits',
                        'Committed changes' => 'committed',
                        'Active days' => 'active-days',
                        'Pending' => 'pending',
                        'Latest' => 'latest',
                        default => 'secondary',
                    };
                @endphp
                <x-admin.metric class="activity-metric activity-metric--{{ $metricRole }}" :label="$metric['label']" :value="$metric['value']" :description="$metric['description']" />
            @endforeach
        </x-admin.metrics>

        <section class="activity-atlas" aria-label="Activity timeline">
            <div class="activity-atlas__grid admin-visual-stage admin-focus-stage" aria-label="Activity timeline">
                <x-admin.stage-switcher
                    storage-key="admin-stage.activity"
                    default-pane="clock"
                    :panes="['calendar' => 'Calendar', 'clock' => 'Clock', 'publication' => 'Publication']"
                    aria-label="Activity stage"
                />

                <div class="activity-atlas__visual admin-visual-stage__pane">
                    <div class="activity-atlas__view activity-calendar" data-admin-stage-pane="calendar" data-admin-stage-slot="1">
                        <div class="activity-calendar__header">
                            <div class="activity-calendar__year-nav" aria-label="Calendar year">
                                @if ($calendarPreviousYear !== null)
                                    <a
                                        class="admin-icon-action"
                                        href="{{ $calendarYearUrl($calendarPreviousYear) }}"
                                        wire:navigate
                                        aria-label="Previous year"
                                        title="Previous year"
                                    ><x-filament::icon :icon="\App\Filament\Support\AdminIcon::Previous->mini()" /></a>
                                @else
                                    <span class="admin-icon-action is-disabled" aria-hidden="true"><x-filament::icon :icon="\App\Filament\Support\AdminIcon::Previous->mini()" /></span>
                                @endif

                                <strong>{{ $calendarYear }}</strong>

                                @if ($calendarNextYear !== null)
                                    <a
                                        class="admin-icon-action"
                                        href="{{ $calendarYearUrl($calendarNextYear) }}"
                                        wire:navigate
                                        aria-label="Next year"
                                        title="Next year"
                                    ><x-filament::icon :icon="\App\Filament\Support\AdminIcon::Next->mini()" /></a>
                                @else
                                    <span class="admin-icon-action is-disabled" aria-hidden="true"><x-filament::icon :icon="\App\Filament\Support\AdminIcon::Next->mini()" /></span>
                                @endif
                            </div>
                        </div>

                        <div class="activity-calendar__bands" role="grid" aria-label="Daily {{ $timelineItemLabel }} density for {{ $calendarYear }}">
                            @foreach ($calendarBands as $band)
                                @php
                                    $bandDays = array_merge([], ...$band);
                                    $monthMarkers = [];
                                    foreach ($band as $weekIndex => $week) {
                                        foreach ($week as $day) {
                                            if ($day === null || substr($day['date'], -2) !== '01') {
                                                continue;
                                            }
                                            $monthMarkers[] = [
                                                'week' => $weekIndex + 1,
                                                'label' => \Carbon\CarbonImmutable::parse($day['date'])->format('M'),
                                            ];
                                        }
                                    }
                                @endphp
                                <div class="activity-calendar__band" style="--activity-calendar-weeks: {{ count($band) }};">
                                    <span class="activity-calendar__month-spacer" aria-hidden="true"></span>
                                    <div class="activity-calendar__months" aria-hidden="true">
                                        @foreach ($monthMarkers as $month)
                                            <span style="grid-column: {{ $month['week'] }};">{{ $month['label'] }}</span>
                                        @endforeach
                                    </div>
                                    <div class="activity-calendar__weekdays" aria-hidden="true">
                                        @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                                            <span>{{ $weekday }}</span>
                                        @endforeach
                                    </div>
                                    <div class="activity-calendar__cells">
                                        @foreach ($bandDays as $day)
                                            @if ($day === null)
                                                <span class="activity-calendar__day is-outside" aria-hidden="true"></span>
                                            @elseif ($day['future'])
                                                <span
                                                    class="activity-calendar__day is-level-0 is-future"
                                                    aria-label="{{ $day['label'] }}"
                                                    title="{{ $day['label'] }}"
                                                ></span>
                                            @else
                                                <a
                                                    class="activity-calendar__day is-level-{{ $day['level'] }} {{ $day['selected'] ? 'is-selected' : '' }} {{ $day['filtered'] ? 'is-filtered' : '' }} {{ $day['today'] ? 'is-today' : '' }}"
                                                    href="{{ $calendarDateUrl($day['date']) }}"
                                                    wire:navigate
                                                    role="gridcell"
                                                    aria-current="{{ $day['filtered'] ? 'date' : 'false' }}"
                                                    aria-label="Filter {{ $day['label'] }}: {{ $day['count'] }} {{ $timelineItemLabel }}"
                                                    title="{{ $day['label'] }} · {{ $day['count'] }} {{ $timelineItemLabel }}"
                                                ></a>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="activity-calendar__legend" aria-hidden="true">
                            <span>{{ __('Less') }}</span>
                            @foreach (range(0, 4) as $level)
                                <i class="activity-calendar__day is-level-{{ $level }}"></i>
                            @endforeach
                            <span>{{ __('More') }}</span>
                        </div>
                    </div>

                    <x-admin.activity-clock-visual
                        class="activity-atlas__view"
                        :activity="$clockActivity"
                        :peak-count="$clockPeakCount"
                        :peak-hour="$clockPeakHour"
                        :selected-hour="$activeHour"
                        :hour-urls="$hourUrls"
                        :caption-label="$selectedCalendarLabel"
                        :aria-context="$timelineItemLabel.' distribution for '.$selectedCalendarLabel"
                        data-admin-stage-pane="clock" data-admin-stage-slot="2"
                    />
                </div>

                <aside class="activity-publication admin-visual-stage__pane" data-admin-stage-pane="publication" data-admin-stage-slot="3" aria-label="Next publication">
                    <header class="activity-publication__header">
                        <strong>{{ __('Next publication') }}</strong>
                    </header>

                    <div class="activity-publication__staged">
                        <span>{{ __('Pending changes') }}</span>
                        <strong>{{ \App\Domain\Content\RegionalFormats::adminNumber($publicationContext['staged']) }}</strong>
                        <small>
                            Working state compared with the current live snapshot
                            @if ($publicationContext['current_activities'] > 0)
                                · {{ \App\Domain\Content\RegionalFormats::adminNumber($publicationContext['current_activities']) }} current activities
                            @endif
                        </small>
                    </div>

                    @if ($visiblePublicationGroups !== [])
                        <div class="activity-publication__recent activity-publication__groups">
                            <span>{{ __('What will publish') }}</span>
                            @foreach ($visiblePublicationGroups as $group)
                                <article>
                                    <div>
                                        <strong>{{ $group['area'] }}</strong>
                                        <span>{{ \App\Domain\Content\RegionalFormats::adminNumber($group['count']) }}</span>
                                    </div>
                                    <small>{{ $group['entity'] }}</small>
                                </article>
                            @endforeach
                            @if ($hiddenPublicationGroups > 0)
                                <small>+ {{ \App\Domain\Content\RegionalFormats::adminNumber($hiddenPublicationGroups) }} more group{{ $hiddenPublicationGroups === 1 ? '' : 's' }}</small>
                            @endif
                        </div>
                    @endif

                    <div class="activity-publication__readiness is-{{ $publicationContext['preflight']['status'] }}">
                        <span>{{ __('Preflight') }}</span>
                        <strong>{{ $publicationContext['preflight']['label'] }}</strong>
                        @foreach (array_slice($publicationContext['preflight']['blockers'], 0, 2) as $blocker)
                            <small>{{ $blocker }}</small>
                        @endforeach
                    </div>

                    @if ($liveCommit)
                        <div class="activity-publication__latest">
                            <span>{{ __('Current live version') }}</span>
                            <strong>{{ $liveCommit['short_hash'] ?? '#'.$liveCommit['id'] }} · {{ $liveCommit['when'] }}</strong>
                            <small>{{ \App\Domain\Content\RegionalFormats::adminNumber($liveCommit['change_count']) }} changes · {{ $liveCommit['timestamp'] }}</small>
                            <p title="{{ $liveCommit['message'] ?? 'No commit message' }}">{{ $liveCommit['message'] ?? 'No commit message' }}</p>
                        </div>
                    @else
                        <div class="activity-publication__latest is-empty">
                            <span>{{ __('Current live version') }}</span>
                            <strong>{{ __('No commits yet') }}</strong>
                        </div>
                    @endif

                    <div class="activity-publication__actions">
                        <x-admin.toolbar>
                            @if ($publicationContext['staged'] > 0)
                                <button class="admin-action admin-action--with-icon" type="button" wire:click="openPublicationReview">
                                    <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Details->mini()" class="admin-action__icon" />
                                    <span class="admin-action__label">{{ __('Review changes') }}</span>
                                </button>
                                <button class="admin-action admin-action--with-icon" type="button" wire:click="mountAction('resetStagedChanges')">
                                    <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Undo->mini()" class="admin-action__icon" />
                                    <span class="admin-action__label">{{ __('Reset') }}</span>
                                </button>
                            @endif
                            <button
                                class="admin-action admin-action--with-icon"
                                type="button"
                                x-data
                                x-on:click="$dispatch('publication-commit')"
                                @disabled($publicationContext['staged'] < 1 || $publicationContext['preflight']['status'] !== 'ready')
                            >
                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Commit->mini()" class="admin-action__icon" />
                                <span class="admin-action__label">{{ __('Commit') }}</span>
                            </button>
                        </x-admin.toolbar>
                    </div>
                </aside>
            </div>

            <div class="admin-visual-stage-followup">
                <x-admin.controls class="activity-workspace__controls admin-data-controls--dashboard-responsive" aria-label="Activity controls" metric-grid :filter-count="4" :search-span="2">
                    <x-slot:search>
                        <label class="admin-data-field activity-control--search">
                            <span>{{ __('Search') }}</span>
                            <x-admin.search-input
                                model="search"
                                name="search"
                                placeholder="Change, actor, hash or message"
                            />
                        </label>
                    </x-slot:search>

                    <x-slot:filters>
                        <label class="admin-data-field activity-control--area">
                            <span>{{ __('Area') }}</span>
                            <select wire:model.live="areaFilter">
                                <option value="">{{ __('All areas') }}</option>
                                @foreach ($areaOptions as $value => $label)
                                    <option value="{{ $value }}" @selected($area === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="admin-data-field activity-control--type">
                            <span>{{ __('Type') }}</span>
                            <select wire:model.live="familyFilter">
                                <option value="">{{ __('All changes') }}</option>
                                @foreach ($familyOptions as $value => $label)
                                    <option value="{{ $value }}" @selected($family === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="admin-data-field activity-control--date">
                            <span>{{ __('Date') }}</span>
                            <input
                                type="date"
                                wire:model.live="dateFilter"
                                min="2000-01-01"
                                max="{{ $todayDate }}"
                            >
                        </label>
                        <label class="admin-data-field activity-control--time">
                            <span>{{ __('Time') }}</span>
                            <select wire:model.live="hourFilter">
                                <option value="">{{ __('All times') }}</option>
                                @foreach (range(0, 23) as $hour)
                                    <option value="{{ $hour }}" @selected($activeHour === $hour)>{{ str_pad((string) $hour, 2, '0', STR_PAD_LEFT) }}:00–{{ str_pad((string) (($hour + 1) % 24), 2, '0', STR_PAD_LEFT) }}:00</option>
                                @endforeach
                            </select>
                        </label>
                    </x-slot:filters>

                    <x-slot:reset>
                        <div class="admin-data-control-group activity-control--reset">
                            <span class="admin-data-control-label">{{ __('Filter') }}</span>
                            <x-admin.clear-filters
                                :href="$resetUrl"
                                wire:navigate
                                aria-label="Clear activity filters"
                                :disabled="trim($search) === '' && $areaFilter === '' && $familyFilter === '' && $dateFilter === '' && $hourFilter === ''"
                            />
                        </div>
                    </x-slot:reset>

                    <x-slot:actions>
                        <div class="admin-data-control-group activity-control--view">
                            <span class="admin-data-control-label">{{ __('View') }}</span>
                            <div class="admin-toolbar admin-editorial-actions" role="group" aria-label="Activity table view">
                                <button
                                    class="admin-action admin-action--with-icon {{ $viewMode === 'activity' ? 'is-primary' : '' }}"
                                    type="button"
                                    wire:click="setViewMode('activity')"
                                    wire:loading.attr="disabled"
                                    wire:target="setViewMode"
                                    aria-label="Activity events"
                                    aria-pressed="{{ $viewMode === 'activity' ? 'true' : 'false' }}"
                                >
                                    <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Activity->mini()" class="admin-action__icon" />
                                    <span class="admin-action__label">{{ __('Activity') }}</span>
                                </button>
                                <button
                                    class="admin-action admin-action--with-icon {{ $viewMode === 'commits' ? 'is-primary' : '' }}"
                                    type="button"
                                    wire:click="setViewMode('commits')"
                                    wire:loading.attr="disabled"
                                    wire:target="setViewMode"
                                    aria-label="Commits"
                                    aria-pressed="{{ $viewMode === 'commits' ? 'true' : 'false' }}"
                                >
                                    <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Commit->mini()" class="admin-action__icon" />
                                    <span class="admin-action__label">{{ __('Commits') }}</span>
                                </button>
                            </div>
                        </div>
                    </x-slot:actions>

                    <x-slot:selection>
                        <div
                            class="admin-data-control-group admin-selection activity-control--selection"
                            x-data="{ open: false }"
                            x-on:click.outside="open = false"
                            x-on:keydown.escape.window="open = false"
                        >
                            <span class="admin-data-control-label">{{ __('Selection') }}</span>
                            <div class="admin-selection__anchor">
                                <button
                                    class="admin-action admin-selection__trigger"
                                    type="button"
                                    x-on:click="open = ! open"
                                    x-bind:aria-expanded="open.toString()"
                                    aria-haspopup="menu"
                                    aria-label="Selected {{ $viewMode === 'commits' ? 'commits' : 'activity events' }}: {{ $selectedCount }}"
                                    @disabled($selectedCount === 0)
                                >
                                    <x-admin.selection-trigger-label>{{ __('Selected') }}</x-admin.selection-trigger-label>
                                </button>

                                <div class="admin-selection__menu" role="menu" x-show="open" x-cloak>
                                    <button class="admin-action" type="button" role="menuitem" wire:click="openSelectedDetails" x-on:click="open = false" @disabled($selectedCount !== 1)>{{ __('Details selected') }}</button>

                                    @if ($viewMode === 'activity')
                                        <button
                                            class="admin-action"
                                            type="button"
                                            role="menuitem"
                                            wire:click="mountAction('undoSelectedActivity')"
                                            x-on:click="open = false"
                                            @disabled($selectedActivityUndoCount === 0)
                                        >{{ __('Undo selected') }}</button>
                                    @else
                                        <button
                                            class="admin-action"
                                            type="button"
                                            role="menuitem"
                                            wire:click="mountAction('restoreSelectedCommit')"
                                            x-on:click="open = false"
                                            @disabled(! $selectedCommitCanRestore)
                                        >{{ __('Restore selected') }}</button>
                                        <button
                                            class="admin-action"
                                            type="button"
                                            role="menuitem"
                                            wire:click="mountAction('revertSelectedCommit')"
                                            x-on:click="open = false"
                                            @disabled(! $selectedCommitCanRevert)
                                        >{{ __('Revert selected') }}</button>
                                    @endif

                                    <button class="admin-action" type="button" role="menuitem" wire:click="clearSelection" x-on:click="open = false" @disabled($selectedCount === 0)>{{ __('Clear selection') }}</button>
                                </div>
                            </div>
                            <span class="admin-selection__count" aria-label="{{ $selectedCount }} selected">{{ $selectedCount }}</span>
                        </div>
                    </x-slot:selection>
                </x-admin.controls>
            </div>
        </section>

        @if ($viewMode === 'activity')
            <x-admin.table class="admin-table--data activity-workspace__table activity-events-table" wire:key="activity-events-table">
                <table class="admin-table--six-grid">
                    <colgroup>
                        <col class="activity-col--change">
                        <col class="activity-col--who admin-table__yield--compact">
                        <col class="activity-col--when admin-table__yield--small">
                        <col class="activity-col--target admin-table__yield--small">
                        <col class="activity-col--area admin-table__yield--minimal">
                        <col class="activity-col--type admin-table__yield--minimal">
                        <col class="activity-col--publication admin-table__yield--compact">
                        <col class="activity-col--actions">
                        <col class="admin-table__selection-col">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col" class="activity-col--change">{{ __('Change') }}</th>
                            <th scope="col" class="activity-col--who admin-table__yield--compact">{{ __('Who') }}</th>
                            <th scope="col" class="activity-col--when admin-table__yield--small">{{ __('When') }}</th>
                            <th scope="col" class="activity-col--target admin-table__yield--small">{{ __('Target') }}</th>
                            <th scope="col" class="activity-col--area admin-table__yield--minimal">{{ __('Area') }}</th>
                            <th scope="col" class="activity-col--type admin-table__yield--minimal">{{ __('Type') }}</th>
                            <th scope="col" class="activity-col--publication admin-table__yield--compact">{{ __('Publication') }}</th>
                            <th scope="col" class="admin-table__actions"><span class="admin-row-actions-heading">{{ __('Actions') }}</span></th>
                            <th scope="col" class="admin-table__selection admin-table__selection--trailing">
                                <input
                                    type="checkbox"
                                    x-data="{}"
                                    wire:click.prevent='toggleVisibleActivitySelection(@json($visibleActivityIds))'
                                    x-effect="
                                        const visibleIds = @js($visibleActivityIds);
                                        const selectedIds = $wire.selectedActivityIds.map(Number);
                                        const selectedVisible = visibleIds.filter((id) => selectedIds.includes(id)).length;
                                        $el.checked = visibleIds.length > 0 && selectedVisible === visibleIds.length;
                                        $el.indeterminate = selectedVisible > 0 && selectedVisible < visibleIds.length;
                                        $el.setAttribute('aria-checked', $el.indeterminate ? 'mixed' : ($el.checked ? 'true' : 'false'));
                                    "
                                    @disabled($visibleActivityIds === [])
                                    aria-label="Toggle selection for visible activity events"
                                >
                            </th>
                        </tr>
                    </thead>
                    @forelse ($activityGroups as $group)
                        @php
                            $members = $group['items'];
                            $first = $members[0];
                            $isGroup = count($members) > 1;
                            $memberIds = array_map(static fn (array $event): int => (int) $event['id'], $members);
                            $allSelected = count(array_intersect($memberIds, $selectedActivityIds)) === count($memberIds);
                        @endphp
                        <tbody wire:key="activity-group-{{ $group['key'] }}" x-data="{ expanded: false }">
                            @if ($isGroup)
                                <tr @class(['activity-group-row', 'is-selected' => $allSelected])>
                                    <td class="activity-change-cell">
                                        <button class="admin-dashboard__group-toggle" type="button"
                                            x-on:click="expanded = ! expanded"
                                            x-bind:aria-expanded="expanded.toString()"
                                            aria-label="Expand or collapse {{ count($members) }} activity changes in {{ $first['target'] }}">
                                            <x-filament::icon icon="heroicon-m-chevron-right" class="admin-dashboard__group-chevron" />
                                            <strong>{{ $first['edit_group_title'] }}</strong>
                                            <span class="admin-dashboard__group-count">{{ count($members) }}</span>
                                        </button>
                                        <small class="admin-responsive-meta admin-responsive-meta--small" title="{{ $first['target'] }}">{{ $first['target'] }} · {{ $first['timestamp'] }}</small>
                                    </td>
                                    <td class="activity-who-cell activity-col--who admin-table__yield--compact"><strong>{{ $first['actor'] }}</strong></td>
                                    <td class="activity-when-cell activity-col--when admin-table__yield--small">
                                        <time title="{{ $first['timestamp'] }}">{{ $first['when'] }}</time>
                                        <small>{{ $first['timestamp'] }}</small>
                                    </td>
                                    <td class="activity-target-cell activity-col--target admin-table__yield--small"><strong>{{ $first['target'] }}</strong></td>
                                    <td class="activity-area-cell activity-col--area admin-table__yield--minimal"><span>{{ $first['area'] }}</span></td>
                                    <td class="activity-type-cell activity-col--type admin-table__yield--minimal"><span>{{ $first['type'] }}</span></td>
                                    <td class="activity-publication-cell activity-col--publication admin-table__yield--compact">
                                        <span class="admin-status">{{ __('Staged') }}</span>
                                    </td>
                                    <td class="admin-table__actions activity-actions-cell">
                                        <x-admin.toolbar class="admin-row-actions admin-row-actions--canonical admin-row-actions--stable admin-row-actions--two-static activity-row-actions">
                                            <button class="admin-action" type="button"
                                                x-on:click="expanded = ! expanded"
                                                x-bind:aria-expanded="expanded.toString()">
                                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Details->mini()" class="admin-action__icon" />
                                                <span class="admin-action__label">{{ __('Details') }}</span>
                                            </button>
                                            <button class="admin-action" type="button" disabled aria-label="Undo individual changes after expanding the group">
                                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Undo->mini()" class="admin-action__icon" />
                                                <span class="admin-action__label">{{ __('Undo') }}</span>
                                            </button>
                                        </x-admin.toolbar>
                                    </td>
                                    <td class="admin-table__selection admin-table__selection--trailing">
                                        <input type="checkbox"
                                            aria-label="Toggle selection for {{ count($members) }} grouped activity events"
                                            x-data="{}"
                                            wire:click.prevent='toggleVisibleActivitySelection(@json($memberIds))'
                                            x-effect="
                                                const ids = @js($memberIds);
                                                const selected = $wire.selectedActivityIds.map(Number);
                                                const count = ids.filter((id) => selected.includes(id)).length;
                                                $el.checked = count === ids.length;
                                                $el.indeterminate = count > 0 && count < ids.length;
                                                $el.setAttribute('aria-checked', $el.indeterminate ? 'mixed' : ($el.checked ? 'true' : 'false'));
                                            ">
                                    </td>
                                </tr>
                            @endif
                            @foreach ($members as $event)
                                <tr
                                    @class(['activity-group-member' => $isGroup, 'is-selected' => in_array((int) $event['id'], $selectedActivityIds, true)])
                                    @if ($isGroup) x-show="expanded" x-cloak @endif
                                >
                                <td class="activity-change-cell" title="{{ $event['change'] }}{{ $event['details'] ? ': '.$event['details'] : '' }}">
                                    <strong>{{ $event['change'] }}</strong>
                                    <small class="admin-responsive-meta">{{ $event['actor'] }} · {{ ucfirst($event['publication_status']) }}</small>
                                    <small class="admin-responsive-meta admin-responsive-meta--minimal">{{ $event['area'] }} · {{ $event['type'] }}</small>
                                    <small class="admin-responsive-meta admin-responsive-meta--small" title="{{ $event['target'] }} · {{ $event['timestamp'] }}">{{ $event['target'] }} · {{ $event['timestamp'] }}</small>
                                </td>
                                <td class="activity-who-cell activity-col--who admin-table__yield--compact" title="{{ $event['actor'] }}"><strong>{{ $event['actor'] }}</strong></td>
                                <td class="activity-when-cell activity-col--when admin-table__yield--small">
                                    <time datetime="{{ str_replace(' ', 'T', $event['timestamp']) }}" title="{{ $event['timestamp'] }}">{{ $event['when'] }}</time>
                                    <small>{{ $event['timestamp'] }}</small>
                                </td>
                                <td class="activity-target-cell activity-col--target admin-table__yield--small" title="{{ $event['target'] }}"><strong>{{ $event['target'] }}</strong></td>
                                <td class="activity-area-cell activity-col--area admin-table__yield--minimal"><span>{{ $event['area'] }}</span></td>
                                <td class="activity-type-cell activity-col--type admin-table__yield--minimal"><span>{{ $event['type'] }}</span></td>
                                <td class="activity-publication-cell activity-col--publication admin-table__yield--compact">
                                    @if ($event['publication_status'] === 'committed')
                                        <div class="activity-publication-cell__stack" title="Commit {{ $event['checkpoint_short_hash'] ?? '#'.$event['checkpoint_id'] }} · {{ $event['checkpoint_at'] }}{{ $event['checkpoint_message'] ? ' · '.$event['checkpoint_message'] : '' }}">
                                            <span class="admin-status is-published">{{ __('Committed') }}</span>
                                            <code>{{ $event['checkpoint_short_hash'] ?? '#'.$event['checkpoint_id'] }}</code>
                                        </div>
                                    @elseif ($event['publication_status'] === 'staged')
                                        <span class="admin-status" title="Current Activity; closes with the next Commit">{{ __('Staged') }}</span>
                                    @else
                                        <span class="activity-publication-cell__empty" aria-label="No publication state">—</span>
                                    @endif
                                </td>
                                <td class="admin-table__actions activity-actions-cell">
                                    <x-admin.toolbar class="admin-row-actions admin-row-actions--canonical admin-row-actions--stable admin-row-actions--two-static activity-row-actions">
                                        <button class="admin-action" type="button" wire:click="mountAction('activityDetails', { id: {{ $event['id'] }} })">
                                            <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Details->mini()" class="admin-action__icon" />
                                            <span class="admin-action__label">{{ __('Details') }}</span>
                                        </button>
                                        @if (is_array($event['undo'] ?? null))
                                            <button
                                                class="admin-action"
                                                type="button"
                                                wire:click="mountAction('undoActivity', { id: {{ $event['id'] }} })"
                                            >
                                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Undo->mini()" class="admin-action__icon" />
                                                <span class="admin-action__label">{{ __('Undo') }}</span>
                                            </button>
                                        @else
                                            <button class="admin-action" type="button" disabled aria-label="Undo unavailable">
                                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Undo->mini()" class="admin-action__icon" />
                                                <span class="admin-action__label">{{ __('Undo') }}</span>
                                            </button>
                                        @endif
                                    </x-admin.toolbar>
                                </td>
                                <td class="admin-table__selection admin-table__selection--trailing">
                                    <input
                                        type="checkbox"
                                        wire:click="toggleActivitySelection({{ $event['id'] }})"
                                        x-bind:checked="$wire.selectedActivityIds.map(Number).includes({{ (int) $event['id'] }})"
                                        aria-label="Toggle selection for activity event {{ $event['id'] }}"
                                    >
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    @empty
                        <tbody>
                            <tr>
                                <td class="admin-table__empty-cell" colspan="9">
                                    @if ($activitySourceExists)
                                        <x-admin.empty-state title="No matches" minimal>
                                            <x-slot:actions><x-admin.clear-filters :href="$resetUrl" wire:navigate label="Clear filters" /></x-slot:actions>
                                        </x-admin.empty-state>
                                    @else
                                        <x-admin.empty-state title="Empty" minimal />
                                    @endif
                                </td>
                            </tr>
                        </tbody>
                    @endforelse
                </table>
            </x-admin.table>

            @if ($paginator !== null)
                <x-admin.pager
                    :start="$paginator->firstItem() ?? 0"
                    :end="$paginator->lastItem() ?? 0"
                    :total="$paginator->total()"
                    :page="$paginator->currentPage()"
                    :pages="$paginator->lastPage()"
                    :page-size="$perPage"
                    :page-size-options="$pageSizes"
                    page-size-wire-model="perPage"
                    previous-wire-action="previousActivityPage"
                    next-wire-action="nextActivityPage"
                    aria-label="Activity pagination"
                />
            @endif
        @else
            <x-admin.table class="admin-table--data activity-workspace__table activity-commits-table" wire:key="activity-commits-table">
                <table class="admin-table--six-grid">
                    <colgroup>
                        <col class="activity-commit-col--commit admin-table__yield--small">
                        <col class="activity-commit-col--who admin-table__yield--compact">
                        <col class="activity-commit-col--when admin-table__yield--small">
                        <col class="activity-commit-col--summary">
                        <col class="activity-commit-col--publication admin-table__yield--compact">
                        <col class="activity-commit-col--actions">
                        <col class="admin-table__selection-col">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col" class="activity-commit-col--commit admin-table__yield--small">{{ __('Commit') }}</th>
                            <th scope="col" class="activity-commit-col--who admin-table__yield--compact">{{ __('Who') }}</th>
                            <th scope="col" class="activity-commit-col--when admin-table__yield--small">{{ __('When') }}</th>
                            <th scope="col" class="activity-commit-col--summary">{{ __('Summary') }}</th>
                            <th scope="col" class="activity-commit-col--publication admin-table__yield--compact">{{ __('Publication') }}</th>
                            <th scope="col" class="admin-table__actions"><span class="admin-row-actions-heading">{{ __('Actions') }}</span></th>
                            <th scope="col" class="admin-table__selection admin-table__selection--trailing">
                                <input
                                    type="checkbox"
                                    x-data="{}"
                                    wire:click.prevent='toggleVisibleCommitSelection(@json($visibleCommitIds))'
                                    x-effect="
                                        const visibleIds = @js($visibleCommitIds);
                                        const selectedIds = $wire.selectedCommitIds.map(Number);
                                        const selectedVisible = visibleIds.filter((id) => selectedIds.includes(id)).length;
                                        $el.checked = visibleIds.length > 0 && selectedVisible === visibleIds.length;
                                        $el.indeterminate = selectedVisible > 0 && selectedVisible < visibleIds.length;
                                        $el.setAttribute('aria-checked', $el.indeterminate ? 'mixed' : ($el.checked ? 'true' : 'false'));
                                    "
                                    @disabled($visibleCommitIds === [])
                                    aria-label="Toggle selection for visible commits"
                                >
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($commits as $commit)
                            <tr class="{{ in_array((int) $commit['id'], $selectedCommitIds, true) ? 'is-selected' : '' }}">
                                <td class="activity-commit-cell activity-commit-col--commit admin-table__yield--small">
                                    <div class="activity-commit-cell__heading">
                                        <code>{{ $commit['short_hash'] }}</code>
                                        @if ($commit['live'])<span class="admin-status is-published">{{ __('LIVE') }}</span>@endif
                                    </div>
                                </td>
                                <td class="activity-who-cell activity-commit-col--who admin-table__yield--compact"><strong>{{ $commit['actor'] }}</strong></td>
                                <td class="activity-when-cell activity-commit-col--when admin-table__yield--small">
                                    <time datetime="{{ str_replace(' ', 'T', $commit['timestamp']) }}" title="{{ $commit['timestamp'] }}">{{ $commit['when'] }}</time>
                                    <small>{{ $commit['timestamp'] }}</small>
                                </td>
                                <td class="activity-commit-summary activity-commit-col--summary">
                                    <strong>{{ $commit['message'] ?? 'No commit message' }}</strong>
                                    <small class="admin-responsive-meta admin-responsive-meta--small" title="{{ $commit['timestamp'] }}"><code>{{ $commit['short_hash'] }}</code>@if ($commit['live']) · {{ __('LIVE') }}@endif · {{ $commit['timestamp'] }}</small>
                                    <small>
                                        {{ $commit['operation_label'] }}
                                        @if ($commit['parent_short_hash']) · parent {{ $commit['parent_short_hash'] }} @endif
                                    </small>
                                    <small class="admin-responsive-meta">
                                        {{ $commit['actor'] }}, {{ $commit['snapshot_status_label'] }}
                                    </small>
                                </td>
                                <td class="activity-publication-cell activity-commit-col--publication admin-table__yield--compact">
                                    <span class="admin-status {{ $commit['restorable'] ? 'is-published' : '' }}">
                                        {{ $commit['snapshot_status_label'] }}
                                    </span>
                                    <small>{{ \App\Domain\Content\RegionalFormats::adminNumber($commit['change_count']) }} changes · {{ \App\Domain\Content\RegionalFormats::adminNumber($commit['activity_count']) }} activities</small>
                                </td>
                                <td class="admin-table__actions activity-actions-cell">
                                    <x-admin.toolbar class="admin-row-actions admin-row-actions--canonical admin-row-actions--stable admin-row-actions--three-static activity-row-actions">
                                        <button class="admin-action" type="button" wire:click="openCommitDetails({{ $commit['id'] }})">
                                            <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Details->mini()" class="admin-action__icon" />
                                            <span class="admin-action__label">{{ __('Details') }}</span>
                                        </button>
                                        @if ($commit['can_restore'])
                                            <button
                                                class="admin-action"
                                                type="button"
                                                wire:click="mountAction('restoreVersion', { id: {{ $commit['id'] }} })"
                                            >
                                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Refresh->mini()" class="admin-action__icon" />
                                                <span class="admin-action__label">{{ __('Restore') }}</span>
                                            </button>
                                        @else
                                            <button class="admin-action" type="button" disabled aria-label="Restore unavailable">
                                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Refresh->mini()" class="admin-action__icon" />
                                                <span class="admin-action__label">{{ __('Restore') }}</span>
                                            </button>
                                        @endif
                                        @if ($commit['can_revert'])
                                            <button
                                                class="admin-action"
                                                type="button"
                                                wire:click="mountAction('revertCurrentCommit', { id: {{ $commit['id'] }} })"
                                            >
                                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Undo->mini()" class="admin-action__icon" />
                                                <span class="admin-action__label">{{ __('Revert') }}</span>
                                            </button>
                                        @else
                                            <button class="admin-action" type="button" disabled aria-label="Revert unavailable">
                                                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Undo->mini()" class="admin-action__icon" />
                                                <span class="admin-action__label">{{ __('Revert') }}</span>
                                            </button>
                                        @endif
                                    </x-admin.toolbar>
                                </td>
                                <td class="admin-table__selection admin-table__selection--trailing">
                                    <input
                                        type="checkbox"
                                        wire:click="toggleCommitSelection({{ $commit['id'] }})"
                                        x-bind:checked="$wire.selectedCommitIds.map(Number).includes({{ (int) $commit['id'] }})"
                                        aria-label="Toggle selection for commit {{ $commit['short_hash'] }}"
                                    >
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td class="admin-table__empty-cell" colspan="7">
                                    @if ($activitySourceExists)
                                        <x-admin.empty-state title="No matches" minimal>
                                            <x-slot:actions><x-admin.clear-filters :href="$resetUrl" wire:navigate label="Clear filters" /></x-slot:actions>
                                        </x-admin.empty-state>
                                    @else
                                        <x-admin.empty-state title="Empty" minimal />
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </x-admin.table>

            @if ($commitPaginator !== null)
                <x-admin.pager
                    :start="$commitPaginator->firstItem() ?? 0"
                    :end="$commitPaginator->lastItem() ?? 0"
                    :total="$commitPaginator->total()"
                    :page="$commitPaginator->currentPage()"
                    :pages="$commitPaginator->lastPage()"
                    :page-size="$perPage"
                    :page-size-options="$pageSizes"
                    page-size-wire-model="perPage"
                    previous-wire-action="previousCommitPage"
                    next-wire-action="nextCommitPage"
                    aria-label="Commit pagination"
                />
            @endif
        @endif
    </x-admin.workspace>
</x-filament-panels::page>
