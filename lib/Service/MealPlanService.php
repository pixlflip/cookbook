<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Cookbook\Helper\IdValidator;
use OCA\Cookbook\Helper\RecipeYieldHelper;

/**
 * Stores and manipulates the shared meal plan.
 *
 * The plan is a list of entries, each one pointing at a day, a slot and
 * either a recipe or a free-text item.
 */
class MealPlanService {
	public const FILE = 'mealplan.json';
	public const SLOTS = ['breakfast', 'lunch', 'dinner', 'snack'];
	public const DEFAULT_SLOT = 'dinner';

	private CookbookDataService $data;
	private RecipeService $recipes;
	private RecipeYieldHelper $yieldHelper;

	public function __construct(
		CookbookDataService $data,
		RecipeService $recipes,
		RecipeYieldHelper $yieldHelper,
	) {
		$this->data = $data;
		$this->recipes = $recipes;
		$this->yieldHelper = $yieldHelper;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function getEntries(?string $start = null, ?string $end = null): array {
		$stored = $this->load();
		$entries = [];

		foreach ($stored as $entry) {
			if (!is_array($entry) || !isset($entry['date'])) {
				continue;
			}

			$date = (string)$entry['date'];
			if ($start !== null && $date < $start) {
				continue;
			}
			if ($end !== null && $date > $end) {
				continue;
			}

			$entries[] = $entry;
		}

		usort($entries, function (array $a, array $b) {
			return [$a['date'], array_search($a['slot'] ?? '', self::SLOTS, true), $a['createdAt'] ?? '']
				<=> [$b['date'], array_search($b['slot'] ?? '', self::SLOTS, true), $b['createdAt'] ?? ''];
		});

		return $entries;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getEntry(string $id): array {
		$id = IdValidator::assertValid($id, 'meal plan entry id');

		foreach ($this->load() as $entry) {
			if (($entry['id'] ?? null) === $id) {
				return $entry;
			}
		}

		throw new InvalidArgumentException('Meal plan entry not found');
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed> the stored entry
	 */
	public function addEntry(array $input): array {
		$now = (new DateTimeImmutable())->format(DATE_ATOM);

		$entry = [
			'id' => bin2hex(random_bytes(8)),
			'date' => $this->validateDate($input['date'] ?? null),
			'slot' => $this->validateSlot($input['slot'] ?? self::DEFAULT_SLOT),
			'recipeId' => null,
			'name' => '',
			'servings' => null,
			'recipeYield' => null,
			'createdAt' => $now,
			'updatedAt' => $now,
		];

		$entry = $this->applyInput($entry, $input);

		if (trim((string)$entry['name']) === '') {
			throw new InvalidArgumentException('An entry needs a recipe or a name');
		}

		$entries = $this->load();
		$entries[] = $entry;
		$this->save($entries);

		return $entry;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed> the stored entry
	 */
	public function updateEntry(string $id, array $input): array {
		$id = IdValidator::assertValid($id, 'meal plan entry id');
		$entries = $this->load();
		$updated = null;

		foreach ($entries as $index => $entry) {
			if (($entry['id'] ?? null) !== $id) {
				continue;
			}

			$entry = $this->applyInput($entry, $input);
			$entry['updatedAt'] = (new DateTimeImmutable())->format(DATE_ATOM);

			if (trim((string)$entry['name']) === '') {
				throw new InvalidArgumentException('An entry needs a recipe or a name');
			}

			$entries[$index] = $entry;
			$updated = $entry;
			break;
		}

		if ($updated === null) {
			throw new InvalidArgumentException('Meal plan entry not found');
		}

		$this->save($entries);

		return $updated;
	}

	/**
	 * @return array<string, mixed> the stored entry
	 */
	public function moveEntry(string $id, string $date, string $slot): array {
		return $this->updateEntry($id, ['date' => $date, 'slot' => $slot]);
	}

	public function deleteEntry(string $id): void {
		$id = IdValidator::assertValid($id, 'meal plan entry id');
		$entries = array_values(array_filter($this->load(), fn ($entry) => ($entry['id'] ?? null) !== $id));
		$this->save($entries);
	}

	/**
	 * Resolve a recipe's display data for a plan entry.
	 *
	 * @return array<string, mixed>|null
	 */
	public function getRecipe(int $recipeId): ?array {
		try {
			return $this->recipes->getRecipeById($recipeId);
		} catch (\Throwable) {
			return null;
		}
	}

	/**
	 * @param array<string, mixed> $entry
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	private function applyInput(array $entry, array $input): array {
		if (array_key_exists('date', $input)) {
			$entry['date'] = $this->validateDate($input['date']);
		}

		if (array_key_exists('slot', $input)) {
			$entry['slot'] = $this->validateSlot($input['slot']);
		}

		if (array_key_exists('recipeId', $input)) {
			$recipeId = $input['recipeId'];
			$entry['recipeId'] = ($recipeId === null || $recipeId === '') ? null : (int)$recipeId;

			if ($entry['recipeId'] !== null) {
				$recipe = $this->getRecipe($entry['recipeId']);
				if ($recipe !== null) {
					$entry['recipeYield'] = $this->yieldHelper->parse($recipe['recipeYield'] ?? null);
					if (trim((string)($input['name'] ?? '')) === '') {
						$entry['name'] = (string)($recipe['name'] ?? '');
					}
				}
			}
		}

		if (array_key_exists('name', $input)) {
			$entry['name'] = trim((string)$input['name']);
		}

		if (array_key_exists('servings', $input)) {
			$servings = $input['servings'];
			$entry['servings'] = ($servings === null || $servings === '') ? null : (float)$servings;
		}

		if ($entry['servings'] === null && $entry['recipeYield'] !== null) {
			$entry['servings'] = $entry['recipeYield'];
		}

		return $entry;
	}

	private function validateDate(mixed $date): string {
		if (!is_string($date) || $date === '') {
			throw new InvalidArgumentException('A date (YYYY-MM-DD) is required');
		}

		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
		if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
			throw new InvalidArgumentException('Invalid date, expected YYYY-MM-DD');
		}

		return $date;
	}

	private function validateSlot(mixed $slot): string {
		if (!is_string($slot) || !in_array($slot, self::SLOTS, true)) {
			throw new InvalidArgumentException('Invalid slot, expected one of ' . implode(', ', self::SLOTS));
		}

		return $slot;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function load(): array {
		$data = $this->data->readJson(self::FILE, ['entries' => []]);
		$entries = $data['entries'] ?? [];

		return is_array($entries) ? array_values(array_filter($entries, 'is_array')) : [];
	}

	/**
	 * @param list<array<string, mixed>> $entries
	 */
	private function save(array $entries): void {
		$this->data->writeJson(self::FILE, ['entries' => $entries]);
	}
}
