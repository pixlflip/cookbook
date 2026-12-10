<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Helper;

/**
 * Extracts a numeric serving count from the free-form schema.org recipeYield
 * field. It may be a number, a string like "4 servings" or an array.
 */
class RecipeYieldHelper {
	public function parse(mixed $recipeYield): ?float {
		if ($recipeYield === null) {
			return null;
		}

		if (is_int($recipeYield) || is_float($recipeYield)) {
			return $recipeYield > 0 ? (float)$recipeYield : null;
		}

		if (is_array($recipeYield)) {
			foreach ($recipeYield as $candidate) {
				$parsed = $this->parse($candidate);
				if ($parsed !== null) {
					return $parsed;
				}
			}

			return null;
		}

		if (!is_string($recipeYield)) {
			return null;
		}

		// First number in the string, also handling "4-6" by taking the lower bound.
		if (preg_match('/\d+(?:[.,]\d+)?/', $recipeYield, $m)) {
			$value = (float)str_replace(',', '.', $m[0]);

			return $value > 0 ? $value : null;
		}

		return null;
	}
}
