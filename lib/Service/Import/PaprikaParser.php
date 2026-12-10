<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service\Import;

use OCA\Cookbook\Exception\ImportException;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Importer for Paprika export files (.paprikarecipes).
 *
 * The format is a zip archive. Every entry is a gzipped JSON document with the
 * fields Paprika uses (name, ingredients, directions, times, categories, and
 * optionally embedded base64 photos).
 */
class PaprikaParser implements RecipeFileParserInterface {
	private const MAX_IMAGE_BYTES = 10 * 1024 * 1024;
	private const GZIP_MAGIC = "\x1f\x8b";

	public function __construct(
		private IL10N $l,
		private LoggerInterface $logger,
	) {
	}

	public function getName(): string {
		return 'Paprika';
	}

	public function supports(string $path, string $fileName, string $mimeType): bool {
		if (str_ends_with(strtolower($fileName), '.paprikarecipes')) {
			return true;
		}

		if (!ZipHelper::isZip($path)) {
			return false;
		}

		$zip = new \ZipArchive();
		if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
			return false;
		}

		try {
			for ($i = 0; $i < min($zip->numFiles, 10); $i++) {
				$content = $zip->getFromIndex($i, 16);
				if ($content !== false && str_starts_with($content, self::GZIP_MAGIC)) {
					return true;
				}
			}

			return false;
		} finally {
			$zip->close();
		}
	}

	public function parse(string $path, string $fileName): \Generator {
		$zip = ZipHelper::open($path, $this->l);

		try {
			$total = 0;
			foreach (ZipHelper::entries($zip, $this->l) as $index => $name) {
				$base = basename($name);
				if (str_starts_with($base, '._') || str_starts_with($name, '__MACOSX/') || $base === '.DS_Store') {
					continue;
				}

				try {
					$raw = ZipHelper::readEntry($zip, $index, $total, $this->l);
					$recipe = $this->parseEntry($raw);
					if ($recipe !== null) {
						yield $recipe;
					}
				} catch (\Throwable $e) {
					// One broken entry must not abort the whole import.
					$this->logger->warning('Skipping Paprika entry {name}: {reason}', [
						'name' => $name,
						'reason' => $e->getMessage(),
					]);
				}
			}
		} finally {
			$zip->close();
		}
	}

	private function parseEntry(string $raw): ?ParsedRecipe {
		if (str_starts_with($raw, self::GZIP_MAGIC)) {
			// Bound the decompressed size to defeat gzip bombs.
			$raw = @gzdecode($raw, ZipHelper::MAX_ENTRY_BYTES);
			if ($raw === false) {
				throw new ImportException($this->l->t('Cannot decompress an entry of the archive.'), step: 'import');
			}
		}

		$data = json_decode($raw, true);
		if (!is_array($data)) {
			throw new ImportException($this->l->t('An entry of the archive is not valid JSON.'), step: 'import');
		}

		$name = trim((string)($data['name'] ?? ''));
		if ($name === '') {
			return null;
		}

		$categories = array_values(array_filter(array_map(
			fn ($x) => is_string($x) ? trim($x) : '',
			is_array($data['categories'] ?? null) ? $data['categories'] : []
		)));

		$json = [
			'@context' => 'http://schema.org',
			'@type' => 'Recipe',
			'name' => $name,
			'description' => (string)($data['description'] ?? ''),
			'url' => (string)($data['source_url'] ?? $data['source'] ?? ''),
			'recipeYield' => $data['servings'] ?? null,
			'prepTime' => DurationParser::toIso($data['prep_time'] ?? null),
			'cookTime' => DurationParser::toIso($data['cook_time'] ?? null),
			'totalTime' => DurationParser::toIso($data['total_time'] ?? null),
			'recipeIngredient' => $this->splitLines((string)($data['ingredients'] ?? '')),
			'recipeInstructions' => $this->splitLines((string)($data['directions'] ?? '')),
			'keywords' => implode(',', $categories),
			'recipeCategory' => $categories[0] ?? '',
			'image' => (string)($data['image_url'] ?? ''),
		];

		if (trim((string)($data['notes'] ?? '')) !== '') {
			$json['description'] = trim($json['description'] . "\n\n" . (string)$data['notes']);
		}

		$imageData = $this->extractImage($data);

		return new ParsedRecipe($name, $json, $imageData, 'paprika');
	}

	private function splitLines(string $text): array {
		$lines = preg_split('/\r\n|\r|\n/', $text) ?: [];

		return array_values(array_filter(array_map('trim', $lines), fn ($x) => $x !== ''));
	}

	private function extractImage(array $data): ?string {
		$candidates = [];

		if (is_array($data['photos'] ?? null)) {
			foreach ($data['photos'] as $photo) {
				if (is_array($photo) && is_string($photo['data'] ?? null)) {
					$candidates[] = $photo['data'];
				}
			}
		}

		if (is_string($data['photo_data'] ?? null)) {
			$candidates[] = $data['photo_data'];
		}

		foreach ($candidates as $base64) {
			$decoded = base64_decode($base64, true);
			if ($decoded === false || $decoded === '') {
				continue;
			}

			if (strlen($decoded) > self::MAX_IMAGE_BYTES) {
				$this->logger->info('Paprika image exceeds size limit, skipping');
				continue;
			}

			if (@getimagesizefromstring($decoded) === false) {
				continue;
			}

			return $decoded;
		}

		return null;
	}
}
