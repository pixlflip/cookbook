<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Helper\HTMLParser;

use OCA\Cookbook\Helper\HTMLParser\HttpJsonLdParser;
use OCA\Cookbook\Service\JsonService;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Parse real HTML pages captured from popular recipe sites.
 *
 * The fixtures live in res_Import/. They are offline copies; no network access
 * is performed by this test.
 */
class HttpJsonLdParserImportTest extends TestCase {
	public static function fixtureProvider(): array {
		return [
			'bonappetit' => ['bonappetit.html'],
			'delish' => ['delish.html'],
			'epicurious' => ['epicurious.html'],
			'foodcom' => ['foodcom.html'],
			'kingarthur (@graph)' => ['kingarthur.html'],
			'nytcooking (@graph)' => ['nytcooking.html'],
			'pinchofyum (Tasty Recipes)' => ['pinchofyum.html'],
			'recipetineats (WPRM)' => ['recipetineats.html'],
			'tastyco' => ['tastyco.html'],
		];
	}

	/**
	 * @dataProvider fixtureProvider
	 */
	public function testFixtureParsesIntoUsableRecipe(string $file): void {
		$parser = new HttpJsonLdParser($this->createStub(IL10N::class), $this->createStub(LoggerInterface::class), new JsonService());

		$content = file_get_contents(__DIR__ . '/res_Import/' . $file);
		$this->assertNotFalse($content, "Fixture $file must exist");

		$document = new \DOMDocument();
		@$document->loadHTML($content);

		$recipe = $parser->parse($document);

		$this->assertIsString($recipe['name'] ?? null);
		$this->assertNotSame('', trim($recipe['name']));

		$this->assertArrayHasKey('recipeIngredient', $recipe);
		$this->assertIsArray($recipe['recipeIngredient']);
		$this->assertNotEmpty($recipe['recipeIngredient'], 'Ingredients must be extracted');

		$this->assertArrayHasKey('recipeInstructions', $recipe);
		$this->assertNotEmpty($recipe['recipeInstructions'], 'Instructions must be extracted');

		$this->assertArrayHasKey('image', $recipe);
		$this->assertNotEmpty($recipe['image'], 'Image must be extracted');
	}
}
