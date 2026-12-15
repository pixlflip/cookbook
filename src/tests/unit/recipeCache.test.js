// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

import {
    currentGeneration,
    getCachedList,
    getCachedRecipe,
    getPendingRecipe,
    invalidateAll,
    isRecipeFresh,
    invalidateRecipe,
    isCurrent,
    prefetchRecipe,
    sameData,
    setCachedList,
    setCachedRecipe,
} from '../../js/recipeCache';

describe('recipeCache', () => {
    beforeEach(() => {
        invalidateAll();
    });

    it('stores a private copy of a recipe', () => {
        const recipe = { id: 1, name: 'Bread', recipeIngredient: ['flour'] };
        setCachedRecipe(1, recipe);
        recipe.name = 'Edited in the editor';
        recipe.recipeIngredient.push('salt');

        expect(getCachedRecipe('1')).toEqual({
            id: 1,
            name: 'Bread',
            recipeIngredient: ['flour'],
        });
    });

    it('keeps at most 50 recipes, dropping the oldest', () => {
        for (let i = 0; i < 55; i++) {
            setCachedRecipe(i, { id: i });
        }
        expect(getCachedRecipe(0)).toBeNull();
        expect(getCachedRecipe(4)).toBeNull();
        expect(getCachedRecipe(5)).toEqual({ id: 5 });
        expect(getCachedRecipe(54)).toEqual({ id: 54 });
    });

    it('invalidating a recipe also drops the list', () => {
        setCachedList([{ recipe_id: 1 }]);
        setCachedRecipe(1, { id: 1 });
        invalidateRecipe(1);
        expect(getCachedRecipe(1)).toBeNull();
        expect(getCachedList()).toBeNull();
    });

    it('prefetch shares one request and caches the answer', async () => {
        const fetcher = vi.fn().mockResolvedValue({ data: { id: 7 } });
        const [a, b] = await Promise.all([
            prefetchRecipe(7, fetcher),
            prefetchRecipe('7', fetcher),
        ]);
        expect(fetcher).toHaveBeenCalledTimes(1);
        expect(a).toEqual({ id: 7 });
        expect(b).toEqual({ id: 7 });
        expect(getCachedRecipe(7)).toEqual({ id: 7 });

        // Cached now: no second request
        await prefetchRecipe(7, fetcher);
        expect(fetcher).toHaveBeenCalledTimes(1);
    });

    it('a prefetch that finishes after a write does not cache stale data', async () => {
        let resolve;
        const fetcher = vi.fn(
            () =>
                new Promise((r) => {
                    resolve = r;
                }),
        );
        const request = prefetchRecipe(3, fetcher);
        invalidateRecipe(3);
        resolve({ data: { id: 3, name: 'old' } });
        await request;
        expect(getCachedRecipe(3)).toBeNull();
    });

    it('exposes an in-flight prefetch until it settles', async () => {
        let resolve;
        const fetcher = vi.fn(
            () =>
                new Promise((r) => {
                    resolve = r;
                }),
        );
        const request = prefetchRecipe(11, fetcher);
        expect(getPendingRecipe('11')).toBe(request);
        resolve({ data: { id: 11 } });
        await request;
        expect(getPendingRecipe(11)).toBeNull();
        expect(getCachedRecipe(11)).toEqual({ id: 11 });
    });

    it('prefetch errors are swallowed', async () => {
        const fetcher = vi.fn().mockRejectedValue(new Error('offline'));
        await expect(prefetchRecipe(9, fetcher)).resolves.toBeNull();
        expect(getCachedRecipe(9)).toBeNull();
    });

    it('reports freshness by age', () => {
        vi.useFakeTimers();
        try {
            setCachedRecipe(12, { id: 12 });
            expect(isRecipeFresh(12, 15000)).toBe(true);
            vi.advanceTimersByTime(16000);
            expect(isRecipeFresh(12, 15000)).toBe(false);
            expect(isRecipeFresh(99, 15000)).toBe(false);
        } finally {
            vi.useRealTimers();
        }
    });

    it('generation tracks invalidations', () => {
        const g = currentGeneration();
        expect(isCurrent(g)).toBe(true);
        invalidateAll();
        expect(isCurrent(g)).toBe(false);
    });

    it('sameData compares JSON payloads by value', () => {
        expect(sameData([{ a: 1 }], [{ a: 1 }])).toBe(true);
        expect(sameData([{ a: 1 }], [{ a: 2 }])).toBe(false);
    });
});
