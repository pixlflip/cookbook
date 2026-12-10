// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

/**
 * Order shopping list items for the grocery store: unchecked items first,
 * grouped by aisle, checked items at the very bottom.
 *
 * @param {Array<{checked?: boolean, aisle?: string, text?: string}>} items
 * @param {string[]} aisleOrder
 * @returns {Array} a new sorted array
 */
export function sortShoppingItems(items, aisleOrder) {
    const aisleIndex = (aisle) => {
        const index = aisleOrder.indexOf(aisle ?? 'other');
        return index === -1 ? aisleOrder.length : index;
    };

    return [...items].sort((a, b) => {
        const checkedA = a.checked ? 1 : 0;
        const checkedB = b.checked ? 1 : 0;
        if (checkedA !== checkedB) {
            return checkedA - checkedB;
        }

        const aisleDiff = aisleIndex(a.aisle) - aisleIndex(b.aisle);
        if (aisleDiff !== 0) {
            return aisleDiff;
        }

        return String(a.text ?? '').localeCompare(String(b.text ?? ''));
    });
}

/**
 * Group items by aisle, preserving the given aisle order.
 *
 * @param {Array<{aisle?: string}>} items
 * @param {string[]} aisleOrder
 * @returns {Array<{aisle: string, items: Array}>}
 */
export function groupByAisle(items, aisleOrder) {
    const groups = new Map(aisleOrder.map((aisle) => [aisle, []]));

    for (const item of items) {
        const aisle = item.aisle ?? 'other';
        if (!groups.has(aisle)) {
            groups.set(aisle, []);
        }
        groups.get(aisle).push(item);
    }

    return [...groups.entries()]
        .filter(([, groupItems]) => groupItems.length > 0)
        .map(([aisle, groupItems]) => ({ aisle, items: groupItems }));
}
