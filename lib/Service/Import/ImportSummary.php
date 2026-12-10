<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service\Import;

/**
 * Result of importing a collection of recipes from one file.
 */
final class ImportSummary {
	public const STATUS_IMPORTED = 'imported';
	public const STATUS_DUPLICATE = 'duplicate';
	public const STATUS_FAILED = 'failed';

	public string $format = '';
	public int $imported = 0;
	public int $duplicates = 0;
	public int $failed = 0;

	/** @var array<array{name: string, status: string, reason?: string}> */
	public array $entries = [];

	public function addEntry(string $name, string $status, ?string $reason = null): void {
		switch ($status) {
			case self::STATUS_IMPORTED:
				$this->imported++;
				break;
			case self::STATUS_DUPLICATE:
				$this->duplicates++;
				break;
			default:
				$status = self::STATUS_FAILED;
				$this->failed++;
				break;
		}

		$entry = ['name' => $name, 'status' => $status];
		if ($reason !== null && $reason !== '') {
			$entry['reason'] = $reason;
		}

		$this->entries[] = $entry;
	}

	public function getTotal(): int {
		return count($this->entries);
	}

	public function toArray(): array {
		return [
			'format' => $this->format,
			'imported' => $this->imported,
			'duplicates' => $this->duplicates,
			'failed' => $this->failed,
			'total' => $this->getTotal(),
			'entries' => $this->entries,
		];
	}
}
