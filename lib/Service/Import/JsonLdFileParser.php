<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service\Import;

use OCA\Cookbook\Exception\ImportException;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Importer for schema.org JSON-LD files.
 *
 * Supported inputs:
 *  - a single .json/.jsonld file containing one recipe, an array of recipes,
 *    a @graph document, or a {"recipes": [...]} wrapper
 *  - a zip archive of such JSON files
 *
 * The {"recipes": [...]} wrapper is exactly what RecipeSage's JSON-LD export
 * produces, so RecipeSage exports are handled here as well.
 */
class JsonLdFileParser implements RecipeFileParserInterface {
	private const MAX_FILE_BYTES = 50 * 1024 * 1024;
	private const MAX_IMAGE_BYTES = 10 * 1024 * 1024;
	private const MAX_DEPTH = 10;

	public function __construct(
		private IL10N $l,
		private LoggerInterface $logger,
	) {
	}

	public function getName(): string {
		return 'JSON-LD';
	}

	public function supports(string $path, string $fileName, string $mimeType): bool {
		$extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

		if (in_array($extension, ['json', 'jsonld', 'ld+json'], true)) {
			return true;
		}

		if (str_contains(strtolower($mimeType), 'json')) {
			return true;
		}

		if (ZipHelper::isZip($path)) {
			$zip = new \ZipArchive();
			if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
				return false;
			}

			try {
				for ($i = 0; $i < $zip->numFiles; $i++) {
					$name = $zip->getNameIndex($i);
					if (is_string($name) && str_ends_with(strtolower($name), '.json') && !str_starts_with(basename($name), '._')) {
						return true;
					}
				}
			} finally {
				$zip->close();
			}
		}

		return false;
	}

	public function parse(string $path, string $fileName): \Generator {
		if (ZipHelper::isZip($path)) {
			yield from $this->parseZip($path);
			return;
		}

		$size = filesize($path);
		if ($size !== false && $size > self::MAX_FILE_BYTES) {
			throw new ImportException($this->l->t('The import file is too large.'), step: 'import');
		}

		$content = file_get_contents($path);
		if ($content === false) {
			throw new ImportException($this->l->t('Cannot read the import file.'), step: 'import');
		}

		yield from $this->parseContent($content, $fileName);
	}

	private function parseZip(string $path): \Generator {
		$zip = ZipHelper::open($path, $this->l);

		try {
			$total = 0;
			foreach (ZipHelper::entries($zip, $this->l) as $index => $name) {
				if (!str_ends_with(strtolower($name), '.json') || str_starts_with(basename($name), '._')) {
					continue;
				}

				try {
					$content = ZipHelper::readEntry($zip, $index, $total, $this->l);
					yield from $this->parseContent($content, $name);
				} catch (\Throwable $e) {
					$this->logger->warning('Skipping JSON-LD entry {name}: {reason}', [
						'name' => $name,
						'reason' => $e->getMessage(),
					]);
				}
			}
		} finally {
			$zip->close();
		}
	}

	private function parseContent(string $content, string $source): \Generator {
		$data = json_decode($content, true);

		if (!is_array($data)) {
			$this->logger->debug('JSON-LD file {source} is not a JSON object/array', ['source' => $source]);
			return;
		}

		if (isset($data['recipes']) && is_array($data['recipes'])) {
			// RecipeSage JSON-LD export wrapper
			$data = $data['recipes'];
		}

		$index = 0;
		foreach ($this->collectRecipeNodes($data) as $recipe) {
			$index++;
			$name = trim((string)($recipe['name'] ?? ''));

			if ($name === '') {
				$name = sprintf('Imported recipe %d', $index);
			}

			[$json, $imageData] = $this->normalize($recipe);
			$json['name'] = $name;

			yield new ParsedRecipe($name, $json, $imageData, $source);
		}
	}

	/**
	 * Recursively collect all schema.org Recipe nodes.
	 *
	 * @return \Generator<array>
	 */
	private function collectRecipeNodes(array $node, int $depth = 0): \Generator {
		if ($depth > self::MAX_DEPTH) {
			return;
		}

		if ($this->isRecipe($node)) {
			yield $node;
			return;
		}

		foreach ($node as $value) {
			if (is_array($value)) {
				yield from $this->collectRecipeNodes($value, $depth + 1);
			}
		}
	}

	private function isRecipe(array $node): bool {
		$type = $node['@type'] ?? null;

		if (is_string($type)) {
			return strcasecmp($type, 'Recipe') === 0;
		}

		if (is_array($type)) {
			foreach ($type as $entry) {
				if (is_string($entry) && strcasecmp($entry, 'Recipe') === 0) {
					return true;
				}
			}
		}

		// Some exports omit @type but clearly are recipes.
		return $type === null
			&& (isset($node['recipeIngredient']) || isset($node['recipeInstructions']))
			&& isset($node['name']);
	}

	/**
	 * @return array{0: array, 1: ?string}
	 */
	private function normalize(array $recipe): array {
		if (isset($recipe['@type']) && is_array($recipe['@type'])) {
			$recipe['@type'] = 'Recipe';
		}
		$recipe['@context'] = $recipe['@context'] ?? 'http://schema.org';
		$recipe['@type'] = $recipe['@type'] ?? 'Recipe';

		$imageData = $this->extractDataUriImage($recipe['image'] ?? null);
		if ($imageData !== null) {
			$recipe['image'] = '';
		}

		return [$recipe, $imageData];
	}

	private function extractDataUriImage($image): ?string {
		$candidates = [];

		if (is_string($image)) {
			$candidates[] = $image;
		} elseif (is_array($image)) {
			if (is_string($image['url'] ?? null)) {
				$candidates[] = $image['url'];
			}
			if (is_string($image['contentUrl'] ?? null)) {
				$candidates[] = $image['contentUrl'];
			}
			foreach ($image as $entry) {
				if (is_string($entry)) {
					$candidates[] = $entry;
				} elseif (is_array($entry)) {
					if (is_string($entry['url'] ?? null)) {
						$candidates[] = $entry['url'];
					}
					if (is_string($entry['contentUrl'] ?? null)) {
						$candidates[] = $entry['contentUrl'];
					}
				}
			}
		}

		foreach ($candidates as $candidate) {
			if (!preg_match('#^data:image/[a-z0-9.+-]+;base64,#i', $candidate)) {
				continue;
			}

			$base64 = substr($candidate, strpos($candidate, ',') + 1);
			$decoded = base64_decode($base64, true);
			if ($decoded === false || $decoded === '' || strlen($decoded) > self::MAX_IMAGE_BYTES) {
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
