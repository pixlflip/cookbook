<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service\Import;

/**
 * Stores an imported recipe in the cookbook.
 *
 * This is the seam between the (pure) import parsing and the Nextcloud
 * filesystem so that the parsing can be tested without a running server.
 */
interface RecipeSinkInterface {
	/**
	 * Store a recipe.
	 *
	 * @param ParsedRecipe $recipe The recipe to store
	 * @param bool $copyOnDuplicate If true, store a copy instead of reporting a duplicate
	 * @return string One of the ImportSummary status constants
	 * @throws \OCA\Cookbook\Exception\RecipeExistsException If the recipe exists and $copyOnDuplicate is false
	 */
	public function store(ParsedRecipe $recipe, bool $copyOnDuplicate): string;
}
