// One central picker for year, month/year and exact-date precision.
// Date-only fields store ISO YYYY, YYYY-MM or YYYY-MM-DD. Opening fields also
// accept a complete instant or a date-free HH:mm clock value.
const REGIONS = new Set(['de-DE', 'en-GB', 'en-US']);

function parsedDate(value) {
    const match = /^([0-9]{4})(?:-([0-9]{2})(?:-([0-9]{2}))?)?$/.exec(String(value ?? ''));
    if (!match) return null;
    return { year: Number(match[1]), month: match[2] ? Number(match[2]) : null, day: match[3] ? Number(match[3]) : null };
}

function formatDate(value, locale) {
    const parsed = parsedDate(value);
    if (!parsed) return 'Choose date';
    if (parsed.month === null) return String(parsed.year);
    // Month/year separators are a fixed regional display contract, independent of ICU data.
    if (parsed.day === null) return pad(parsed.month) + (locale === 'de-DE' ? '.' : '/') + parsed.year;
    const date = new Date(Date.UTC(parsed.year, parsed.month - 1, parsed.day));
    return new Intl.DateTimeFormat(locale, {
        year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'UTC',
    }).format(date);
}

function pad(value) {
    return String(value).padStart(2, '0');
}

/** Convert a stored instant to the author's configured civil-time zone. */
function parsedTimestamp(value) {
    if (!value) return null;
    const source = String(value).trim().replace(' ', 'T');
    const withZone = /(?:Z|[+-][0-9]{2}:[0-9]{2})$/i.test(source)
        ? source : source + 'Z';
    const parsed = new Date(withZone);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

function zonedParts(date, zone) {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
    }).formatToParts(date);
    const read = type => Number(parts.find(part => part.type === type)?.value ?? 0);
    return {
        year: read('year'), month: read('month'), day: read('day'),
        hour: read('hour'), minute: read('minute'), second: read('second'),
    };
}

function timestampForLocalTime(year, month, day, hour, minute, zone) {
    const wanted = Date.UTC(year, month - 1, day, hour, minute);
    let time = wanted;
    // Convert the selected civil time to an instant in the configured Admin
    // timezone, without relying on the browser timezone or guessed DST offset.
    for (let pass = 0; pass < 3; pass++) {
        const parts = zonedParts(new Date(time), zone);
        const actual = Date.UTC(parts.year, parts.month - 1, parts.day, parts.hour, parts.minute);
        time += wanted - actual;
    }
    const result = zonedParts(new Date(time), zone);
    if (result.year !== year || result.month !== month || result.day !== day
        || result.hour !== hour || result.minute !== minute) return null;

    return new Date(time).toISOString();
}

function parsedClockTime(value) {
    const match = /^([01][0-9]|2[0-3]):([0-5][0-9])$/.exec(String(value ?? ''));
    return match ? { hour: Number(match[1]), minute: Number(match[2]) } : null;
}

function formatTimestamp(value, locale, timeFormat, zone) {
    const clock = parsedClockTime(value);
    if (clock) {
        // This is a wall-clock time; regional display never shifts it.
        if (timeFormat !== '12') return pad(clock.hour) + ':' + pad(clock.minute);
        return (clock.hour % 12 || 12) + ':' + pad(clock.minute) + (clock.hour < 12 ? ' AM' : ' PM');
    }
    const date = parsedTimestamp(value);
    if (!date) return 'Choose date';

    return new Intl.DateTimeFormat(locale, {
        timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hour12: timeFormat === '12',
    }).format(date);
}

export function adminPartialDateControl(entangledValue, preferredRegion, timeOptions = null) {
    return {
        value: entangledValue,
        region: REGIONS.has(preferredRegion) ? preferredRegion : 'de-DE',
        withTime: timeOptions !== null,
        timeFormat: timeOptions?.timeFormat === '12' ? '12' : '24',
        timeZone: timeOptions?.timeZone || 'UTC',
        selectedDate: null,
        timeError: '',
        hour: 18,
        hour12: 6,
        minute: 0,
        period: 'PM',
        open: false,
        mode: 'year',
        year: new Date().getFullYear(),
        month: new Date().getMonth() + 1,
        position: { left: '8px', top: '8px' },
        get display() {
            return this.withTime
                ? formatTimestamp(this.value, this.region, this.timeFormat, this.timeZone)
                : formatDate(this.value, this.region);
        },
        get is12Hour() { return this.timeFormat === '12'; },
        get validTime() {
            const rawHour = this.is12Hour ? this.hour12 : this.hour;
            if (rawHour === '' || rawHour === null || this.minute === '' || this.minute === null) return false;
            const hour = Number(rawHour);
            return Number.isInteger(hour) && hour >= (this.is12Hour ? 1 : 0)
                && hour <= (this.is12Hour ? 12 : 23)
                && Number.isInteger(Number(this.minute))
                && Number(this.minute) >= 0 && Number(this.minute) <= 59;
        },
        get years() {
            const first = Math.floor(this.year / 12) * 12;
            return Array.from({ length: 12 }, (_, index) => first + index).filter(candidate => candidate >= 1000 && candidate <= 9999);
        },
        get monthNames() {
            return Array.from({ length: 12 }, (_, index) => new Intl.DateTimeFormat(this.region, { month: 'short', timeZone: 'UTC' })
                .format(new Date(Date.UTC(2020, index, 1))));
        },
        get weekdays() {
            const monday = Date.UTC(2020, 5, 1);
            return Array.from({ length: 7 }, (_, index) =>
                new Intl.DateTimeFormat(this.region, { weekday: 'short', timeZone: 'UTC' })
                    .format(new Date(monday + index * 86400000)));
        },
        get calendarDays() {
            const firstWeekday = (new Date(Date.UTC(this.year, this.month - 1, 1)).getUTCDay() + 6) % 7;
            const total = new Date(Date.UTC(this.year, this.month, 0)).getUTCDate();
            const length = Math.ceil((firstWeekday + total) / 7) * 7;
            return Array.from({ length }, (_, index) => ({
                key: index,
                day: index >= firstWeekday && index < firstWeekday + total ? index - firstWeekday + 1 : null,
            }));
        },
        init() {
            if (this.withTime && !this.value) {
                const now = zonedParts(new Date(), this.timeZone);
                this.year = now.year;
                this.month = now.month;
                this.hour = now.hour;
                this.minute = now.minute;
                this.hour12 = now.hour % 12 || 12;
                this.period = now.hour < 12 ? 'AM' : 'PM';
                this.mode = 'day';
            }
            this.readValue();
            this.$watch('value', () => { if (!this.open) this.readValue(); });
        },
        readValue() {
            if (this.withTime) {
                this.timeError = '';
                const clock = parsedClockTime(this.value);
                const date = clock ? null : parsedTimestamp(this.value);
                const local = date ? zonedParts(date, this.timeZone) : clock;
                this.selectedDate = date ? { year: local.year, month: local.month, day: local.day } : null;
                if (!local) {
                    this.mode = 'day';
                    return;
                }
                if (date) {
                    this.year = local.year;
                    this.month = local.month;
                }
                this.hour = local.hour;
                this.hour12 = local.hour % 12 || 12;
                this.minute = local.minute;
                this.period = local.hour < 12 ? 'AM' : 'PM';
                this.mode = clock ? 'time' : 'day';
                return;
            }
            const parsed = parsedDate(this.value);
            if (!parsed) return;
            this.year = parsed.year;
            this.month = parsed.month ?? 1;
            this.mode = parsed.month === null ? 'year' : (parsed.day === null ? 'month' : 'day');
        },
        normalizeYear() {
            this.year = Math.min(9999, Math.max(1000, Number(this.year) || new Date().getFullYear()));
        },
        reposition(force = false) {
            if (!this.open && !force) return;
            const rect = this.$refs.trigger.getBoundingClientRect();
            const panel = this.$refs.popover;
            const width = Math.min(panel?.offsetWidth || 340, window.innerWidth - 16);
            const height = Math.min(panel?.offsetHeight || 352, window.innerHeight - 16);
            const gap = 5;
            const below = window.innerHeight - rect.bottom;
            const top = below >= height + gap
                ? rect.bottom + gap
                : Math.max(8, rect.top - height - gap);
            this.position = {
                left: Math.max(8, Math.min(rect.left, window.innerWidth - width - 8)) + 'px',
                top: Math.max(8, Math.min(top, window.innerHeight - height - 8)) + 'px',
            };
        },
        toggle() {
            if (this.open) { this.close(); return; }

            this.readValue();
            // Keep the popup outside Stage scrollports and Filament dialogs.
            // Position it before Alpine makes the teleported panel visible,
            // then use its measured height after the first DOM update.
            this.reposition(true);
            this.open = true;
            this.$nextTick(() => this.reposition());
            window.dispatchEvent(new CustomEvent('admin-date-picker-opened', {
                // The click expression runs on the trigger, not the Alpine root.
                detail: { owner: this.$root },
            }));
        },
        close() {
            this.open = false;
        },
        chooseMode(mode) {
            this.mode = mode;
            if (mode === 'time' && this.withTime) {
                this.selectedDate = null;
                this.commitTime();
            }
            this.$nextTick(() => this.reposition());
        },
        shift(direction) {
            if (this.mode === 'year') {
                this.year = Math.min(9999, Math.max(1000, this.year + direction * 12));
            } else if (this.mode === 'month') {
                this.year = Math.min(9999, Math.max(1000, this.year + direction));
            } else {
                const next = new Date(Date.UTC(this.year, this.month - 1 + direction, 1));
                this.year = next.getUTCFullYear();
                this.month = next.getUTCMonth() + 1;
            }
        },
        commit(value, close = true) {
            if (this.value === value) {
                if (close) this.close();
                return;
            }
            this.value = value;
            if (close) this.close();
            // The Edit dialog's existing native-change owner persists this
            // single field. Do not introduce an independent autosave action.
            this.$nextTick(() => {
                this.$refs.trigger.dispatchEvent(new Event('change', { bubbles: true }));
            });
        },
        chooseYear(year) {
            this.year = year;
            if (this.withTime) { this.chooseMode('month'); return; }
            this.commit(String(year));
        },
        chooseMonth(month) {
            this.month = month;
            if (this.withTime) { this.chooseMode('day'); return; }
            this.commit(String(this.year) + '-' + pad(month));
        },
        chooseDay(day) {
            if (day === null) return;
            if (this.withTime) {
                this.selectedDate = { year: this.year, month: this.month, day };
                this.commitTime();
                return;
            }
            this.commit(String(this.year) + '-' + pad(this.month) + '-' + pad(day));
        },
        commitTime() {
            if (!this.validTime) {
                this.timeError = 'Choose a valid hour and minute.';
                return;
            }
            const hour = this.is12Hour
                ? Number(this.hour12) % 12 + (this.period === 'PM' ? 12 : 0)
                : Number(this.hour);
            const minute = Number(this.minute);
            this.timeError = '';
            const selected = this.selectedDate;
            if (!selected) {
                this.commit(pad(hour) + ':' + pad(minute), false);
                return;
            }
            const result = timestampForLocalTime(selected.year, selected.month, selected.day,
                hour, minute, this.timeZone);
            if (result === null) {
                this.timeError = 'This local time does not exist on the selected date.';
                return;
            }
            // Avoid losing seconds or causing autosave when the same civil
            // date and minute are selected in the open picker.
            const previous = parsedTimestamp(this.value);
            if (previous) {
                const local = zonedParts(previous, this.timeZone);
                if (local.year === selected.year && local.month === selected.month
                    && local.day === selected.day && local.hour === hour && local.minute === minute) return;
            }
            this.commit(result, false);
        },
        clear() { this.commit(null); },
        isSelected(day) {
            if (this.withTime) return this.selectedDate?.day === day
                && this.selectedDate?.year === this.year && this.selectedDate?.month === this.month;
            const selected = parsedDate(this.value);
            return selected?.day === day && selected?.year === this.year && selected?.month === this.month;
        },
    };
}

window.adminPartialDateControl = adminPartialDateControl;
