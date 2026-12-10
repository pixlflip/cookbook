<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Service;

use OCA\Cookbook\Exception\InvalidIdException;
use OCA\Cookbook\Helper\IdValidator;
use OCA\Cookbook\Helper\Ingredient\AisleClassifier;
use OCA\Cookbook\Helper\Ingredient\IngredientMerger;
use OCA\Cookbook\Helper\Ingredient\IngredientParser;
use OCA\Cookbook\Helper\RecipeYieldHelper;
use OCA\Cookbook\Service\CookbookDataService;
use OCA\Cookbook\Service\MealPlanService;
use OCA\Cookbook\Service\ShoppingListService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShoppingListServiceTest extends TestCase {
	/** @var array<string, mixed> */
	private array $storage = [];
	private ShoppingListService $sut;

	protected function setUp(): void {
		parent::setUp();

		$this->storage = [];

		$data = $this->createMock(CookbookDataService::class);
		$data->method('readJson')->willReturnCallback(fn (string $path, array $default = []) => $this->storage[$path] ?? $default);
		$data->method('writeJson')->willReturnCallback(function (string $path, array $value): void {
			$this->storage[$path] = $value;
		});
		$data->method('delete')->willReturnCallback(function (string $path): void {
			unset($this->storage[$path]);
		});
		$data->method('listJson')->willReturnCallback(function (string $folder): array {
			$ids = [];
			foreach (array_keys($this->storage) as $path) {
				if (str_starts_with($path, $folder . '/') && str_ends_with($path, '.json')) {
					$ids[] = substr(basename($path), 0, -5);
				}
			}

			return $ids;
		});

		$mealPlan = $this->createMock(MealPlanService::class);
		$mealPlan->method('getEntries')->willReturn([
			['id' => 'e1', 'date' => '2026-12-14', 'slot' => 'dinner', 'recipeId' => 1, 'name' => 'Pancakes', 'servings' => 8],
		]);
		$mealPlan->method('getRecipe')->willReturnCallback(fn (int $id) => $id === 1
			? [
				'name' => 'Pancakes',
				'recipeYield' => 4,
				'recipeIngredient' => ['2 cups flour', '1 cup milk', '1-2 cloves garlic', 'Salt to taste'],
			]
			: null);

		$this->sut = new ShoppingListService(
			$data,
			$mealPlan,
			new IngredientParser(),
			new IngredientMerger(),
			new AisleClassifier(),
			new RecipeYieldHelper(),
		);
	}

	public function testGenerateScalesAndMergesIngredients(): void {
		$list = $this->sut->generateList('2026-12-14', '2026-12-20');

		$this->assertSame('Week of Dec 14', $list['name']);
		$this->assertSame('2026-12-14', $list['range']['start']);

		$byName = [];
		foreach ($list['items'] as $item) {
			$byName[$item['name']] = $item;
		}

		$this->assertEqualsWithDelta(4.0, $byName['flour']['quantity'], 0.00001);
		$this->assertSame('cup', $byName['flour']['unit']);
		$this->assertEqualsWithDelta(2.0, $byName['milk']['quantity'], 0.00001);
		$this->assertEqualsWithDelta(2.0, $byName['garlic']['quantity'], 0.00001);
		$this->assertEqualsWithDelta(4.0, $byName['garlic']['quantityMax'], 0.00001);
		$this->assertArrayHasKey('Salt to taste', $byName, 'unparseable lines are kept');
	}

	public function testGeneratedItemsAreClassifiedIntoAisles(): void {
		$list = $this->sut->generateList('2026-12-14', '2026-12-20');
		$byName = [];
		foreach ($list['items'] as $item) {
			$byName[$item['name']] = $item;
		}

		$this->assertSame(AisleClassifier::AISLE_PANTRY, $byName['flour']['aisle']);
		$this->assertSame(AisleClassifier::AISLE_DAIRY, $byName['milk']['aisle']);
		$this->assertSame(AisleClassifier::AISLE_PRODUCE, $byName['garlic']['aisle']);
	}

	public function testAisleOverridesAreAppliedOnGeneration(): void {
		$this->storage['aisles.json'] = ['overrides' => ['flour' => AisleClassifier::AISLE_FROZEN]];

		$list = $this->sut->generateList('2026-12-14', '2026-12-20');
		$flour = array_values(array_filter($list['items'], fn ($item) => $item['name'] === 'flour'))[0];

		$this->assertSame(AisleClassifier::AISLE_FROZEN, $flour['aisle']);
	}

	public function testItemLifecycle(): void {
		$list = $this->sut->createList('My list');
		$id = $list['id'];

		$item = $this->sut->addItem($id, '2 onions');
		$this->assertSame(AisleClassifier::AISLE_PRODUCE, $item['aisle']);

		$checked = $this->sut->updateItem($id, $item['id'], ['checked' => true]);
		$this->assertTrue($checked['checked']);

		$moved = $this->sut->moveItemToAisle($id, $item['id'], AisleClassifier::AISLE_FROZEN);
		$this->assertSame(AisleClassifier::AISLE_FROZEN, $moved['aisle']);
		$this->assertSame(AisleClassifier::AISLE_FROZEN, $this->sut->getAisleOverrides()['onions']);

		$edited = $this->sut->updateItem($id, $item['id'], ['text' => '3 carrots']);
		$this->assertSame('carrots', $edited['name']);

		$this->sut->deleteItem($id, $item['id']);
		$this->assertCount(0, $this->sut->getList($id)['items']);
	}

	public function testListsCanBeRenamedAndDeleted(): void {
		$list = $this->sut->createList('Old name');
		$renamed = $this->sut->renameList($list['id'], 'New name');

		$this->assertSame('New name', $renamed['name']);
		$this->assertCount(1, $this->sut->listLists());

		$this->sut->deleteList($list['id']);
		$this->assertCount(0, $this->sut->listLists());
	}

	public function testExportAsTextGroupsByAisleAndMarksCheckedItems(): void {
		$list = $this->sut->createList('Groceries');
		$this->sut->addItem($list['id'], '2 onions');
		$this->sut->addItem($list['id'], '1 cup flour');

		$stored = $this->sut->getList($list['id']);
		$this->sut->updateItem($list['id'], $stored['items'][0]['id'], ['checked' => true]);

		$text = $this->sut->exportAsText($list['id']);

		$this->assertStringContainsString('Groceries', $text);
		$this->assertStringContainsString('Produce', $text);
		$this->assertStringContainsString('Pantry', $text);
		$this->assertStringContainsString('[x] 2 onions', $text);
		$this->assertStringContainsString('[ ] 1 cup flour', $text);
	}

	public function testMissingListThrows(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->sut->getList('aaaaaaaaaaaaaaaa');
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
	public function testGetListRejectsInvalidIds(string $id): void {
		$this->expectException(InvalidIdException::class);
		$this->sut->getList($id);
	}

	#[DataProvider('dpInvalidIds')]
	public function testDeleteListRejectsInvalidIds(string $id): void {
		$this->expectException(InvalidIdException::class);
		$this->sut->deleteList($id);
	}

	#[DataProvider('dpInvalidIds')]
	public function testExportRejectsInvalidIds(string $id): void {
		$this->expectException(InvalidIdException::class);
		$this->sut->exportAsText($id);
	}

	#[DataProvider('dpInvalidIds')]
	public function testUpdateItemRejectsInvalidItemIds(string $itemId): void {
		$list = $this->sut->createList('Test');

		$this->expectException(InvalidIdException::class);
		$this->sut->updateItem($list['id'], $itemId, ['checked' => true]);
	}

	#[DataProvider('dpInvalidIds')]
	public function testDeleteItemRejectsInvalidItemIds(string $itemId): void {
		$list = $this->sut->createList('Test');

		$this->expectException(InvalidIdException::class);
		$this->sut->deleteItem($list['id'], $itemId);
	}

	#[DataProvider('dpInvalidIds')]
	public function testMoveItemRejectsInvalidItemIds(string $itemId): void {
		$list = $this->sut->createList('Test');

		$this->expectException(InvalidIdException::class);
		$this->sut->moveItemToAisle($list['id'], $itemId, AisleClassifier::AISLE_FROZEN);
	}

	public function testItemOperationRejectsInvalidListId(): void {
		$this->expectException(InvalidIdException::class);
		$this->sut->updateItem('../x', 'aaaaaaaaaaaaaaaa', ['checked' => true]);
	}

	public function testClientSuppliedInvalidItemIdIsRegenerated(): void {
		$list = $this->sut->createList('Test', [['text' => '2 onions', 'id' => '../x']]);

		$this->assertNotSame('../x', $list['items'][0]['id']);
		$this->assertMatchesRegularExpression(IdValidator::PATTERN, $list['items'][0]['id']);
	}
}
