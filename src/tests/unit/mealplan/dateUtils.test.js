// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

import { describe, expect, it } from 'vitest';
import {
    addDays,
    addMonths,
    isSameDay,
    isSameMonth,
    monthGrid,
    parseIsoDate,
    startOfWeek,
    toIsoDate,
    weekDays,
} from 'cookbook/js/mealplan/dateUtils';

describe('meal plan date utils', () => {
    it('formats and parses ISO dates', () => {
        const date = new Date(2026, 11, 14, 12);
        expect(toIsoDate(date)).toBe('2026-12-14');
        expect(toIsoDate(parseIsoDate('2026-12-14'))).toBe('2026-12-14');
    });

    it('finds the Sunday of a week', () => {
        expect(toIsoDate(startOfWeek(new Date(2026, 11, 17, 12)))).toBe(
            '2026-12-13',
        );
        // Sunday starts its own week.
        expect(toIsoDate(startOfWeek(new Date(2026, 11, 13, 12)))).toBe(
            '2026-12-13',
        );
        // Saturday is the last day of the week that started on Sunday.
        expect(toIsoDate(startOfWeek(new Date(2026, 11, 19, 12)))).toBe(
            '2026-12-13',
        );
    });

    it('returns seven days for a week', () => {
        const days = weekDays(new Date(2026, 11, 17, 12));
        expect(days).toHaveLength(7);
        expect(toIsoDate(days[0])).toBe('2026-12-13');
        expect(toIsoDate(days[6])).toBe('2026-12-19');
        expect(days[0].getDay()).toBe(0);
        expect(days[6].getDay()).toBe(6);
    });

    it('builds a complete month grid', () => {
        const days = monthGrid(new Date(2026, 11, 10, 12));
        expect(days.length % 7).toBe(0);
        expect(toIsoDate(days[0])).toBe('2026-11-29');
        expect(days[0].getDay()).toBe(0);
        expect(days.some((day) => toIsoDate(day) === '2026-12-31')).toBe(true);
    });

    it('handles month boundaries', () => {
        const january = addMonths(new Date(2026, 11, 31, 12), 1);
        expect(january.getMonth()).toBe(0);
        expect(january.getFullYear()).toBe(2027);
    });

    it('adds days across a month boundary', () => {
        expect(toIsoDate(addDays(new Date(2026, 11, 31, 12), 1))).toBe(
            '2027-01-01',
        );
    });

    it('compares days and months', () => {
        expect(
            isSameDay(new Date(2026, 11, 14, 8), new Date(2026, 11, 14, 20)),
        ).toBe(true);
        expect(isSameMonth(new Date(2026, 11, 1), new Date(2026, 11, 31))).toBe(
            true,
        );
        expect(isSameMonth(new Date(2026, 11, 1), new Date(2027, 0, 1))).toBe(
            false,
        );
    });
});
