<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Service\Import;

use OCA\Cookbook\Service\Import\JsonLdFileParser;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class JsonLdFileParserTest extends TestCase {
	private const TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

	private JsonLdFileParser $parser;

	/** @var string[] */
	private array $tempFiles = [];

	protected function setUp(): void {
		parent::setUp();
		$this->parser = new JsonLdFileParser($this->createStub(IL10N::class), $this->createStub(LoggerInterface::class));
	}

	protected function tearDown(): void {
		foreach ($this->tempFiles as $file) {
			if (is_file($file)) {
				unlink($file);
			}
		}
		parent::tearDown();
	}

	private function tempFile(string $content, string $suffix = '.json'): string {
		$file = tempnam(sys_get_temp_dir(), 'jsonld') . $suffix;
		file_put_contents($file, $content);
		$this->tempFiles[] = $file;

		return $file;
	}

	public function testSupportsJsonExtension(): void {
		$file = $this->tempFile('{}');
		$this->assertTrue($this->parser->supports($file, 'recipes.json', 'application/json'));
		$this->assertFalse($this->parser->supports($file, 'recipes.txt', 'text/plain'));
	}

	public function testParseRecipesWrapper(): void {
		// This is the shape of a RecipeSage JSON-LD export.
		$data = [
			'recipes' => [
				['@context' => 'https://schema.org', '@type' => 'Recipe', 'name' => 'One', 'recipeIngredient' => ['a']],
				['@context' => 'https://schema.org', '@type' => 'Recipe', 'name' => 'Two', 'recipeIngredient' => ['b']],
			],
		];
		$file = $this->tempFile(json_encode($data));

		$recipes = iterator_to_array($this->parser->parse($file, 'export.jsonld'), false);

		$this->assertCount(2, $recipes);
		$this->assertSame('One', $recipes[0]->name);
		$this->assertSame('Two', $recipes[1]->name);
	}

	public function testParseGraphArrayTypeAndDataUriImage(): void {
		$data = [
			'@context' => 'https://schema.org',
			'@graph' => [
				['@type' => 'WebSite', 'name' => 'A site'],
				[
					'@type' => ['Recipe', 'NewsArticle'],
					'name' => 'Graph recipe',
					'image' => 'data:image/png;base64,' . self::TINY_PNG,
				],
			],
		];
		$file = $this->tempFile(json_encode($data));

		$recipes = iterator_to_array($this->parser->parse($file, 'graph.json'), false);

		$this->assertCount(1, $recipes);
		$this->assertSame('Graph recipe', $recipes[0]->name);
		$this->assertSame('Recipe', $recipes[0]->json['@type']);
		$this->assertNotNull($recipes[0]->imageData);
		$this->assertSame('', $recipes[0]->json['image']);
	}

	public function testParseZipOfJsonFiles(): void {
		$zipFile = tempnam(sys_get_temp_dir(), 'jsonldzip') . '.zip';
		$this->tempFiles[] = $zipFile;

		$zip = new \ZipArchive();
		$this->assertTrue($zip->open($zipFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
		$zip->addFromString('one.json', json_encode(['@type' => 'Recipe', 'name' => 'Zip one']));
		$zip->addFromString('two.json', json_encode([['@type' => 'Recipe', 'name' => 'Zip two']]));
		$zip->addFromString('notes.txt', 'ignored');
		$zip->close();

		$this->assertTrue($this->parser->supports($zipFile, 'export.zip', 'application/zip'));

		$recipes = iterator_to_array($this->parser->parse($zipFile, 'export.zip'), false);

		$this->assertCount(2, $recipes);
		$this->assertSame(['Zip one', 'Zip two'], array_map(fn ($r) => $r->name, $recipes));
	}
}
