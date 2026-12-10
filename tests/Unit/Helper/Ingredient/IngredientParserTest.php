<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Helper\Ingredient;

use OCA\Cookbook\Helper\Ingredient\IngredientParser;
use OCA\Cookbook\Helper\Ingredient\UnitRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IngredientParserTest extends TestCase {
	private IngredientParser $sut;

	protected function setUp(): void {
		parent::setUp();
		$this->sut = new IngredientParser();
	}

	/**
	 * @return array<string, array{0: string, 1: bool, 2: ?float, 3: ?float, 4: ?string, 5: ?string, 6: string}>
	 */
	public static function dpIngredients(): array {
		return [
			'plain cups' => ['2 cups flour', true, 2.0, null, 'cup', UnitRegistry::DIMENSION_VOLUME, 'flour'],
			'mixed number' => ['1 1/2 cups milk', true, 1.5, null, 'cup', UnitRegistry::DIMENSION_VOLUME, 'milk'],
			'unicode half' => ['½ tsp salt', true, 0.5, null, 'tsp', UnitRegistry::DIMENSION_VOLUME, 'salt'],
			'unicode mixed' => ['1½ tbsp sugar', true, 1.5, null, 'tbsp', UnitRegistry::DIMENSION_VOLUME, 'sugar'],
			'unicode three quarters' => ['1 ¾ cups flour', true, 1.75, null, 'cup', UnitRegistry::DIMENSION_VOLUME, 'flour'],
			'range dash' => ['2-3 cloves garlic', true, 2.0, 3.0, 'clove', UnitRegistry::DIMENSION_COUNT, 'garlic'],
			'range to' => ['2 to 3 tablespoons olive oil', true, 2.0, 3.0, 'tbsp', UnitRegistry::DIMENSION_VOLUME, 'olive oil'],
			'range en dash' => ['1–2 tsp chili flakes', true, 1.0, 2.0, 'tsp', UnitRegistry::DIMENSION_VOLUME, 'chili flakes'],
			'metric grams' => ['400 g flour', true, 400.0, null, 'g', UnitRegistry::DIMENSION_MASS, 'flour'],
			'attached unit' => ['500g pasta', true, 500.0, null, 'g', UnitRegistry::DIMENSION_MASS, 'pasta'],
			'kilograms' => ['1 kg potatoes', true, 1.0, null, 'kg', UnitRegistry::DIMENSION_MASS, 'potatoes'],
			'ounces' => ['8 oz cream cheese', true, 8.0, null, 'oz', UnitRegistry::DIMENSION_MASS, 'cream cheese'],
			'pounds' => ['2 pounds chicken', true, 2.0, null, 'lb', UnitRegistry::DIMENSION_MASS, 'chicken'],
			'parenthetical note' => ['1 (14 oz) can diced tomatoes', true, 1.0, null, 'can', UnitRegistry::DIMENSION_COUNT, 'diced tomatoes'],
			'parenthetical volume' => ['1 cup (240 ml) milk', true, 1.0, null, 'cup', UnitRegistry::DIMENSION_VOLUME, 'milk'],
			'no unit' => ['3 large eggs', true, 3.0, null, null, null, 'large eggs'],
			'juice of lemon unparseable' => ['juice of 1 lemon', false, null, null, null, null, 'juice of 1 lemon'],
			'to taste unparseable' => ['Salt and pepper to taste', false, null, null, null, null, 'Salt and pepper to taste'],
			'half cup abbreviation' => ['1/2 c butter', true, 0.5, null, 'cup', UnitRegistry::DIMENSION_VOLUME, 'butter'],
			'uppercase T' => ['2 T. olive oil', true, 2.0, null, 'tbsp', UnitRegistry::DIMENSION_VOLUME, 'olive oil'],
			'lowercase t' => ['2 t salt', true, 2.0, null, 'tsp', UnitRegistry::DIMENSION_VOLUME, 'salt'],
			'millilitres' => ['250 ml water', true, 250.0, null, 'ml', UnitRegistry::DIMENSION_VOLUME, 'water'],
			'litres' => ['1 l stock', true, 1.0, null, 'l', UnitRegistry::DIMENSION_VOLUME, 'stock'],
			'decilitres' => ['1.5 dl cream', true, 1.5, null, 'dl', UnitRegistry::DIMENSION_VOLUME, 'cream'],
			'centilitres' => ['20 cl wine', true, 20.0, null, 'cl', UnitRegistry::DIMENSION_VOLUME, 'wine'],
			'package' => ['1 package tofu', true, 1.0, null, 'package', UnitRegistry::DIMENSION_COUNT, 'tofu'],
			'slices' => ['2 slices bread', true, 2.0, null, 'slice', UnitRegistry::DIMENSION_COUNT, 'bread'],
			'pinch' => ['1 pinch cayenne', true, 1.0, null, 'pinch', UnitRegistry::DIMENSION_COUNT, 'cayenne'],
			'a pinch unparseable' => ['a pinch of cayenne', false, null, null, null, null, 'a pinch of cayenne'],
			'dashes' => ['3 dashes bitters', true, 3.0, null, 'dash', UnitRegistry::DIMENSION_COUNT, 'bitters'],
			'stick' => ['1 stick butter', true, 1.0, null, 'stick', UnitRegistry::DIMENSION_COUNT, 'butter'],
			'can with note' => ['1 can (400 g) chickpeas', true, 1.0, null, 'can', UnitRegistry::DIMENSION_COUNT, 'chickpeas'],
			'of after unit' => ['2 tablespoons of soy sauce', true, 2.0, null, 'tbsp', UnitRegistry::DIMENSION_VOLUME, 'soy sauce'],
			'quarter teaspoon' => ['1/4 teaspoon pepper', true, 0.25, null, 'tsp', UnitRegistry::DIMENSION_VOLUME, 'pepper'],
			'fluid ounces' => ['1 fl oz vanilla', true, 1.0, null, 'fl oz', UnitRegistry::DIMENSION_VOLUME, 'vanilla'],
			'fluid ounces dots' => ['6 fl. oz. tomato paste', true, 6.0, null, 'fl oz', UnitRegistry::DIMENSION_VOLUME, 'tomato paste'],
			'quarts' => ['2 qt water', true, 2.0, null, 'quart', UnitRegistry::DIMENSION_VOLUME, 'water'],
			'gallons' => ['1 gal cider', true, 1.0, null, 'gallon', UnitRegistry::DIMENSION_VOLUME, 'cider'],
			'ounces chocolate' => ['12 ounces chocolate', true, 12.0, null, 'oz', UnitRegistry::DIMENSION_MASS, 'chocolate'],
			'bunch' => ['1 bunch parsley', true, 1.0, null, 'bunch', UnitRegistry::DIMENSION_COUNT, 'parsley'],
			'heads' => ['2 heads lettuce', true, 2.0, null, 'head', UnitRegistry::DIMENSION_COUNT, 'lettuce'],
			'sprigs' => ['3 sprigs thyme', true, 3.0, null, 'sprig', UnitRegistry::DIMENSION_COUNT, 'thyme'],
			'clove with preparation' => ['1 clove garlic, minced', true, 1.0, null, 'clove', UnitRegistry::DIMENSION_COUNT, 'garlic, minced'],
			'descriptor kept' => ['1 cup all-purpose flour', true, 1.0, null, 'cup', UnitRegistry::DIMENSION_VOLUME, 'all-purpose flour'],
			'empty line' => ['', false, null, null, null, null, ''],
		];
	}

	#[DataProvider('dpIngredients')]
	public function testParse(
		string $line,
		bool $parsed,
		?float $quantity,
		?float $quantityMax,
		?string $unit,
		?string $dimension,
		string $name,
	): void {
		$result = $this->sut->parse($line);

		$this->assertSame($parsed, $result->parsed, 'parsed flag');
		$this->assertSame($line, $result->raw, 'raw text is kept');
		$this->assertEqualsWithDelta($quantity, $result->quantity, 0.00001, 'quantity');
		$this->assertEqualsWithDelta($quantityMax, $result->quantityMax, 0.00001, 'max quantity');
		$this->assertSame($unit, $result->unit, 'unit');
		$this->assertSame($dimension, $result->dimension, 'dimension');
		$this->assertSame($name, $result->name, 'name');
	}

	public function testNotesAreExtracted(): void {
		$result = $this->sut->parse('1 (14 oz) can diced tomatoes');

		$this->assertSame('14 oz', $result->notes);
	}

	public function testUnparseableLineKeepsRawText(): void {
		$result = $this->sut->parse('Salt and pepper to taste');

		$this->assertFalse($result->parsed);
		$this->assertSame('Salt and pepper to taste', $result->name);
		$this->assertNull($result->quantity);
	}
}
