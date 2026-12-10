<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Helper\Ingredient;

/**
 * Very small keyword based classifier that maps an ingredient name to a
 * grocery aisle. It is intentionally simple and deterministic; users can
 * override the result and their choice is remembered by the app.
 */
class AisleClassifier {
	public const AISLE_PRODUCE = 'produce';
	public const AISLE_MEAT = 'meat';
	public const AISLE_DAIRY = 'dairy';
	public const AISLE_BAKERY = 'bakery';
	public const AISLE_PANTRY = 'pantry';
	public const AISLE_FROZEN = 'frozen';
	public const AISLE_SPICES = 'spices';
	public const AISLE_OTHER = 'other';

	public const AISLES = [
		self::AISLE_PRODUCE,
		self::AISLE_MEAT,
		self::AISLE_DAIRY,
		self::AISLE_BAKERY,
		self::AISLE_PANTRY,
		self::AISLE_FROZEN,
		self::AISLE_SPICES,
		self::AISLE_OTHER,
	];

	/**
	 * Keywords per aisle. Phrases are matched before single words, so
	 * "bell pepper" (produce) wins over "pepper" (spices).
	 *
	 * @var array<string, list<string>>
	 */
	private const KEYWORDS = [
		self::AISLE_PRODUCE => [
			'onion', 'garlic', 'tomato', 'lettuce', 'carrot', 'potato', 'bell pepper', 'chili pepper',
			'jalapeno', 'jalapeño', 'cucumber', 'celery', 'zucchini', 'courgette', 'eggplant', 'aubergine',
			'mushroom', 'avocado', 'lemon', 'lime', 'orange', 'apple', 'banana', 'berry', 'berries',
			'strawberry', 'blueberry', 'raspberry', 'spinach', 'kale', 'cabbage', 'broccoli', 'cauliflower',
			'corn', 'peas', 'green bean', 'ginger', 'parsley', 'cilantro', 'coriander', 'basil', 'mint',
			'dill', 'thyme', 'rosemary', 'sage', 'scallion', 'spring onion', 'shallot', 'leek',
			'sweet potato', 'squash', 'pumpkin', 'radish', 'beet', 'pear', 'peach', 'mango', 'pineapple',
			'grape', 'melon', 'fresh', 'salad',
		],
		self::AISLE_MEAT => [
			'chicken', 'beef', 'pork', 'bacon', 'sausage', 'ham', 'lamb', 'turkey', 'veal', 'duck',
			'ground meat', 'minced meat', 'salmon', 'tuna', 'fish', 'shrimp', 'prawn', 'cod', 'sardine',
			'anchovy', 'steak', 'meat',
		],
		self::AISLE_DAIRY => [
			'milk', 'butter', 'cheese', 'cream', 'yogurt', 'yoghurt', 'egg', 'eggs', 'parmesan',
			'mozzarella', 'cheddar', 'feta', 'ricotta', 'mascarpone', 'sour cream', 'buttermilk',
			'cream cheese', 'half and half',
		],
		self::AISLE_BAKERY => [
			'bread', 'bun', 'roll', 'baguette', 'pita', 'tortilla', 'croissant', 'bagel', 'naan',
			'breadcrumb', 'panko',
		],
		self::AISLE_FROZEN => [
			'frozen', 'ice cream', 'puff pastry', 'frozen peas', 'frozen berries',
		],
		self::AISLE_SPICES => [
			'black pepper', 'white pepper', 'salt', 'pepper', 'paprika', 'cumin', 'cinnamon', 'oregano',
			'chili powder', 'chilli powder', 'curry powder', 'nutmeg', 'clove', 'bay leaf', 'vanilla',
			'saffron', 'turmeric', 'coriander powder', 'cardamom', 'allspice', 'garlic powder',
			'onion powder', 'baking spice', 'cayenne', 'red pepper flakes', 'chili flakes',
			'peppercorn', 'seasoning', 'dried onion', 'italian seasoning',
		],
		self::AISLE_PANTRY => [
			'flour', 'sugar', 'oil', 'olive oil', 'rice', 'pasta', 'spaghetti', 'lasagna noodle', 'noodle', 'vinegar', 'soy sauce',
			'honey', 'baking powder', 'baking soda', 'chocolate', 'cocoa', 'stock', 'broth', 'bouillon',
			'tomato paste', 'tomato sauce', 'crushed tomato', 'peanut butter', 'jam', 'oats', 'cereal', 'lentil', 'chickpea', 'bean',
			'canned', 'can of', 'coconut milk', 'water', 'yeast', 'cornstarch', 'gelatin', 'mustard',
			'ketchup', 'mayonnaise', 'sauce', 'syrup', 'raisin', 'nut', 'almond', 'walnut', 'peanut',
			'seed', 'wine', 'beer',
		],
	];

	/**
	 * Sorted phrase list (longest first) built from the keyword map.
	 *
	 * @var list<array{0: string, 1: string}>|null
	 */
	private static ?array $phrases = null;

	public function classify(string $name): string {
		$text = mb_strtolower(trim($name));
		if ($text === '') {
			return self::AISLE_OTHER;
		}

		foreach (self::getPhrases() as [$phrase, $aisle]) {
			if (preg_match('/\b' . preg_quote($phrase, '/') . '(?:s|es)?\b/u', $text)) {
				return $aisle;
			}
		}

		return self::AISLE_OTHER;
	}

	/**
	 * @return list<array{0: string, 1: string}>
	 */
	private static function getPhrases(): array {
		if (self::$phrases === null) {
			$phrases = [];
			foreach (self::KEYWORDS as $aisle => $keywords) {
				foreach ($keywords as $keyword) {
					$phrases[] = [$keyword, $aisle];
				}
			}
			usort($phrases, fn ($a, $b) => strlen($b[0]) <=> strlen($a[0]));
			self::$phrases = $phrases;
		}

		return self::$phrases;
	}
}
