<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Helper\Ingredient;

/**
 * Knowledge about the units the ingredient parser understands.
 *
 * Every unit maps to a canonical symbol, a dimension (volume, mass or count)
 * and a factor to the base unit of that dimension (ml for volume, g for mass).
 * Count units have no conversion factor.
 */
class UnitRegistry {
	public const DIMENSION_VOLUME = 'volume';
	public const DIMENSION_MASS = 'mass';
	public const DIMENSION_COUNT = 'count';

	/** @var array<string, array{unit: string, dimension: string, factor: float}> */
	private const UNITS = [
		// volume, base: ml
		'tsp' => ['unit' => 'tsp', 'dimension' => self::DIMENSION_VOLUME, 'factor' => 4.92892],
		'tbsp' => ['unit' => 'tbsp', 'dimension' => self::DIMENSION_VOLUME, 'factor' => 14.7868],
		'cup' => ['unit' => 'cup', 'dimension' => self::DIMENSION_VOLUME, 'factor' => 236.588],
		'floz' => ['unit' => 'fl oz', 'dimension' => self::DIMENSION_VOLUME, 'factor' => 29.5735],
		'pint' => ['unit' => 'pint', 'dimension' => self::DIMENSION_VOLUME, 'factor' => 473.176],
		'quart' => ['unit' => 'quart', 'dimension' => self::DIMENSION_VOLUME, 'factor' => 946.353],
		'gallon' => ['unit' => 'gallon', 'dimension' => self::DIMENSION_VOLUME, 'factor' => 3785.41],
		'ml' => ['unit' => 'ml', 'dimension' => self::DIMENSION_VOLUME, 'factor' => 1.0],
		'cl' => ['unit' => 'cl', 'dimension' => self::DIMENSION_VOLUME, 'factor' => 10.0],
		'dl' => ['unit' => 'dl', 'dimension' => self::DIMENSION_VOLUME, 'factor' => 100.0],
		'l' => ['unit' => 'l', 'dimension' => self::DIMENSION_VOLUME, 'factor' => 1000.0],
		// mass, base: g
		'g' => ['unit' => 'g', 'dimension' => self::DIMENSION_MASS, 'factor' => 1.0],
		'kg' => ['unit' => 'kg', 'dimension' => self::DIMENSION_MASS, 'factor' => 1000.0],
		'mg' => ['unit' => 'mg', 'dimension' => self::DIMENSION_MASS, 'factor' => 0.001],
		'oz' => ['unit' => 'oz', 'dimension' => self::DIMENSION_MASS, 'factor' => 28.3495],
		'lb' => ['unit' => 'lb', 'dimension' => self::DIMENSION_MASS, 'factor' => 453.592],
		// count units (not convertible)
		'clove' => ['unit' => 'clove', 'dimension' => self::DIMENSION_COUNT, 'factor' => 0.0],
		'can' => ['unit' => 'can', 'dimension' => self::DIMENSION_COUNT, 'factor' => 0.0],
		'package' => ['unit' => 'package', 'dimension' => self::DIMENSION_COUNT, 'factor' => 0.0],
		'pinch' => ['unit' => 'pinch', 'dimension' => self::DIMENSION_COUNT, 'factor' => 0.0],
		'dash' => ['unit' => 'dash', 'dimension' => self::DIMENSION_COUNT, 'factor' => 0.0],
		'stick' => ['unit' => 'stick', 'dimension' => self::DIMENSION_COUNT, 'factor' => 0.0],
		'slice' => ['unit' => 'slice', 'dimension' => self::DIMENSION_COUNT, 'factor' => 0.0],
		'bunch' => ['unit' => 'bunch', 'dimension' => self::DIMENSION_COUNT, 'factor' => 0.0],
		'head' => ['unit' => 'head', 'dimension' => self::DIMENSION_COUNT, 'factor' => 0.0],
		'sprig' => ['unit' => 'sprig', 'dimension' => self::DIMENSION_COUNT, 'factor' => 0.0],
		'stalk' => ['unit' => 'stalk', 'dimension' => self::DIMENSION_COUNT, 'factor' => 0.0],
		'piece' => ['unit' => 'piece', 'dimension' => self::DIMENSION_COUNT, 'factor' => 0.0],
	];

	/**
	 * Alias (already normalised: lower case, no trailing dots) to unit key.
	 *
	 * @var array<string, string>
	 */
	private const ALIASES = [
		't' => 'tsp',
		'tsp' => 'tsp',
		'tsps' => 'tsp',
		'teaspoon' => 'tsp',
		'teaspoons' => 'tsp',
		'tbsp' => 'tbsp',
		'tbsps' => 'tbsp',
		'tablespoon' => 'tbsp',
		'tablespoons' => 'tbsp',
		'tb' => 'tbsp',
		'c' => 'cup',
		'cup' => 'cup',
		'cups' => 'cup',
		'fl oz' => 'floz',
		'floz' => 'floz',
		'fluid ounce' => 'floz',
		'fluid ounces' => 'floz',
		'pint' => 'pint',
		'pints' => 'pint',
		'pt' => 'pint',
		'quart' => 'quart',
		'quarts' => 'quart',
		'qt' => 'quart',
		'gallon' => 'gallon',
		'gallons' => 'gallon',
		'gal' => 'gallon',
		'ml' => 'ml',
		'milliliter' => 'ml',
		'milliliters' => 'ml',
		'millilitre' => 'ml',
		'millilitres' => 'ml',
		'cl' => 'cl',
		'dl' => 'dl',
		'l' => 'l',
		'liter' => 'l',
		'liters' => 'l',
		'litre' => 'l',
		'litres' => 'l',
		'g' => 'g',
		'gr' => 'g',
		'gram' => 'g',
		'grams' => 'g',
		'kg' => 'kg',
		'kilogram' => 'kg',
		'kilograms' => 'kg',
		'mg' => 'mg',
		'oz' => 'oz',
		'ounce' => 'oz',
		'ounces' => 'oz',
		'lb' => 'lb',
		'lbs' => 'lb',
		'pound' => 'lb',
		'pounds' => 'lb',
		'clove' => 'clove',
		'cloves' => 'clove',
		'can' => 'can',
		'cans' => 'can',
		'package' => 'package',
		'packages' => 'package',
		'pkg' => 'package',
		'pkgs' => 'package',
		'packet' => 'package',
		'packets' => 'package',
		'pinch' => 'pinch',
		'pinches' => 'pinch',
		'dash' => 'dash',
		'dashes' => 'dash',
		'stick' => 'stick',
		'sticks' => 'stick',
		'slice' => 'slice',
		'slices' => 'slice',
		'bunch' => 'bunch',
		'bunches' => 'bunch',
		'head' => 'head',
		'heads' => 'head',
		'sprig' => 'sprig',
		'sprigs' => 'sprig',
		'stalk' => 'stalk',
		'stalks' => 'stalk',
		'piece' => 'piece',
		'pieces' => 'piece',
	];

	/**
	 * @return array{unit: string, dimension: string, factor: float}|null
	 */
	public function lookup(string $token): ?array {
		$key = self::ALIASES[$token] ?? null;

		if ($key === null) {
			return null;
		}

		return self::UNITS[$key];
	}

	public function getDimensionOf(string $unit): ?string {
		foreach (self::UNITS as $entry) {
			if ($entry['unit'] === $unit) {
				return $entry['dimension'];
			}
		}

		return null;
	}

	public function getFactorOf(string $unit): float {
		foreach (self::UNITS as $entry) {
			if ($entry['unit'] === $unit) {
				return $entry['factor'];
			}
		}

		return 1.0;
	}
}
