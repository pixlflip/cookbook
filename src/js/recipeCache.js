// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

/**
 * In-memory cache for the recipe list and recently opened recipes.
 *
 * The views render cached data immediately and refresh it from the server in
 * the background (stale-while-revalidate), so moving between the list and a
 * recipe does not wait for a round trip. Any write through the API interface
 * invalidates the affected entries. The cache lives only as long as the page;
 * a reload always starts fresh.
 */

const MAX_RECIPES = 50;

let list = null;
const recipes = new Map();
const pending = new Map();
// Bumped on every invalidation so a request that started before a write
// cannot put its (now stale) answer back into the cache.
let generation = 0;

function remember(id, data) {
    const key = String(id);
    recipes.delete(key);
    recipes.set(key, { data, at: Date.now() });
    while (recipes.size > MAX_RECIPES) {
        recipes.delete(recipes.keys().next().value);
    }
}

export function getCachedList() {
    return list;
}

export function setCachedList(data) {
    list = Array.isArray(data) ? data : null;
}

/** Current invalidation generation; see {@link isCurrent}. */
export function currentGeneration() {
    return generation;
}

/** True if no write invalidated the cache since `startedAt` was taken. */
export function isCurrent(startedAt) {
    return startedAt === generation;
}

export function getCachedRecipe(id) {
    return recipes.get(String(id))?.data ?? null;
}

/**
 * True if the recipe was fetched less than `maxAgeMs` ago, i.e. a background
 * refresh would almost certainly return the same data.
 */
export function isRecipeFresh(id, maxAgeMs) {
    const entry = recipes.get(String(id));
    return !!entry && Date.now() - entry.at < maxAgeMs;
}

export function setCachedRecipe(id, data) {
    if (data && typeof data === 'object') {
        // Keep a private copy: callers (e.g. the editor) mutate the objects
        // they get back from the API.
        remember(id, JSON.parse(JSON.stringify(data)));
    }
}

/**
 * Fetch a recipe once and cache it. Concurrent calls for the same id share
 * one request. Errors are swallowed: prefetching is only a hint, the view
 * does its own load and error handling.
 *
 * @param {string|number} id Recipe id
 * @param {(id: string|number) => Promise<{data: object}>} fetcher Loader
 * @return {Promise<object|null>}
 */
export function prefetchRecipe(id, fetcher) {
    const key = String(id);
    if (recipes.has(key)) {
        return Promise.resolve(recipes.get(key).data);
    }
    if (pending.has(key)) {
        return pending.get(key);
    }
    const startedAt = generation;
    const request = fetcher(id)
        .then((response) => {
            if (startedAt === generation) {
                setCachedRecipe(key, response.data);
            }
            return response.data;
        })
        .catch(() => null)
        .finally(() => pending.delete(key));
    pending.set(key, request);
    return request;
}

/**
 * The in-flight prefetch for a recipe, if any, so a view can wait for it
 * instead of sending a second request for the same recipe.
 *
 * @param {string|number} id Recipe id
 * @return {Promise<object|null>|null}
 */
export function getPendingRecipe(id) {
    return pending.get(String(id)) ?? null;
}

export function invalidateRecipe(id) {
    generation += 1;
    if (id !== undefined && id !== null) {
        recipes.delete(String(id));
        pending.delete(String(id));
    }
    list = null;
}

export function invalidateAll() {
    generation += 1;
    list = null;
    recipes.clear();
    pending.clear();
}

/**
 * Cheap structural comparison for JSON API payloads, used to skip re-renders
 * when a background refresh returns the same data.
 */
export function sameData(a, b) {
    if (a === b) return true;
    try {
        return JSON.stringify(a) === JSON.stringify(b);
    } catch {
        return false;
    }
}
