<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Exception;

/**
 * Thrown when an id from the request does not have the expected format.
 */
class InvalidIdException extends \InvalidArgumentException {
}
