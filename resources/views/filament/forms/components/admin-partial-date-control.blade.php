<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        class="admin-partial-date"
        x-data="adminPartialDateControl($wire.entangle('{{ $getStatePath() }}'){{ $liveUpdates ? '.live' : '' }}, @js($region), @js($timeOptions))"
        x-on:keydown.escape.window="close()"
        x-on:resize.window="reposition()"
        x-on:scroll.window.capture="reposition()"
        x-on:admin-date-picker-opened.window="if ($event.detail.owner !== $root) close()"
    >
        <button type="button"
            class="admin-partial-date__trigger"
            x-ref="trigger"
            x-on:click="toggle()"
            x-bind:aria-expanded="open"
            aria-haspopup="dialog"
            aria-label="{{ $accessibleLabel }}: {{ $timeOptions ? 'choose date and time' : 'choose year, month or exact date' }}"
        >
            <span data-admin-inline-text x-text="display"></span>
            <x-filament::icon icon="heroicon-o-calendar-days" class="admin-partial-date__icon" />
        </button>

        <template x-teleport="body">
            <section class="admin-partial-date__popover"
                x-ref="popover"
                x-cloak x-show="open"
                x-bind:style="position"
                x-bind:data-open="open ? 'true' : null"
                role="dialog"
                aria-label="{{ $accessibleLabel }} {{ $timeOptions ? 'date and time picker' : 'date picker' }}"
                x-on:click.outside="if (!$refs.trigger.contains($event.target)) close()"
            >
                <div class="admin-partial-date__header">
                    <div class="admin-partial-date__modes" aria-label="Date precision">
                        <button type="button" x-on:click="chooseMode('year')" x-bind:aria-pressed="mode === 'year'">Year</button>
                        <button type="button" x-on:click="chooseMode('month')" x-bind:aria-pressed="mode === 'month'" aria-label="Month / year">{{ $timeOptions ? 'M/Y' : 'Month / year' }}</button>
                        <button type="button" x-on:click="chooseMode('day')" x-bind:aria-pressed="mode === 'day'">Exact date</button>
                        @if ($timeOptions)
                            <button type="button" x-on:click="chooseMode('time')" x-bind:aria-pressed="mode === 'time'">Time only</button>
                        @endif
                    </div>
                    <x-filament::icon-button icon="heroicon-o-x-mark" size="sm" color="gray"
                        class="admin-dialog__header-action" :label="$timeOptions ? __('Clear date and time') : __('Clear date')"
                        x-bind:disabled="!value" x-on:click.stop="clear()" />
                </div>

                <div class="admin-partial-date__navigation" x-show="mode !== 'time'">
                    <button type="button" aria-label="Previous period" x-on:click="shift(-1)">‹</button>
                    <x-admin.inline-select x-show="mode === 'day'" x-model.number="month" aria-label="Month">
                        <template x-for="(name, index) in monthNames" :key="index">
                            <option x-bind:value="index + 1" x-text="name"></option>
                        </template>
                    </x-admin.inline-select>
                    <input type="number" min="1000" max="9999" step="1" x-model.number="year"
                        x-on:change="normalizeYear()" aria-label="Year to browse">
                    <button type="button" aria-label="Next period" x-on:click="shift(1)">›</button>
                </div>

                <div class="admin-partial-date__choices" x-show="mode === 'year'">
                    <template x-for="candidate in years" :key="candidate">
                        <button type="button" x-text="candidate" x-on:click="chooseYear(candidate)"
                            x-bind:aria-pressed="value === String(candidate)"></button>
                    </template>
                </div>
                <div class="admin-partial-date__choices" x-show="mode === 'month'">
                    <template x-for="(name, index) in monthNames" :key="index">
                        <button type="button" x-text="name" x-on:click="chooseMonth(index + 1)"
                            x-bind:aria-pressed="value === String(year) + '-' + String(index + 1).padStart(2, '0')"></button>
                    </template>
                </div>
                <div class="admin-partial-date__calendar" x-show="mode === 'day'">
                    <template x-for="(name, index) in weekdays" :key="index">
                        <span class="admin-partial-date__weekday" x-text="name"></span>
                    </template>
                    <template x-for="cell in calendarDays" :key="cell.key">
                        <button type="button" x-text="cell.day ?? ''" x-bind:disabled="!cell.day"
                            x-bind:aria-pressed="cell.day ? isSelected(cell.day) : false"
                            x-on:click="chooseDay(cell.day)"></button>
                    </template>
                </div>

                <div class="admin-partial-date__time" x-show="withTime" aria-label="Time of day">
                    <span class="admin-partial-date__time-label">Time</span>
                    <label class="admin-partial-date__time-input">
                        <span>Hour</span>
                        <input type="number" x-show="!is12Hour" min="0" max="23" step="1"
                            x-model.number="hour" x-on:change="commitTime()" x-on:keydown.enter.prevent="$event.target.blur()" aria-label="Hour (24-hour clock)" />
                        <input type="number" x-show="is12Hour" min="1" max="12" step="1"
                            x-model.number="hour12" x-on:change="commitTime()" x-on:keydown.enter.prevent="$event.target.blur()" aria-label="Hour (12-hour clock)" />
                    </label>
                    <span aria-hidden="true">:</span>
                    <label class="admin-partial-date__time-input">
                        <span>Minute</span>
                        <input type="number" min="0" max="59" step="1" x-model.number="minute" x-on:change="commitTime()" x-on:keydown.enter.prevent="$event.target.blur()" aria-label="Minute" />
                    </label>
                    <x-admin.inline-select x-show="is12Hour" x-model="period" x-on:change="commitTime()" aria-label="AM or PM">
                        <option value="AM">AM</option>
                        <option value="PM">PM</option>
                    </x-admin.inline-select>
                </div>
                <p class="admin-form-error" x-show="withTime && timeError" x-text="timeError" role="alert"></p>

            </section>
        </template>
    </div>
</x-dynamic-component>
