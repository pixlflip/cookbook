<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Helper\Ingredient;

use OCA\Cookbook\Helper\Ingredient\IngredientMerger;
use OCA\Cookbook\Helper\Ingredient\IngredientParser;
use PHPUnit\Framework\TestCase;

class IngredientMergerTest extends TestCase {
	private IngredientParser $parser;
	private IngredientMerger $sut;

	protected function setUp(): void {
		parent::setUp();
		$this->parser = new IngredientParser();
		$this->sut = new IngredientMerger();
	}

	/**
	 * @param array<int, array{line: string, recipeId?: int, recipeName?: string}> $lines
	 * @return array<int, array<string, mixed>>
	 */
	private function merge(array $lines): array {
		$sources = [];
		foreach ($lines as $line) {
			$sources[] = [
				'ingredient' => $this->parser->parse($line['line']),
				'recipeId' => $line['recipeId'] ?? null,
				'recipeName' => $line['recipeName'] ?? null,
			];
		}

		return $this->sut->merge($sources);
	}

	public function testSameIngredientSameUnitIsSummed(): void {
		$result = $this->merge([
			['line' => '2 cups flour', 'recipeId' => 1, 'recipeName' => 'Cake'],
			['line' => '1 cup flour', 'recipeId' => 2, 'recipeName' => 'Bread'],
		]);

		$this->assertCount(1, $result);
		$this->assertSame('flour', $result[0]['name']);
		$this->assertEqualsWithDelta(3.0, $result[0]['quantity'], 0.00001);
		$this->assertSame('cup', $result[0]['unit']);
		$this->assertSame('3 cup flour', $result[0]['text']);
		$this->assertCount(2, $result[0]['recipes']);
	}

	public function testConvertibleVolumeUnitsAreMerged(): void {
		$result = $this->merge([
			['line' => '1 cup milk', 'recipeId' => 1, 'recipeName' => 'A'],
			['line' => '240 ml milk', 'recipeId' => 2, 'recipeName' => 'B'],
		]);

		$this->assertCount(1, $result);
		$this->assertEqualsWithDelta(476.588, $result[0]['quantity'], 0.01);
		$this->assertSame('ml', $result[0]['unit']);
	}

	public function testConvertibleMassUnitsAreMerged(): void {
		$result = $this->merge([
			['line' => '500 g sugar', 'recipeId' => 1, 'recipeName' => 'A'],
			['line' => '1 lb sugar', 'recipeId' => 2, 'recipeName' => 'B'],
		]);

		$this->assertCount(1, $result);
		$this->assertEqualsWithDelta(953.592, $result[0]['quantity'], 0.01);
		$this->assertSame('g', $result[0]['unit']);
	}

	public function testSameCountUnitIsSummed(): void {
		$result = $this->merge([
			['line' => '2 cloves garlic'],
			['line' => '3 cloves garlic'],
		]);

		$this->assertCount(1, $result);
		$this->assertEqualsWithDelta(5.0, $result[0]['quantity'], 0.00001);
		$this->assertSame('5 clove garlic', $result[0]['text']);
	}

	public function testDifferentCountUnitsAreNotMerged(): void {
		$result = $this->merge([
			['line' => '2 cloves garlic'],
			['line' => '1 can garlic'],
		]);

		$this->assertCount(2, $result);
	}

	public function testVolumeAndMassStaySeparate(): void {
		$result = $this->merge([
			['line' => '1 cup flour'],
			['line' => '100 g flour'],
		]);

		$this->assertCount(2, $result);
		foreach ($result as $item) {
			$this->assertSame('flour', $item['name']);
		}
	}

	public function testDifferentIngredientsAreNotMerged(): void {
		$result = $this->merge([
			['line' => '1 cup flour'],
			['line' => '1 cup sugar'],
		]);

		$this->assertCount(2, $result);
	}

	public function testUnparseableLinesAreKeptVerbatim(): void {
		$result = $this->merge([
			['line' => 'Salt and pepper to taste'],
			['line' => '1 cup flour'],
		]);

		$this->assertCount(2, $result);
		$raw = array_values(array_filter($result, fn ($item) => $item['parsed'] === false));
		$this->assertCount(1, $raw);
		$this->assertSame('Salt and pepper to taste', $raw[0]['text']);
		$this->assertSame('Salt and pepper to taste', $raw[0]['name']);
	}

	public function testIdenticalUnparseableLinesAreCombined(): void {
		$result = $this->merge([
			['line' => 'Salt to taste', 'recipeId' => 1, 'recipeName' => 'A'],
			['line' => 'Salt to taste', 'recipeId' => 2, 'recipeName' => 'B'],
		]);

		$this->assertCount(1, $result);
		$this->assertCount(2, $result[0]['recipes']);
	}

	public function testRangesAreSummed(): void {
		$result = $this->merge([
			['line' => '2-3 cups broth'],
			['line' => '1-2 cups broth'],
		]);

		$this->assertCount(1, $result);
		$this->assertEqualsWithDelta(3.0, $result[0]['quantity'], 0.00001);
		$this->assertEqualsWithDelta(5.0, $result[0]['quantityMax'], 0.00001);
		$this->assertSame('3-5 cup broth', $result[0]['text']);
	}
}
