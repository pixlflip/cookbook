<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service\Import;

use OCA\Cookbook\Exception\RecipeExistsException;
use OCA\Cookbook\Service\RecipeService;

/**
 * Stores imported recipes through the regular cookbook recipe service.
 */
class RecipeServiceSink implements RecipeSinkInterface {
	public function __construct(
		private RecipeService $recipeService,
	) {
	}

	public function store(ParsedRecipe $recipe, bool $copyOnDuplicate): string {
		try {
			$this->recipeService->addRecipe($recipe->json, null, $recipe->imageData);

			return ImportSummary::STATUS_IMPORTED;
		} catch (RecipeExistsException $e) {
			if (!$copyOnDuplicate) {
				throw $e;
			}

			$baseName = (string)($recipe->json['name'] ?? 'Imported recipe');

			for ($i = 2; $i <= 50; $i++) {
				$json = $recipe->json;
				$json['name'] = sprintf('%s (%d)', $baseName, $i);

				try {
					$this->recipeService->addRecipe($json, null, $recipe->imageData);

					return ImportSummary::STATUS_IMPORTED;
				} catch (RecipeExistsException $inner) {
					continue;
				}
			}

			throw $e;
		}
	}
}
