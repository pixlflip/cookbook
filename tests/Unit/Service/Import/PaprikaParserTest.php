<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Service\Import;

use OCA\Cookbook\Service\Import\PaprikaParser;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PaprikaParserTest extends TestCase {
	private const TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

	private PaprikaParser $parser;
	private string $file;

	protected function setUp(): void {
		parent::setUp();
		$this->parser = new PaprikaParser($this->createStub(IL10N::class), $this->createStub(LoggerInterface::class));
		$this->file = tempnam(sys_get_temp_dir(), 'paprika') . '.paprikarecipes';
	}

	protected function tearDown(): void {
		if (is_file($this->file)) {
			unlink($this->file);
		}
		parent::tearDown();
	}

	private function buildZip(array $entries): void {
		$zip = new \ZipArchive();
		$this->assertTrue($zip->open($this->file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
		foreach ($entries as $name => $content) {
			$zip->addFromString($name, $content);
		}
		$zip->close();
	}

	public function testSupportsPaprikaExtension(): void {
		file_put_contents($this->file, '');
		$this->assertTrue($this->parser->supports($this->file, 'my-recipes.paprikarecipes', ''));
	}

	public function testParseRecipes(): void {
		$recipe1 = [
			'name' => 'Pancakes',
			'ingredients' => "2 cups flour\n1 cup milk",
			'directions' => "Mix everything.\nBake.",
			'servings' => '4',
			'prep_time' => '10 min',
			'cook_time' => '20 minutes',
			'total_time' => '30 minutes',
			'categories' => ['Breakfast', 'Sweet'],
			'source_url' => 'https://example.com/pancakes',
			'photos' => [['data' => self::TINY_PNG]],
		];
		$recipe2 = [
			'name' => 'Soup',
			'ingredients' => '1 onion',
			'directions' => 'Cook it.',
		];

		$this->buildZip([
			'recipe1.json' => gzencode(json_encode($recipe1)),
			'recipe2.json' => gzencode(json_encode($recipe2)),
			'broken.json' => 'not gzip and not json',
		]);

		$recipes = iterator_to_array($this->parser->parse($this->file, 'x.paprikarecipes'), false);

		$this->assertCount(2, $recipes);

		$this->assertSame('Pancakes', $recipes[0]->name);
		$this->assertSame(['2 cups flour', '1 cup milk'], $recipes[0]->json['recipeIngredient']);
		$this->assertSame(['Mix everything.', 'Bake.'], $recipes[0]->json['recipeInstructions']);
		$this->assertSame('PT0H10M', $recipes[0]->json['prepTime']);
		$this->assertSame('PT0H20M', $recipes[0]->json['cookTime']);
		$this->assertSame('Breakfast,Sweet', $recipes[0]->json['keywords']);
		$this->assertSame('Breakfast', $recipes[0]->json['recipeCategory']);
		$this->assertNotNull($recipes[0]->imageData);

		$this->assertSame('Soup', $recipes[1]->name);
		$this->assertNull($recipes[1]->imageData);
	}
}
