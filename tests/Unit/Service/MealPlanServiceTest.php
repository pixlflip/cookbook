<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Service;

use OCA\Cookbook\Exception\InvalidIdException;
use OCA\Cookbook\Helper\RecipeYieldHelper;
use OCA\Cookbook\Service\CookbookDataService;
use OCA\Cookbook\Service\MealPlanService;
use OCA\Cookbook\Service\RecipeService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MealPlanServiceTest extends TestCase {
	/** @var array<string, mixed> */
	private array $storage = [];
	private MealPlanService $sut;
	private RecipeService $recipeService;

	protected function setUp(): void {
		parent::setUp();

		$this->storage = [];

		$data = $this->createMock(CookbookDataService::class);
		$data->method('readJson')->willReturnCallback(fn (string $path, array $default = []) => $this->storage[$path] ?? $default);
		$data->method('writeJson')->willReturnCallback(function (string $path, array $value): void {
			$this->storage[$path] = $value;
		});

		$this->recipeService = $this->createMock(RecipeService::class);
		$this->recipeService->method('getRecipeById')->willReturnCallback(function (int $id) {
			return match ($id) {
				1 => ['name' => 'Chili', 'recipeYield' => '4 servings', 'recipeIngredient' => ['1 can beans']],
				2 => ['name' => 'Bread', 'recipeYield' => 2, 'recipeIngredient' => ['2 cups flour']],
				default => null,
			};
		});

		$this->sut = new MealPlanService($data, $this->recipeService, new RecipeYieldHelper());
	}

	public function testAddRecipeEntryDefaultsServingsToRecipeYield(): void {
		$entry = $this->sut->addEntry(['date' => '2026-12-14', 'slot' => 'dinner', 'recipeId' => 1]);

		$this->assertSame('Chili', $entry['name']);
		$this->assertEqualsWithDelta(4.0, $entry['servings'], 0.00001);
		$this->assertEqualsWithDelta(4.0, $entry['recipeYield'], 0.00001);
		$this->assertSame('dinner', $entry['slot']);
	}

	public function testAddEntryWithoutSlotUsesDinner(): void {
		$entry = $this->sut->addEntry(['date' => '2026-12-14', 'name' => 'Eat out']);

		$this->assertSame('dinner', $entry['slot']);
		$this->assertNull($entry['recipeId']);
	}

	public function testServingsCanBeOverridden(): void {
		$entry = $this->sut->addEntry(['date' => '2026-12-14', 'recipeId' => 1, 'servings' => 6]);

		$this->assertEqualsWithDelta(6.0, $entry['servings'], 0.00001);
		$this->assertEqualsWithDelta(4.0, $entry['recipeYield'], 0.00001);
	}

	public function testEntriesAreFilteredByRange(): void {
		$this->sut->addEntry(['date' => '2026-12-13', 'name' => 'Before']);
		$this->sut->addEntry(['date' => '2026-12-15', 'name' => 'Inside']);
		$this->sut->addEntry(['date' => '2026-12-22', 'name' => 'After']);

		$entries = $this->sut->getEntries('2026-12-14', '2026-12-20');

		$this->assertCount(1, $entries);
		$this->assertSame('Inside', $entries[0]['name']);
	}

	public function testMoveEntry(): void {
		$entry = $this->sut->addEntry(['date' => '2026-12-14', 'slot' => 'dinner', 'name' => 'Soup']);

		$moved = $this->sut->moveEntry($entry['id'], '2026-12-16', 'lunch');

		$this->assertSame('2026-12-16', $moved['date']);
		$this->assertSame('lunch', $moved['slot']);
		$this->assertSame($entry['id'], $moved['id']);
	}

	public function testDeleteEntry(): void {
		$entry = $this->sut->addEntry(['date' => '2026-12-14', 'name' => 'Soup']);

		$this->sut->deleteEntry($entry['id']);

		$this->assertCount(0, $this->sut->getEntries());
	}

	public function testInvalidDateIsRejected(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->sut->addEntry(['date' => '2026-13-40', 'name' => 'Soup']);
	}

	public function testInvalidSlotIsRejected(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->sut->addEntry(['date' => '2026-12-14', 'slot' => 'brunch', 'name' => 'Soup']);
	}

	public function testEntryWithoutRecipeOrNameIsRejected(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->sut->addEntry(['date' => '2026-12-14']);
	}

	public function testCorruptStorageFallsBackToEmptyPlan(): void {
		$this->storage['mealplan.json'] = ['entries' => 'not-an-array'];

		$this->assertSame([], $this->sut->getEntries());
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function dpInvalidIds(): array {
		return [
			'path traversal' => ['../x'],
			'slash' => ['a/b'],
			'empty' => [''],
			'overlong' => [str_repeat('a', 32)],
			'not hex' => ['zzzzzzzzzzzzzzzz'],
			'newline' => ["0123456789abcdef\n"],
		];
	}

	#[DataProvider('dpInvalidIds')]
	public function testGetEntryRejectsInvalidIds(string $id): void {
		$this->expectException(InvalidIdException::class);
		$this->sut->getEntry($id);
	}

	#[DataProvider('dpInvalidIds')]
	public function testUpdateEntryRejectsInvalidIds(string $id): void {
		$this->expectException(InvalidIdException::class);
		$this->sut->updateEntry($id, ['name' => 'x']);
	}

	#[DataProvider('dpInvalidIds')]
	public function testDeleteEntryRejectsInvalidIds(string $id): void {
		$this->expectException(InvalidIdException::class);
		$this->sut->deleteEntry($id);
	}

	public function testValidButUnknownEntryIdIsNotFound(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('not found');
		$this->sut->getEntry('aaaaaaaaaaaaaaaa');
	}
}
