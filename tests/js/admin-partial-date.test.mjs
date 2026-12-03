import test from 'node:test';
import assert from 'node:assert/strict';

// The canonical Alpine date controller uses window only for rendering and
// positioning; Node can exercise its date and change contracts without a DOM.
globalThis.window ??= { innerWidth: 1280, innerHeight: 800 };
const { adminPartialDateControl } = await import('../../resources/js/admin-partial-date.js');

function editor(value, region = 'de-DE', timeOptions = null) {
    const events = [];
    const picker = adminPartialDateControl(value, region, timeOptions);
    picker.$refs = {
        trigger: {
            dispatchEvent(event) { events.push(event.type); },
            getBoundingClientRect() {
                return { left: 80, right: 160, top: 120, bottom: 150 };
            },
        },
    };
    picker.$nextTick = fn => fn();
    picker.$watch = () => {};
    picker.init();
    return { picker, events };
}

test('the same control round-trips year, month and exact day and emits one real change', () => {
    const { picker, events } = editor('2027-06');
    assert.equal(picker.mode, 'month');
    assert.equal(picker.display, '06.2027');

    picker.chooseYear(2027);
    assert.equal(picker.value, '2027');
    assert.deepEqual(events, ['change']);
    picker.chooseYear(2027);
    assert.deepEqual(events, ['change'], 'Selecting an unchanged year must not autosave again');

    picker.year = 2028;
    picker.chooseMonth(2);
    assert.equal(picker.value, '2028-02');
    picker.chooseDay(29);
    assert.equal(picker.value, '2028-02-29');
    assert.equal(picker.display, '29.02.2028');
    assert.deepEqual(events, ['change', 'change', 'change']);

    picker.clear();
    assert.equal(picker.value, null);
    assert.equal(picker.display, 'Choose date');
    assert.equal(events.length, 4);
    picker.clear();
    assert.equal(events.length, 4);
});

test('date selection and regional formatting share one canonical ISO value', () => {
    for (const [region, expected, monthExpected] of [
        ['de-DE', '17.06.2027', '06.2027'],
        ['en-GB', '17/06/2027', '06/2027'],
        ['en-US', '06/17/2027', '06/2027'],
    ]) {
        const month = editor('2027-06', region);
        assert.equal(month.picker.mode, 'month');
        assert.equal(month.picker.display, monthExpected);
        assert.equal(month.picker.value, '2027-06');
        assert.deepEqual(month.events, []);
        const { picker, events } = editor('2027-06-17', region);
        assert.equal(picker.value, '2027-06-17');
        assert.equal(picker.display, expected);
        assert.equal(picker.mode, 'day');
        assert.equal(picker.isSelected(17), true);
        assert.equal(picker.isSelected(18), false);
        assert.deepEqual(events, []);
    }
});

test('calendar and navigation handle leap day and year boundaries without guessing dates', () => {
    const { picker } = editor('2028-02');
    picker.mode = 'day';
    assert.ok(picker.calendarDays.some(cell => cell.day === 29));
    assert.ok(!picker.calendarDays.some(cell => cell.day === 30));

    picker.year = 2027;
    assert.ok(!picker.calendarDays.some(cell => cell.day === 29));
    picker.year = 2028;
    picker.month = 12;
    picker.shift(1);
    assert.equal(picker.year, 2029);
    assert.equal(picker.month, 1);
    picker.shift(-1);
    assert.equal(picker.year, 2028);
    assert.equal(picker.month, 12);
});

test('date-free Vernissage time persists one clock value with no fabricated date or duplicate events', () => {
    const { picker, events } = editor('2027-06-17T18:30:00.000Z', 'de-DE', {
        timeFormat: '24', timeZone: 'Europe/Berlin',
    });
    assert.equal(picker.selectedDate.day, 17);
    assert.equal(picker.hour, 20);
    assert.equal(picker.minute, 30);

    picker.chooseMode('time');
    assert.equal(picker.selectedDate, null);
    assert.equal(picker.value, '20:30');
    assert.equal(picker.display, '20:30');
    assert.deepEqual(events, ['change']);
    picker.commitTime();
    assert.deepEqual(events, ['change'], 'No-op clock input must not autosave');

    picker.minute = 45;
    picker.commitTime();
    assert.equal(picker.value, '20:45');
    assert.deepEqual(events, ['change', 'change']);

    picker.year = 2027;
    picker.month = 6;
    picker.chooseMode('day');
    picker.chooseDay(17);
    assert.equal(picker.value, '2027-06-17T18:45:00.000Z');
    assert.deepEqual(events, ['change', 'change', 'change']);
});

test('12-hour time-only Vernissage and invalid time inputs preserve the last valid value', () => {
    const { picker, events } = editor('09:05', 'en-US', {
        timeFormat: '12', timeZone: 'America/New_York',
    });
    assert.equal(picker.mode, 'time');
    assert.equal(picker.display, '9:05 AM');
    assert.equal(picker.hour12, 9);
    assert.equal(picker.period, 'AM');
    picker.period = 'PM';
    picker.commitTime();
    assert.equal(picker.value, '21:05');
    assert.equal(picker.display, '9:05 PM');
    assert.deepEqual(events, ['change']);

    picker.hour12 = 13;
    picker.commitTime();
    assert.equal(picker.value, '21:05');
    assert.match(picker.timeError, /valid hour/);
    picker.hour12 = 9;
    picker.minute = 60;
    picker.commitTime();
    assert.equal(picker.value, '21:05');
    assert.deepEqual(events, ['change']);
    picker.minute = 5;
    picker.commitTime();
    assert.deepEqual(events, ['change']);
    assert.equal(picker.timeError, '');
});

test('date-time selection rejects nonexistent local daylight-saving time without changing the saved instant', () => {
    const { picker, events } = editor('2027-03-27T18:30:00.000Z', 'de-DE', {
        timeFormat: '24', timeZone: 'Europe/Berlin',
    });
    picker.year = 2027;
    picker.month = 3;
    picker.hour = 2;
    picker.minute = 30;
    picker.chooseDay(28);
    assert.equal(picker.value, '2027-03-27T18:30:00.000Z');
    assert.match(picker.timeError, /does not exist/);
    assert.deepEqual(events, []);
});
