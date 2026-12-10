<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Helper;

use OCA\Cookbook\Exception\InvalidIdException;

/**
 * Validates the opaque ids used by the meal plan and the shopping lists.
 *
 * Ids are generated as bin2hex(random_bytes(8)), i.e. exactly 16 lowercase
 * hexadecimal characters. They are used in file paths, so anything else must
 * be rejected before it reaches the filesystem.
 */
class IdValidator {
	public const PATTERN = '/^[a-f0-9]{16}\z/';

	public static function isValid(mixed $id): bool {
		return is_string($id) && preg_match(self::PATTERN, $id) === 1;
	}

	/**
	 * @throws InvalidIdException if the id is not valid
	 */
	public static function assertValid(mixed $id, string $what = 'id'): string {
		if (!self::isValid($id)) {
			throw new InvalidIdException('Invalid ' . $what);
		}

		return $id;
	}
}
