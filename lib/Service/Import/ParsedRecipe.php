<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service\Import;

/**
 * A single recipe read from an import file.
 */
final class ParsedRecipe {
	/**
	 * @param string $name Human readable name used for progress reporting
	 * @param array $json Recipe data in the cookbook JSON format
	 * @param ?string $imageData Raw image bytes if the file embeds an image
	 * @param ?string $source Source of the recipe (URL or file) for reporting
	 */
	public function __construct(
		public readonly string $name,
		public readonly array $json,
		public readonly ?string $imageData = null,
		public readonly ?string $source = null,
	) {
	}
}
