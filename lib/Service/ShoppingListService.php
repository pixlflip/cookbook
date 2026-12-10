<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Cookbook\Helper\IdValidator;
use OCA\Cookbook\Helper\Ingredient\AisleClassifier;
use OCA\Cookbook\Helper\Ingredient\IngredientMerger;
use OCA\Cookbook\Helper\Ingredient\IngredientParser;
use OCA\Cookbook\Helper\Ingredient\ParsedIngredient;
use OCA\Cookbook\Helper\RecipeYieldHelper;

/**
 * Creates, stores and edits the shopping lists.
 *
 * Lists live in <recipeFolder>/.cookbook/shopping/<id>.json so they are shared
 * together with the meal plan; aisle overrides are shared as well.
 */
class ShoppingListService {
	public const FOLDER = 'shopping';
	public const AISLES_FILE = 'aisles.json';

	private CookbookDataService $data;
	private MealPlanService $mealPlan;
	private IngredientParser $parser;
	private IngredientMerger $merger;
	private AisleClassifier $classifier;
	private RecipeYieldHelper $yieldHelper;

	public function __construct(
		CookbookDataService $data,
		MealPlanService $mealPlan,
		IngredientParser $parser,
		IngredientMerger $merger,
		AisleClassifier $classifier,
		RecipeYieldHelper $yieldHelper,
	) {
		$this->data = $data;
		$this->mealPlan = $mealPlan;
		$this->parser = $parser;
		$this->merger = $merger;
		$this->classifier = $classifier;
		$this->yieldHelper = $yieldHelper;
	}

	/**
	 * List metadata of all stored shopping lists, newest first.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function listLists(): array {
		$lists = [];

		foreach ($this->data->listJson(self::FOLDER) as $id) {
			$list = $this->data->readJson(self::FOLDER . '/' . $id . '.json', []);
			if (($list['id'] ?? null) === null) {
				continue;
			}
			$lists[] = $this->summarize($list);
		}

		usort($lists, fn ($a, $b) => strcmp($b['updatedAt'] ?? '', $a['updatedAt'] ?? ''));

		return $lists;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getList(string $id): array {
		$id = IdValidator::assertValid($id, 'shopping list id');
		$list = $this->data->readJson(self::FOLDER . '/' . $id . '.json', []);

		if (($list['id'] ?? null) === null) {
			throw new InvalidArgumentException('Shopping list not found');
		}

		return $this->normalizeList($list);
	}

	/**
	 * @param list<array<string, mixed>> $items
	 * @param array<string, string>|null $range
	 * @return array<string, mixed>
	 */
	public function createList(string $name, array $items = [], ?array $range = null): array {
		$now = (new DateTimeImmutable())->format(DATE_ATOM);
		$list = [
			'id' => bin2hex(random_bytes(8)),
			'name' => $name !== '' ? $name : 'Shopping list',
			'createdAt' => $now,
			'updatedAt' => $now,
			'range' => $range,
			'items' => $this->prepareItems($items),
		];

		$this->storeList($list);

		return $list;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function renameList(string $id, string $name): array {
		$list = $this->getList($id);
		$list['name'] = trim($name) !== '' ? trim($name) : $list['name'];
		$this->storeList($list);

		return $list;
	}

	public function deleteList(string $id): void {
		$id = IdValidator::assertValid($id, 'shopping list id');
		$this->data->delete(self::FOLDER . '/' . $id . '.json');
	}

	/**
	 * Build a list from all planned entries in the given range.
	 *
	 * @return array<string, mixed>
	 */
	public function generateList(string $start, string $end, ?string $name = null): array {
		$entries = $this->mealPlan->getEntries($start, $end);
		$sources = [];

		foreach ($entries as $entry) {
			$recipeId = $entry['recipeId'] ?? null;
			if ($recipeId === null) {
				continue;
			}

			$recipe = $this->mealPlan->getRecipe((int)$recipeId);
			if ($recipe === null) {
				continue;
			}

			$recipeYield = $this->yieldHelper->parse($recipe['recipeYield'] ?? null);
			$servings = $entry['servings'] ?? $recipeYield ?? 1;
			$scale = ($recipeYield !== null && $recipeYield > 0) ? ((float)$servings / $recipeYield) : 1.0;

			$ingredients = $recipe['recipeIngredient'] ?? [];
			if (!is_array($ingredients)) {
				$ingredients = [$ingredients];
			}

			foreach ($ingredients as $ingredient) {
				$line = $this->stringifyIngredient($ingredient);
				if ($line === '') {
					continue;
				}

				$parsed = $this->parser->parse($line);
				if ($parsed->parsed && $scale !== 1.0) {
					$parsed = new ParsedIngredient(
						raw: $parsed->raw,
						quantity: $parsed->quantity === null ? null : $parsed->quantity * $scale,
						quantityMax: $parsed->quantityMax === null ? null : $parsed->quantityMax * $scale,
						unit: $parsed->unit,
						dimension: $parsed->dimension,
						name: $parsed->name,
						notes: $parsed->notes,
						parsed: true,
					);
				}

				$sources[] = [
					'ingredient' => $parsed,
					'recipeId' => (int)$recipeId,
					'recipeName' => (string)($recipe['name'] ?? ''),
				];
			}
		}

		$merged = $this->merger->merge($sources);
		$overrides = $this->getAisleOverrides();
		$items = [];

		foreach ($merged as $item) {
			$key = mb_strtolower(trim((string)$item['name']));
			$aisle = $overrides[$key] ?? $this->classifier->classify((string)$item['name']);
			$items[] = array_merge($item, [
				'id' => bin2hex(random_bytes(8)),
				'aisle' => $aisle,
				'checked' => false,
				'manual' => false,
			]);
		}

		$defaultName = 'Week of ' . (new DateTimeImmutable($start))->format('M j');

		return $this->createList($name !== null && trim($name) !== '' ? $name : $defaultName, $items, [
			'start' => $start,
			'end' => $end,
		]);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function addItem(string $listId, string $text, ?string $aisle = null): array {
		$list = $this->getList($listId);
		$text = trim($text);
		if ($text === '') {
			throw new InvalidArgumentException('Item text must not be empty');
		}

		$parsed = $this->parser->parse($text);
		$name = $parsed->parsed ? $parsed->name : $text;

		$item = [
			'id' => bin2hex(random_bytes(8)),
			'text' => $text,
			'name' => $name,
			'quantity' => $parsed->quantity,
			'quantityMax' => $parsed->quantityMax,
			'unit' => $parsed->unit,
			'dimension' => $parsed->dimension,
			'aisle' => $aisle ?? ($this->getAisleOverrides()[mb_strtolower(trim($name))] ?? $this->classifier->classify($name)),
			'checked' => false,
			'manual' => true,
			'recipes' => [],
			'raw' => [$text],
		];

		$list['items'][] = $item;
		$this->storeList($list);

		return $item;
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, mixed>
	 */
	public function updateItem(string $listId, string $itemId, array $fields): array {
		$itemId = IdValidator::assertValid($itemId, 'shopping list item id');
		$list = $this->getList($listId);
		$updated = null;

		foreach ($list['items'] as $index => $item) {
			if (($item['id'] ?? null) !== $itemId) {
				continue;
			}

			if (array_key_exists('checked', $fields)) {
				$item['checked'] = (bool)$fields['checked'];
			}

			if (array_key_exists('aisle', $fields) && in_array($fields['aisle'], AisleClassifier::AISLES, true)) {
				$item['aisle'] = $fields['aisle'];
			}

			if (array_key_exists('text', $fields) && is_string($fields['text']) && trim($fields['text']) !== '') {
				$item = $this->applyText($item, trim($fields['text']));
			}

			$list['items'][$index] = $item;
			$updated = $item;
			break;
		}

		if ($updated === null) {
			throw new InvalidArgumentException('Shopping list item not found');
		}

		$this->storeList($list);

		return $updated;
	}

	/**
	 * Move an item to another aisle and remember the choice for this
	 * ingredient name.
	 *
	 * @return array<string, mixed>
	 */
	public function moveItemToAisle(string $listId, string $itemId, string $aisle): array {
		if (!in_array($aisle, AisleClassifier::AISLES, true)) {
			throw new InvalidArgumentException('Unknown aisle');
		}

		$item = $this->updateItem($listId, $itemId, ['aisle' => $aisle]);

		$overrides = $this->getAisleOverrides();
		$key = mb_strtolower(trim((string)$item['name']));
		if ($key !== '') {
			$overrides[$key] = $aisle;
			$this->data->writeJson(self::AISLES_FILE, ['overrides' => $overrides]);
		}

		return $item;
	}

	public function deleteItem(string $listId, string $itemId): void {
		$itemId = IdValidator::assertValid($itemId, 'shopping list item id');
		$list = $this->getList($listId);
		$list['items'] = array_values(array_filter($list['items'], fn ($item) => ($item['id'] ?? null) !== $itemId));
		$this->storeList($list);
	}

	/**
	 * @return array<string, string>
	 */
	public function getAisleOverrides(): array {
		$data = $this->data->readJson(self::AISLES_FILE, ['overrides' => []]);
		$overrides = $data['overrides'] ?? [];

		return is_array($overrides) ? $overrides : [];
	}

	/**
	 * Export a list as plain text, grouped by aisle.
	 */
	public function exportAsText(string $listId): string {
		$list = $this->getList($listId);
		$lines = [$list['name']];

		if (!empty($list['range']['start']) && !empty($list['range']['end'])) {
			$lines[] = $list['range']['start'] . ' - ' . $list['range']['end'];
		}
		$lines[] = '';

		$byAisle = [];
		foreach ($list['items'] as $item) {
			$byAisle[$item['aisle'] ?? AisleClassifier::AISLE_OTHER][] = $item;
		}

		foreach (AisleClassifier::AISLES as $aisle) {
			if (empty($byAisle[$aisle])) {
				continue;
			}

			$items = $byAisle[$aisle];
			usort($items, fn ($a, $b) => ((int)($a['checked'] ?? false)) <=> ((int)($b['checked'] ?? false)));

			$lines[] = ucwords($aisle);
			foreach ($items as $item) {
				$lines[] = '  [' . (($item['checked'] ?? false) ? 'x' : ' ') . '] ' . $item['text'];
			}
			$lines[] = '';
		}

		return rtrim(implode("\n", $lines)) . "\n";
	}

	/**
	 * @param array<string, mixed> $item
	 * @return array<string, mixed>
	 */
	private function applyText(array $item, string $text): array {
		$parsed = $this->parser->parse($text);
		$item['text'] = $text;
		$item['name'] = $parsed->parsed ? $parsed->name : $text;
		$item['quantity'] = $parsed->quantity;
		$item['quantityMax'] = $parsed->quantityMax;
		$item['unit'] = $parsed->unit;
		$item['dimension'] = $parsed->dimension;
		$item['raw'] = [$text];

		$key = mb_strtolower(trim($item['name']));
		$item['aisle'] = $this->getAisleOverrides()[$key] ?? $this->classifier->classify($item['name']);

		return $item;
	}

	/**
	 * @param array<string, mixed> $list
	 * @return array<string, mixed>
	 */
	private function normalizeList(array $list): array {
		$list['items'] = is_array($list['items'] ?? null) ? array_values($list['items']) : [];
		$list['range'] = is_array($list['range'] ?? null) ? $list['range'] : null;

		return $list;
	}

	/**
	 * @param array<string, mixed> $list
	 * @return array<string, mixed>
	 */
	private function summarize(array $list): array {
		$items = is_array($list['items'] ?? null) ? $list['items'] : [];
		$checked = count(array_filter($items, fn ($item) => !empty($item['checked'])));

		return [
			'id' => $list['id'],
			'name' => $list['name'] ?? '',
			'createdAt' => $list['createdAt'] ?? '',
			'updatedAt' => $list['updatedAt'] ?? '',
			'range' => $list['range'] ?? null,
			'itemCount' => count($items),
			'checkedCount' => $checked,
		];
	}

	/**
	 * @param list<array<string, mixed>> $items
	 * @return list<array<string, mixed>>
	 */
	private function prepareItems(array $items): array {
		$result = [];
		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}
			$item['id'] = IdValidator::isValid($item['id'] ?? null) ? $item['id'] : bin2hex(random_bytes(8));
			$item['checked'] = (bool)($item['checked'] ?? false);
			$item['aisle'] = in_array($item['aisle'] ?? null, AisleClassifier::AISLES, true)
				? $item['aisle']
				: $this->classifier->classify((string)($item['name'] ?? $item['text'] ?? ''));
			$result[] = $item;
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $list
	 */
	private function storeList(array $list): void {
		$list['id'] = IdValidator::assertValid($list['id'] ?? null, 'shopping list id');
		$list['updatedAt'] = (new DateTimeImmutable())->format(DATE_ATOM);
		$this->data->writeJson(self::FOLDER . '/' . $list['id'] . '.json', $list);
	}

	private function stringifyIngredient(mixed $ingredient): string {
		if (is_string($ingredient)) {
			return trim($ingredient);
		}

		if (is_array($ingredient)) {
			if (isset($ingredient['name']) && is_string($ingredient['name'])) {
				return trim($ingredient['name']);
			}

			$parts = array_filter($ingredient, 'is_scalar');

			return trim(implode(' ', $parts));
		}

		return '';
	}
}
