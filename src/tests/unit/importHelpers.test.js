// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

import { describe, expect, it } from 'vitest';
import { parseUrlList, summarizeImportResults } from '../../js/importHelpers';

describe('parseUrlList', () => {
    it('splits lines and trims them', () => {
        expect(
            parseUrlList('https://a.example/1\n  https://b.example/2  \n'),
        ).toEqual(['https://a.example/1', 'https://b.example/2']);
    });

    it('drops empty lines, comments and non-http entries', () => {
        expect(
            parseUrlList(
                '# comment\n\nftp://x\njavascript:alert(1)\nhttps://ok.example/',
            ),
        ).toEqual(['https://ok.example/']);
    });

    it('removes duplicates while keeping order', () => {
        expect(
            parseUrlList('https://a/\nhttps://b/\nhttps://a/\nhttps://c/'),
        ).toEqual(['https://a/', 'https://b/', 'https://c/']);
    });

    it('handles empty input', () => {
        expect(parseUrlList('')).toEqual([]);
        expect(parseUrlList(undefined)).toEqual([]);
    });
});

describe('summarizeImportResults', () => {
    it('counts the statuses', () => {
        expect(
            summarizeImportResults([
                { status: 'imported' },
                { status: 'imported' },
                { status: 'duplicate' },
                { status: 'failed' },
                { status: 'weird' },
            ]),
        ).toEqual({ imported: 2, duplicate: 1, failed: 2 });
    });

    it('handles empty input', () => {
        expect(summarizeImportResults([])).toEqual({
            imported: 0,
            duplicate: 0,
            failed: 0,
        });
    });
});
