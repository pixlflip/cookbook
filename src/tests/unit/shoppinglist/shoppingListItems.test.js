// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

import { describe, expect, it } from 'vitest';
import {
    groupByAisle,
    sortShoppingItems,
} from 'cookbook/js/shoppinglist/shoppingListItems';

const AISLES = ['produce', 'meat', 'dairy', 'pantry', 'other'];

describe('shopping list item ordering', () => {
    it('puts checked items at the bottom', () => {
        const items = [
            { text: 'milk', aisle: 'dairy', checked: true },
            { text: 'onion', aisle: 'produce', checked: false },
        ];

        expect(
            sortShoppingItems(items, AISLES).map((item) => item.text),
        ).toEqual(['onion', 'milk']);
    });

    it('groups unchecked items by aisle order', () => {
        const items = [
            { text: 'flour', aisle: 'pantry' },
            { text: 'onion', aisle: 'produce' },
            { text: 'chicken', aisle: 'meat' },
        ];

        expect(
            sortShoppingItems(items, AISLES).map((item) => item.text),
        ).toEqual(['onion', 'chicken', 'flour']);
    });

    it('keeps unknown aisles at the end but before checked items', () => {
        const items = [
            { text: 'mystery', aisle: 'unknown' },
            { text: 'milk', aisle: 'dairy', checked: true },
            { text: 'onion', aisle: 'produce' },
        ];

        expect(
            sortShoppingItems(items, AISLES).map((item) => item.text),
        ).toEqual(['onion', 'mystery', 'milk']);
    });

    it('does not mutate the input array', () => {
        const items = [
            { text: 'b', aisle: 'pantry' },
            { text: 'a', aisle: 'produce' },
        ];
        sortShoppingItems(items, AISLES);

        expect(items[0].text).toBe('b');
    });

    it('groups items by aisle and drops empty groups', () => {
        const groups = groupByAisle(
            [
                { text: 'onion', aisle: 'produce' },
                { text: 'flour', aisle: 'pantry' },
                { text: 'garlic', aisle: 'produce' },
            ],
            AISLES,
        );

        expect(groups.map((group) => group.aisle)).toEqual([
            'produce',
            'pantry',
        ]);
        expect(groups[0].items).toHaveLength(2);
    });
});
