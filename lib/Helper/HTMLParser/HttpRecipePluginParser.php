<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Helper\HTMLParser;

use DOMDocument;
use DOMXPath;
use OCA\Cookbook\Exception\HtmlParsingException;

/**
 * Fallback parser for pages that carry no usable schema.org data.
 *
 * It understands the markup produced by two very common WordPress recipe
 * plugins, WP Recipe Maker (WPRM) and Tasty Recipes. Both render recipes as
 * plain HTML with stable class names rather than JSON-LD, so they are parsed
 * by class here.
 */
class HttpRecipePluginParser extends AbstractHtmlParser {
	#[\Override]
	public function getName(): string {
		return 'Recipe plugin markup';
	}

	#[\Override]
	public function parse(DOMDocument $document): array {
		$xpath = new DOMXPath($document);

		$recipe = $this->parseWprm($xpath);
		if ($recipe !== null) {
			$this->logger->debug('Found WPRM recipe markup');
			return $recipe;
		}

		$recipe = $this->parseTasty($xpath);
		if ($recipe !== null) {
			$this->logger->debug('Found Tasty Recipes markup');
			return $recipe;
		}

		throw new HtmlParsingException($this->l->t('No recipe was found.'));
	}

	/**
	 * Parse a WP Recipe Maker block.
	 */
	private function parseWprm(DOMXPath $xpath): ?array {
		$name = $this->firstText($xpath, "//*[contains(@class,'wprm-recipe-name')]");
		if ($name === null) {
			return null;
		}

		$recipe = [
			'@context' => 'http://schema.org',
			'@type' => 'Recipe',
			'name' => $name,
		];

		$image = $this->firstAttribute($xpath, "//*[contains(@class,'wprm-recipe-image')]//img", ['src', 'data-src', 'data-lazy-src']);
		if ($image !== null) {
			$recipe['image'] = $image;
		}

		$summary = $this->firstText($xpath, "//*[contains(@class,'wprm-recipe-summary')]");
		if ($summary !== null) {
			$recipe['description'] = $summary;
		}

		$ingredients = [];
		foreach ($xpath->query("//li[contains(@class,'wprm-recipe-ingredient')]") as $node) {
			$parts = [];
			foreach (['amount', 'unit', 'name', 'notes'] as $part) {
				$value = $this->firstText($xpath, ".//*[contains(@class,'wprm-recipe-ingredient-{$part}')]", $node);
				if ($value !== null) {
					$parts[] = $value;
				}
			}
			$text = $parts !== [] ? implode(' ', $parts) : trim($node->textContent);
			$text = $this->normalizeWhitespace($text);
			if ($text !== '') {
				$ingredients[] = $text;
			}
		}
		if ($ingredients !== []) {
			$recipe['recipeIngredient'] = $ingredients;
		}

		$instructions = [];
		foreach ($xpath->query("//*[contains(@class,'wprm-recipe-instruction-text')]") as $node) {
			$text = $this->normalizeWhitespace($node->textContent);
			if ($text !== '') {
				$instructions[] = $text;
			}
		}
		if ($instructions !== []) {
			$recipe['recipeInstructions'] = $instructions;
		}

		$this->addDuration($recipe, 'prepTime', $this->timeFromMinutes($xpath, 'wprm-recipe-prep_time-minutes'));
		$this->addDuration($recipe, 'cookTime', $this->timeFromMinutes($xpath, 'wprm-recipe-cook_time-minutes'));
		$this->addDuration($recipe, 'totalTime', $this->timeFromMinutes($xpath, 'wprm-recipe-total_time-minutes'));

		$servings = $this->firstText($xpath, "//*[contains(@class,'wprm-recipe-servings')]");
		if ($servings !== null && preg_match('/\d+/', $servings, $m)) {
			$recipe['recipeYield'] = (int)$m[0];
		}

		$course = $this->firstText($xpath, "//*[contains(@class,'wprm-recipe-course')]");
		if ($course !== null) {
			$recipe['recipeCategory'] = $course;
		}

		$cuisine = $this->firstText($xpath, "//*[contains(@class,'wprm-recipe-cuisine')]");
		if ($cuisine !== null) {
			$recipe['keywords'] = $cuisine;
		}

		return $recipe;
	}

	/**
	 * Parse a Tasty Recipes block.
	 */
	private function parseTasty(DOMXPath $xpath): ?array {
		$name = $this->firstText($xpath, "//*[contains(@class,'tasty-recipes-title')]");
		if ($name === null) {
			return null;
		}

		$recipe = [
			'@context' => 'http://schema.org',
			'@type' => 'Recipe',
			'name' => $name,
		];

		$image = $this->firstAttribute($xpath, "//*[contains(@class,'tasty-recipes-image')]//img", ['src', 'data-src', 'data-lazy-src']);
		if ($image !== null) {
			$recipe['image'] = $image;
		}

		$description = $this->firstText($xpath, "//*[contains(@class,'tasty-recipes-description')]");
		if ($description !== null) {
			$recipe['description'] = $description;
		}

		$ingredients = [];
		foreach ($xpath->query("//*[contains(@class,'tasty-recipes-ingredients')]//li") as $node) {
			$text = $this->normalizeWhitespace($node->textContent);
			if ($text !== '') {
				$ingredients[] = $text;
			}
		}
		if ($ingredients !== []) {
			$recipe['recipeIngredient'] = $ingredients;
		}

		$instructions = [];
		foreach ($xpath->query("//*[contains(@class,'tasty-recipes-instructions')]//li") as $node) {
			$text = $this->normalizeWhitespace($node->textContent);
			if ($text !== '') {
				$instructions[] = $text;
			}
		}
		if ($instructions !== []) {
			$recipe['recipeInstructions'] = $instructions;
		}

		$this->addDuration($recipe, 'prepTime', $this->timeFromText($this->firstText($xpath, "//*[contains(@class,'tasty-recipes-prep-time')]")));
		$this->addDuration($recipe, 'cookTime', $this->timeFromText($this->firstText($xpath, "//*[contains(@class,'tasty-recipes-cook-time')]")));
		$this->addDuration($recipe, 'totalTime', $this->timeFromText($this->firstText($xpath, "//*[contains(@class,'tasty-recipes-total-time')]")));

		$yield = $this->firstText($xpath, "//*[contains(@class,'tasty-recipes-yield')]");
		if ($yield !== null && preg_match('/\d+/', $yield, $m)) {
			$recipe['recipeYield'] = (int)$m[0];
		}

		$category = $this->firstText($xpath, "//*[contains(@class,'tasty-recipes-category')]");
		if ($category !== null) {
			$recipe['recipeCategory'] = $category;
		}

		$cuisine = $this->firstText($xpath, "//*[contains(@class,'tasty-recipes-cuisine')]");
		if ($cuisine !== null) {
			$recipe['keywords'] = $cuisine;
		}

		return $recipe;
	}

	private function firstText(DOMXPath $xpath, string $query, ?\DOMNode $context = null): ?string {
		$nodes = $xpath->query($query, $context);
		if ($nodes === false || $nodes->length === 0) {
			return null;
		}

		$text = $this->normalizeWhitespace($nodes->item(0)->textContent);

		return $text !== '' ? $text : null;
	}

	private function firstAttribute(DOMXPath $xpath, string $query, array $attributes): ?string {
		$nodes = $xpath->query($query);
		if ($nodes === false) {
			return null;
		}

		foreach ($nodes as $node) {
			if (!($node instanceof \DOMElement)) {
				continue;
			}

			foreach ($attributes as $attr) {
				if ($node->hasAttribute($attr) && trim($node->getAttribute($attr)) !== '') {
					return trim($node->getAttribute($attr));
				}
			}
		}

		return null;
	}

	private function timeFromMinutes(DOMXPath $xpath, string $class): ?string {
		$value = $this->firstText($xpath, "//*[contains(@class,'{$class}')]");
		if ($value === null || !preg_match('/\d+/', $value, $m)) {
			return null;
		}

		return $this->minutesToIso((int)$m[0]);
	}

	private function timeFromText(?string $text): ?string {
		if ($text === null) {
			return null;
		}

		$minutes = 0;
		if (preg_match('/(\d+)\s*(?:hours?|hrs?|h)\b/i', $text, $m)) {
			$minutes += 60 * (int)$m[1];
		}
		if (preg_match('/(\d+)\s*(?:minutes?|mins?|m)\b/i', $text, $m)) {
			$minutes += (int)$m[1];
		}

		if ($minutes === 0) {
			// Maybe it is already a plain number of minutes.
			if (preg_match('/^\s*(\d+)\s*$/', $text, $m)) {
				$minutes = (int)$m[1];
			} else {
				return null;
			}
		}

		return $this->minutesToIso($minutes);
	}

	private function minutesToIso(int $minutes): string {
		$hours = intdiv($minutes, 60);
		$minutes %= 60;

		return sprintf('PT%dH%dM', $hours, $minutes);
	}

	private function addDuration(array &$recipe, string $key, ?string $value): void {
		if ($value !== null) {
			$recipe[$key] = $value;
		}
	}

	private function normalizeWhitespace(string $text): string {
		$text = preg_replace('/\s+/u', ' ', $text);
		return trim($text ?? '');
	}
}
