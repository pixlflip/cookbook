<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service\Import;

/**
 * Reads recipes from one kind of import file.
 */
interface RecipeFileParserInterface {
	/**
	 * Human readable format name shown to the user.
	 */
	public function getName(): string;

	/**
	 * Whether this parser can handle the given file.
	 *
	 * @param string $path Path to the uploaded file
	 * @param string $fileName Original file name
	 * @param string $mimeType Declared mime type (may be empty or wrong)
	 */
	public function supports(string $path, string $fileName, string $mimeType): bool;

	/**
	 * Parse the file recipe by recipe.
	 *
	 * Implementations should not load the whole file into memory where the
	 * format allows incremental processing (e.g. zip based formats).
	 *
	 * @return \Generator<ParsedRecipe>
	 * @throws \OCA\Cookbook\Exception\ImportException If the file cannot be parsed
	 */
	public function parse(string $path, string $fileName): \Generator;
}
