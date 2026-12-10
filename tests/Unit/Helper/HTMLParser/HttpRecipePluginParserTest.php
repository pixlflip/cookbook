<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Helper\HTMLParser;

use OCA\Cookbook\Exception\HtmlParsingException;
use OCA\Cookbook\Helper\HTMLParser\HttpRecipePluginParser;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Test the fallback parser for WP Recipe Maker and Tasty Recipes markup.
 *
 * The fixtures are real pages from the respective sites with the JSON-LD
 * script blocks removed, so that only the plugin markup remains. That mirrors
 * sites which do not emit schema.org data at all.
 */
class HttpRecipePluginParserTest extends TestCase {
	private HttpRecipePluginParser $parser;

	protected function setUp(): void {
		parent::setUp();
		$this->parser = new HttpRecipePluginParser($this->createStub(IL10N::class), $this->createStub(LoggerInterface::class));
	}

	private function parseFile(string $file): array {
		$content = file_get_contents(__DIR__ . '/res_Import/' . $file);
		$this->assertNotFalse($content);

		$document = new \DOMDocument();
		@$document->loadHTML($content);

		return $this->parser->parse($document);
	}

	public function testWprmMarkup(): void {
		$recipe = $this->parseFile('recipetineats_wprm_only.html');

		$this->assertNotSame('', trim($recipe['name']));
		$this->assertNotEmpty($recipe['recipeIngredient']);
		$this->assertNotEmpty($recipe['recipeInstructions']);
		$this->assertNotEmpty($recipe['image']);
		$this->assertArrayHasKey('totalTime', $recipe);
		$this->assertMatchesRegularExpression('/^PT\d+H\d+M$/', $recipe['totalTime']);
	}

	public function testTastyMarkup(): void {
		$recipe = $this->parseFile('pinchofyum_tasty_only.html');

		$this->assertNotSame('', trim($recipe['name']));
		$this->assertNotEmpty($recipe['recipeIngredient']);
		$this->assertNotEmpty($recipe['recipeInstructions']);
		$this->assertNotEmpty($recipe['image']);
		$this->assertArrayHasKey('totalTime', $recipe);
	}

	public function testUnknownMarkupThrows(): void {
		$document = new \DOMDocument();
		$document->loadHTML('<html><body><p>Just text</p></body></html>');

		$this->expectException(HtmlParsingException::class);
		$this->parser->parse($document);
	}
}
