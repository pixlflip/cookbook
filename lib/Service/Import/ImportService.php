<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service\Import;

use OCA\Cookbook\Exception\ImportException;
use OCA\Cookbook\Exception\RecipeExistsException;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Orchestrates importing a whole collection of recipes from one file.
 */
class ImportService {
	/** @var RecipeFileParserInterface[] */
	private array $parsers;

	public function __construct(
		PaprikaParser $paprikaParser,
		JsonLdFileParser $jsonLdFileParser,
		private RecipeSinkInterface $sink,
		private IL10N $l,
		private LoggerInterface $logger,
	) {
		$this->parsers = [$paprikaParser, $jsonLdFileParser];
	}

	/**
	 * @return string[] Names of the supported formats
	 */
	public function getSupportedFormats(): array {
		return array_map(fn (RecipeFileParserInterface $p) => $p->getName(), $this->parsers);
	}

	/**
	 * Import every recipe of a file.
	 *
	 * A single broken recipe never aborts the whole import; it is recorded in
	 * the summary instead.
	 *
	 * @throws ImportException If the file format is not supported
	 */
	public function importFile(string $path, string $fileName, string $mimeType, bool $copyOnDuplicate): ImportSummary {
		$parser = $this->findParser($path, $fileName, $mimeType);

		if ($parser === null) {
			throw new ImportException($this->l->t('Unsupported import file format.'), step: 'import');
		}

		$summary = new ImportSummary();
		$summary->format = $parser->getName();

		try {
			foreach ($parser->parse($path, $fileName) as $recipe) {
				try {
					$status = $this->sink->store($recipe, $copyOnDuplicate);
					$summary->addEntry($recipe->name, $status);
					$this->logger->info('Imported recipe {name} from {source}', [
						'name' => $recipe->name,
						'source' => $recipe->source ?? $fileName,
					]);
				} catch (RecipeExistsException $e) {
					$summary->addEntry($recipe->name, ImportSummary::STATUS_DUPLICATE, $e->getMessage());
				} catch (\Throwable $e) {
					$this->logger->warning('Could not store imported recipe {name}: {reason}', [
						'name' => $recipe->name,
						'reason' => $e->getMessage(),
					]);
					$summary->addEntry($recipe->name, ImportSummary::STATUS_FAILED, $e->getMessage());
				}
			}
		} catch (ImportException $e) {
			throw $e;
		} catch (\Throwable $e) {
			$this->logger->error('Import of {file} failed: {reason}', [
				'file' => $fileName,
				'reason' => $e->getMessage(),
			]);
			$summary->addEntry($fileName, ImportSummary::STATUS_FAILED, $e->getMessage());
		}

		return $summary;
	}

	private function findParser(string $path, string $fileName, string $mimeType): ?RecipeFileParserInterface {
		foreach ($this->parsers as $parser) {
			try {
				if ($parser->supports($path, $fileName, $mimeType)) {
					return $parser;
				}
			} catch (\Throwable $e) {
				$this->logger->debug('Parser {parser} failed to check {file}: {reason}', [
					'parser' => $parser->getName(),
					'file' => $fileName,
					'reason' => $e->getMessage(),
				]);
			}
		}

		return null;
	}
}
