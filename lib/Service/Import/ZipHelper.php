<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service\Import;

use OCA\Cookbook\Exception\ImportException;
use OCP\IL10N;

/**
 * Helpers to read zip based import files safely.
 *
 * Files are never extracted to disk. Entries are read into memory one at a
 * time with size limits, which avoids zip-slip path traversal entirely. Names
 * are still validated so that a malformed archive is rejected early.
 */
final class ZipHelper {
	public const MAX_ENTRY_BYTES = 20 * 1024 * 1024;
	public const MAX_TOTAL_BYTES = 200 * 1024 * 1024;

	public static function isZip(string $path): bool {
		$handle = @fopen($path, 'rb');
		if ($handle === false) {
			return false;
		}

		$magic = fread($handle, 4);
		fclose($handle);

		return $magic === "PK\x03\x04" || $magic === "PK\x05\x06";
	}

	public static function open(string $path, IL10N $l): \ZipArchive {
		$zip = new \ZipArchive();
		$result = $zip->open($path, \ZipArchive::RDONLY);

		if ($result !== true) {
			throw new ImportException($l->t('Cannot open the archive: %s', [(string)$result]), step: 'import');
		}

		return $zip;
	}

	/**
	 * Assert that an entry name does not try to escape the archive root.
	 */
	public static function assertSafeName(string $name, IL10N $l): void {
		$normalized = str_replace('\\', '/', $name);

		if (
			$normalized === ''
			|| str_starts_with($normalized, '/')
			|| preg_match('#(^|/)\.\.(/|$)#', $normalized)
			|| str_contains($normalized, "\0")
		) {
			throw new ImportException($l->t('The archive contains an unsafe file name: %s', [$name]), step: 'import');
		}
	}

	/**
	 * Iterate over all readable, non-directory entries.
	 *
	 * @return \Generator<int, string> index => entry name
	 */
	public static function entries(\ZipArchive $zip, IL10N $l): \Generator {
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = $zip->getNameIndex($i);
			if ($name === false) {
				continue;
			}

			self::assertSafeName($name, $l);

			if (str_ends_with($name, '/')) {
				continue;
			}

			yield $i => $name;
		}
	}

	/**
	 * Read one entry with a size limit.
	 *
	 * @param int $totalBytes Running total, updated by this call
	 */
	public static function readEntry(\ZipArchive $zip, int $index, int &$totalBytes, IL10N $l): string {
		$stat = $zip->statIndex($index);
		$size = $stat['size'] ?? 0;

		if ($size > self::MAX_ENTRY_BYTES) {
			throw new ImportException($l->t('An entry of the archive is too large (%s bytes).', [$size]), step: 'import');
		}

		// Cap the read itself: the size in the central directory is attacker controlled.
		$content = $zip->getFromIndex($index, self::MAX_ENTRY_BYTES + 1);
		if ($content === false) {
			throw new ImportException($l->t('Could not read an entry from the archive.'), step: 'import');
		}
		if (strlen($content) > self::MAX_ENTRY_BYTES) {
			throw new ImportException($l->t('An entry of the archive is too large.'), step: 'import');
		}

		$totalBytes += strlen($content);
		if ($totalBytes > self::MAX_TOTAL_BYTES) {
			throw new ImportException($l->t('The archive is too large when uncompressed.'), step: 'import');
		}

		return $content;
	}
}
