// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

/**
 * Small pure date helpers for the meal planner.
 *
 * Dates are handled as ISO strings (YYYY-MM-DD) at the boundaries and as
 * local Date objects inside. Weeks start on Monday.
 */

/**
 * Format a Date as YYYY-MM-DD in local time.
 *
 * @param {Date} date
 * @returns {string}
 */
export function toIsoDate(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

/**
 * Parse YYYY-MM-DD into a local Date at noon (avoids DST edge cases).
 *
 * @param {string} iso
 * @returns {Date}
 */
export function parseIsoDate(iso) {
    const [year, month, day] = iso.split('-').map(Number);
    return new Date(year, month - 1, day, 12, 0, 0, 0);
}

/**
 * @param {Date} date
 * @param {number} days
 * @returns {Date}
 */
export function addDays(date, days) {
    const result = new Date(date.getTime());
    result.setDate(result.getDate() + days);
    return result;
}

/**
 * Monday of the week containing the given date.
 *
 * @param {Date} date
 * @returns {Date}
 */
export function startOfWeek(date) {
    const day = date.getDay(); // 0 = Sunday
    const diff = day === 0 ? -6 : 1 - day;
    return addDays(date, diff);
}

/**
 * The seven days of the week containing the given date.
 *
 * @param {Date} date
 * @returns {Date[]}
 */
export function weekDays(date) {
    const start = startOfWeek(date);
    return Array.from({ length: 7 }, (_, index) => addDays(start, index));
}

/**
 * The days shown in a month grid: complete weeks (Monday first) covering
 * the whole month, usually 5 or 6 weeks.
 *
 * @param {Date} date any day of the month
 * @returns {Date[]}
 */
export function monthGrid(date) {
    const firstOfMonth = new Date(date.getFullYear(), date.getMonth(), 1, 12);
    const lastOfMonth = new Date(
        date.getFullYear(),
        date.getMonth() + 1,
        0,
        12,
    );
    const start = startOfWeek(firstOfMonth);
    const end = addDays(startOfWeek(lastOfMonth), 6);

    const days = [];
    for (let current = start; current <= end; current = addDays(current, 1)) {
        days.push(current);
    }
    return days;
}

/**
 * @param {Date} a
 * @param {Date} b
 * @returns {boolean}
 */
export function isSameMonth(a, b) {
    return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth();
}

/**
 * @param {Date} a
 * @param {Date} b
 * @returns {boolean}
 */
export function isSameDay(a, b) {
    return toIsoDate(a) === toIsoDate(b);
}

/**
 * Move a month view by a number of months.
 *
 * @param {Date} date
 * @param {number} months
 * @returns {Date}
 */
export function addMonths(date, months) {
    return new Date(date.getFullYear(), date.getMonth() + months, 1, 12);
}
