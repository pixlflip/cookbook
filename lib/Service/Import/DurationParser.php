<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service\Import;

/**
 * Convert the many ways recipe apps store durations into ISO 8601.
 *
 * The cookbook filters expect ISO 8601 durations (PT#H#M#S). Imported files
 * often contain human readable strings ("1 hr 30 mins") or plain minutes.
 */
final class DurationParser {
	/**
	 * @param mixed $value The raw value from an import file
	 * @return ?string An ISO 8601 duration or null if it cannot be parsed
	 */
	public static function toIso($value): ?string {
		if ($value === null || $value === '') {
			return null;
		}

		if (is_int($value) || (is_string($value) && preg_match('/^\d+$/', trim($value)))) {
			return self::minutesToIso((int)$value);
		}

		if (!is_string($value)) {
			return null;
		}

		$value = trim($value);

		if (preg_match('/^P(T.*)?$/i', $value)) {
			// Already ISO 8601
			return strtoupper($value);
		}

		if (preg_match('/^(\d+):(\d{1,2})(?::(\d{1,2}))?$/', $value, $m)) {
			// HH:MM or HH:MM:SS
			$seconds = isset($m[3]) ? (int)$m[3] : 0;

			if ($seconds === 0) {
				return sprintf('PT%dH%dM', (int)$m[1], (int)$m[2]);
			}

			return sprintf('PT%dH%dM%dS', (int)$m[1], (int)$m[2], $seconds);
		}

		$minutes = 0;
		if (preg_match('/(\d+)\s*(?:hours?|hrs?|h)\b/i', $value, $m)) {
			$minutes += 60 * (int)$m[1];
		}
		if (preg_match('/(\d+)\s*(?:minutes?|mins?|m)\b/i', $value, $m)) {
			$minutes += (int)$m[1];
		}
		if (preg_match('/(\d+)\s*(?:days?|d)\b/i', $value, $m)) {
			$minutes += 60 * 24 * (int)$m[1];
		}

		if ($minutes === 0) {
			return null;
		}

		return self::minutesToIso($minutes);
	}

	private static function minutesToIso(int $minutes): string {
		$hours = intdiv($minutes, 60);
		$minutes %= 60;

		return sprintf('PT%dH%dM', $hours, $minutes);
	}
}
