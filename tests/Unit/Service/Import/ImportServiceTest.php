<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Service\Import;

use OCA\Cookbook\Exception\ImportException;
use OCA\Cookbook\Exception\RecipeExistsException;
use OCA\Cookbook\Service\Import\ImportService;
use OCA\Cookbook\Service\Import\ImportSummary;
use OCA\Cookbook\Service\Import\JsonLdFileParser;
use OCA\Cookbook\Service\Import\PaprikaParser;
use OCA\Cookbook\Service\Import\ParsedRecipe;
use OCA\Cookbook\Service\Import\RecipeSinkInterface;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ImportServiceTest extends TestCase {
	private string $file;
	private RecipeSinkInterface $sink;
	private ImportService $service;

	protected function setUp(): void {
		parent::setUp();

		$l = $this->createStub(IL10N::class);
		$logger = $this->createStub(LoggerInterface::class);

		$this->sink = new class implements RecipeSinkInterface {
			public array $stored = [];

			public function store(ParsedRecipe $recipe, bool $copyOnDuplicate): string {
				if ($recipe->name === 'Duplicate') {
					throw new RecipeExistsException('Another recipe with that name already exists');
				}

				$this->stored[] = $recipe->name;

				return ImportSummary::STATUS_IMPORTED;
			}
		};

		$this->service = new ImportService(
			new PaprikaParser($l, $logger),
			new JsonLdFileParser($l, $logger),
			$this->sink,
			$l,
			$logger,
		);

		$this->file = tempnam(sys_get_temp_dir(), 'import') . '.json';
	}

	protected function tearDown(): void {
		if (is_file($this->file)) {
			unlink($this->file);
		}
		parent::tearDown();
	}

	public function testImportReportsEveryRecipe(): void {
		file_put_contents($this->file, json_encode([
			'recipes' => [
				['@type' => 'Recipe', 'name' => 'Good one'],
				['@type' => 'Recipe', 'name' => 'Duplicate'],
				['@type' => 'Recipe', 'name' => 'Good two'],
			],
		]));

		$summary = $this->service->importFile($this->file, 'export.json', 'application/json', false);

		$this->assertSame('JSON-LD', $summary->format);
		$this->assertSame(2, $summary->imported);
		$this->assertSame(1, $summary->duplicates);
		$this->assertSame(0, $summary->failed);
		$this->assertSame(['Good one', 'Good two'], $this->sink->stored);
	}

	public function testUnsupportedFormatThrows(): void {
		file_put_contents($this->file, 'hello');

		$this->expectException(ImportException::class);
		$this->service->importFile($this->file, 'notes.txt', 'text/plain', false);
	}
}
