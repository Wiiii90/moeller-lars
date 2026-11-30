// One central picker for year, month/year and exact-date precision.
// Stored state is ISO YYYY, YYYY-MM or YYYY-MM-DD; regional formatting is display-only.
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
    const date = new Date(Date.UTC(parsed.year, parsed.month - 1, parsed.day ?? 1));
    const options = parsed.day === null
        ? { year: 'numeric', month: '2-digit', timeZone: 'UTC' }
        : { year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'UTC' };
    return new Intl.DateTimeFormat(locale, options).format(date);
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

function formatTimestamp(value, locale, timeFormat, zone) {
    const date = parsedTimestamp(value);
    if (!date) return 'Choose date and time';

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
        selectedDay: null,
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
        get canApplyDateTime() {
            if (!Number.isInteger(this.selectedDay) || this.selectedDay < 1
                || this.selectedDay > new Date(Date.UTC(this.year, this.month, 0)).getUTCDate()) return false;
            const hour = this.is12Hour ? Number(this.hour12) : Number(this.hour);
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
                const date = parsedTimestamp(this.value);
                if (!date) { this.selectedDay = null; return; }
                const local = zonedParts(date, this.timeZone);
                this.year = local.year;
                this.month = local.month;
                this.selectedDay = local.day;
                this.hour = local.hour;
                this.hour12 = local.hour % 12 || 12;
                this.minute = local.minute;
                this.period = local.hour < 12 ? 'AM' : 'PM';
                this.mode = 'day';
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
            this.reposition();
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
            if (this.withTime) this.selectedDay = null;
        },
        commit(value) {
            if (this.value === value) {
                this.close();
                return;
            }
            this.value = value;
            this.close();
            // The Edit dialog's existing native-change owner persists this
            // single field. Do not introduce an independent autosave action.
            this.$nextTick(() => {
                this.$refs.trigger.dispatchEvent(new Event('change', { bubbles: true }));
            });
        },
        chooseYear(year) {
            this.year = year;
            if (this.withTime) { this.selectedDay = null; this.mode = 'month'; return; }
            this.commit(String(year));
        },
        chooseMonth(month) {
            this.month = month;
            if (this.withTime) { this.selectedDay = null; this.mode = 'day'; return; }
            this.commit(String(this.year) + '-' + pad(month));
        },
        chooseDay(day) {
            if (day === null) return;
            if (this.withTime) { this.selectedDay = day; return; }
            this.commit(String(this.year) + '-' + pad(this.month) + '-' + pad(day));
        },
        applyDateTime() {
            if (!this.canApplyDateTime) return;
            const hour = this.is12Hour
                ? Number(this.hour12) % 12 + (this.period === 'PM' ? 12 : 0)
                : Number(this.hour);
            const result = timestampForLocalTime(this.year, this.month, this.selectedDay,
                hour, Number(this.minute), this.timeZone);
            if (result === null) return;
            this.commit(result);
        },
        clear() { this.commit(null); },
        isSelected(day) {
            if (this.withTime) return this.selectedDay === day;
            const selected = parsedDate(this.value);
            return selected?.day === day && selected?.year === this.year && selected?.month === this.month;
        },
    };
}

window.adminPartialDateControl = adminPartialDateControl;
