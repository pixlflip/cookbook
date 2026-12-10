// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

/**
 * Split a textarea of URLs into a clean list.
 *
 * Empty lines and lines starting with '#' are ignored, duplicates are removed
 * and only http(s) URLs are kept.
 *
 * @param {string} text The pasted text
 * @return {string[]} The URLs in input order
 */
export function parseUrlList(text) {
    if (!text) {
        return [];
    }

    const seen = new Set();
    const urls = [];

    for (const line of String(text).split(/\r?\n/)) {
        const url = line.trim();

        if (url === '' || url.startsWith('#')) {
            continue;
        }

        if (!/^https?:\/\//i.test(url)) {
            continue;
        }

        if (seen.has(url)) {
            continue;
        }

        seen.add(url);
        urls.push(url);
    }

    return urls;
}

/**
 * Count the statuses of import results.
 *
 * @param {Array<{status?: string}>} results The per-item results
 * @return {{imported: number, duplicate: number, failed: number}}
 */
export function summarizeImportResults(results) {
    const summary = { imported: 0, duplicate: 0, failed: 0 };

    for (const result of results ?? []) {
        const status = result?.status;
        if (status === 'imported') {
            summary.imported += 1;
        } else if (status === 'duplicate') {
            summary.duplicate += 1;
        } else {
            summary.failed += 1;
        }
    }

    return summary;
}
