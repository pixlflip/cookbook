<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Helper\Ingredient;

/**
 * Merges parsed ingredient lines that refer to the same ingredient.
 *
 * Quantities are summed when units are identical or convertible within one
 * dimension (volume or mass). Count units (cloves, cans, ...) are only summed
 * when they are identical. Unparseable lines are never dropped: they are
 * passed through verbatim.
 */
class IngredientMerger {
	private UnitRegistry $units;

	public function __construct(?UnitRegistry $units = null) {
		$this->units = $units ?? new UnitRegistry();
	}

	/**
	 * @param array<int, array{ingredient: ParsedIngredient, recipeId?: int|null, recipeName?: string|null}> $sources
	 * @return array<int, array<string, mixed>>
	 */
	public function merge(array $sources): array {
		/** @var array<string, array<string, mixed>> $groups */
		$groups = [];

		foreach ($sources as $source) {
			$ingredient = $source['ingredient'];
			$recipe = [
				'id' => $source['recipeId'] ?? null,
				'name' => $source['recipeName'] ?? null,
			];

			if (!$ingredient->parsed) {
				$key = 'raw:' . mb_strtolower(trim($ingredient->raw));
				if (!isset($groups[$key])) {
					$groups[$key] = [
						'name' => $ingredient->raw,
						'text' => $ingredient->raw,
						'quantity' => null,
						'quantityMax' => null,
						'unit' => null,
						'dimension' => null,
						'parsed' => false,
						'raw' => [],
						'recipes' => [],
					];
				}
				$groups[$key]['raw'][] = $ingredient->raw;
				$this->addRecipe($groups[$key]['recipes'], $recipe);
				continue;
			}

			$name = mb_strtolower(trim($ingredient->name));
			$bucket = $ingredient->dimension === UnitRegistry::DIMENSION_COUNT || $ingredient->unit === null
				? 'count:' . ($ingredient->unit ?? '')
				: $ingredient->dimension;
			$key = $name . '|' . $bucket;

			if (!isset($groups[$key])) {
				$groups[$key] = [
					'name' => $ingredient->name,
					'text' => '',
					'quantity' => 0.0,
					'quantityMax' => null,
					'unit' => $ingredient->unit,
					'dimension' => $ingredient->dimension,
					'parsed' => true,
					'raw' => [],
					'recipes' => [],
					'_base' => 0.0,
					'_unitBase' => [],
				];
			}

			$group = &$groups[$key];
			$qty = $ingredient->quantity ?? 0.0;
			$qtyMax = $ingredient->quantityMax;

			if ($ingredient->dimension === UnitRegistry::DIMENSION_VOLUME || $ingredient->dimension === UnitRegistry::DIMENSION_MASS) {
				$factor = $this->units->getFactorOf($ingredient->unit ?? '');
				$group['_base'] += $qty * $factor;
				if ($qtyMax !== null) {
					$group['_baseMax'] = ($group['_baseMax'] ?? 0.0) + $qtyMax * $factor;
				}
				$unitKey = $ingredient->unit ?? '';
				$group['_unitBase'][$unitKey] = ($group['_unitBase'][$unitKey] ?? 0.0) + $qty * $factor;
			} else {
				$group['quantity'] += $qty;
				if ($qtyMax !== null) {
					$group['quantityMax'] = ($group['quantityMax'] ?? 0.0) + $qtyMax;
				}
			}

			$group['raw'][] = $ingredient->raw;
			$this->addRecipe($group['recipes'], $recipe);
			unset($group);
		}

		$result = [];
		foreach ($groups as $group) {
			if ($group['parsed'] && ($group['dimension'] === UnitRegistry::DIMENSION_VOLUME || $group['dimension'] === UnitRegistry::DIMENSION_MASS)) {
				// Pick the unit that contributed the most to the merged amount.
				$unit = $group['unit'];
				$best = -1.0;
				foreach ($group['_unitBase'] as $candidate => $base) {
					if ($base > $best) {
						$best = $base;
						$unit = $candidate === '' ? null : $candidate;
					}
				}
				$factor = $unit === null ? 1.0 : $this->units->getFactorOf($unit);
				$group['quantity'] = $factor > 0 ? $group['_base'] / $factor : $group['_base'];
				$group['unit'] = $unit;
				if (isset($group['_baseMax'])) {
					$group['quantityMax'] = $factor > 0 ? $group['_baseMax'] / $factor : $group['_baseMax'];
				}
			}

			unset($group['_base'], $group['_baseMax'], $group['_unitBase']);
			$group['text'] = $group['parsed'] ? $this->formatText($group) : $group['text'];
			$result[] = $group;
		}

		return $result;
	}

	/**
	 * @param array<int, array{id: int|null, name: string|null}> $recipes
	 * @param array{id: int|null, name: string|null} $recipe
	 */
	private function addRecipe(array &$recipes, array $recipe): void {
		if ($recipe['id'] === null && $recipe['name'] === null) {
			return;
		}

		foreach ($recipes as $existing) {
			if ($existing['id'] === $recipe['id'] && $existing['name'] === $recipe['name']) {
				return;
			}
		}

		$recipes[] = $recipe;
	}

	/**
	 * @param array<string, mixed> $group
	 */
	private function formatText(array $group): string {
		$quantity = $this->formatNumber((float)$group['quantity']);
		if ($group['quantityMax'] !== null) {
			$quantity .= '-' . $this->formatNumber((float)$group['quantityMax']);
		}

		$parts = [$quantity];
		if ($group['unit'] !== null) {
			$parts[] = $group['unit'];
		}
		$parts[] = $group['name'];

		return trim(implode(' ', $parts));
	}

	private function formatNumber(float $value): string {
		$rounded = round($value, 2);
		if (abs($rounded - round($rounded)) < 0.00001) {
			return (string)(int)round($rounded);
		}

		return rtrim(rtrim(number_format($rounded, 2, '.', ''), '0'), '.');
	}
}
