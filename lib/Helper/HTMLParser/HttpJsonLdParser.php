<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Helper\HTMLParser;

use OCA\Cookbook\Exception\HtmlParsingException;
use OCA\Cookbook\Service\JsonService;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * This class is an AbstractHtmlParser which tries to extract a JSON+LD script from the HTML page.
 * @author Christian Wolf
 */
class HttpJsonLdParser extends AbstractHtmlParser {
	/** Maximum nesting depth when searching a JSON-LD document for a recipe. */
	private const MAX_DEPTH = 10;

	/**
	 * Keys that commonly wrap the actual content in JSON-LD documents.
	 * They are searched recursively for a recipe object.
	 */
	private const CONTAINER_KEYS = [
		'mainEntity',
		'mainEntityOfPage',
		'itemListElement',
		'hasPart',
		'item',
		'@reverse',
		'about',
	];

	/**
	 * @var JsonService
	 */
	private $jsonService;

	public function __construct(IL10N $l10n, LoggerInterface $logger, JsonService $jsonService) {
		parent::__construct($l10n, $logger);

		$this->jsonService = $jsonService;
	}

	#[\Override]
	public function getName(): string {
		return 'JSON-LD';
	}

	#[\Override]
	public function parse(\DOMDocument $document): array {
		$xpath = new \DOMXPath($document);

		$json_ld_elements = $xpath->query("//*[@type='application/ld+json']");

		$this->logger->debug('JSON-LD parser found {count} ld+json elements', ['count' => $json_ld_elements->length]);

		foreach ($json_ld_elements as $json_ld_element) {
			if (!$json_ld_element || !$json_ld_element->nodeValue) {
				continue;
			}

			$json = $this->decodeJson($json_ld_element->nodeValue);
			if ($json === null) {
				continue;
			}

			$recipe = $this->findRecipe($json);
			if ($recipe === null) {
				continue;
			}

			// Resolve image references that point into a @graph structure.
			$graph = $this->collectGraphNodes($json);
			if ($graph !== []) {
				$recipe = $this->resolveImageReference($recipe, $graph);
			}

			// Inherit the context of the enclosing document if the recipe has none.
			if (!isset($recipe['@context']) && isset($json['@context'])) {
				$recipe['@context'] = $json['@context'];
			}

			return $recipe;
		}

		throw new HtmlParsingException($this->l->t('Could not find recipe in HTML code.'));
	}

	/**
	 * Decode a raw JSON-LD string.
	 *
	 * Tries the raw string first (correct JSON), then an entity-decoded variant,
	 * and as a last resort collapses whitespace like the historical parser did.
	 */
	private function decodeJson(string $raw): ?array {
		$raw = trim($raw);

		$collapsed = preg_replace('/\s+/', ' ', $raw);
		if (!is_string($collapsed)) {
			$collapsed = $raw;
		}

		$candidates = [
			// Keep the historical behaviour: some sites emit raw newlines inside strings.
			$collapsed,
			$raw,
			html_entity_decode($collapsed, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
			html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
		];

		foreach ($candidates as $candidate) {
			$decoded = json_decode($candidate, true);
			if (is_array($decoded)) {
				return $decoded;
			}
		}

		$this->logger->debug('JSON-LD decode failed: {error}', ['error' => json_last_error_msg()]);

		return null;
	}

	/**
	 * Search a decoded JSON-LD structure for a recipe object.
	 *
	 * @param array $node The decoded JSON node
	 * @param int $depth Current recursion depth
	 * @return ?array The normalized recipe or null
	 */
	private function findRecipe(array $node, int $depth = 0): ?array {
		if ($depth > self::MAX_DEPTH) {
			return null;
		}

		if ($this->jsonService->isSchemaObject($node, 'Recipe', false, false)) {
			return $this->normalizeRecipe($node);
		}

		// A @graph wrapping the actual entities.
		if (isset($node['@graph']) && is_array($node['@graph'])) {
			$found = $this->findRecipeInList($node['@graph'], $depth + 1);
			if ($found !== null) {
				return $found;
			}
		}

		// An indexed array of objects.
		if (array_is_list($node)) {
			return $this->findRecipeInList($node, $depth + 1);
		}

		// Other common wrapper properties.
		foreach (self::CONTAINER_KEYS as $key) {
			if (!isset($node[$key])) {
				continue;
			}

			$value = $node[$key];
			if (is_array($value)) {
				$found = $this->findRecipe($value, $depth + 1);
				if ($found !== null) {
					return $found;
				}
			}
		}

		return null;
	}

	private function findRecipeInList(array $list, int $depth): ?array {
		foreach ($list as $item) {
			if (!is_array($item)) {
				continue;
			}

			$found = $this->findRecipe($item, $depth);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}

	/**
	 * Normalize a recipe object so that downstream filters can rely on it.
	 */
	private function normalizeRecipe(array $recipe): array {
		if (isset($recipe['@type']) && is_array($recipe['@type'])) {
			// Keep the recipe type but drop unrelated types.
			$recipe['@type'] = 'Recipe';
		}

		return $recipe;
	}

	/**
	 * Collect all nodes of a @graph structure (recursively) for reference resolving.
	 *
	 * @return array<array>
	 */
	private function collectGraphNodes(array $node): array {
		$nodes = [];

		if (isset($node['@graph']) && is_array($node['@graph'])) {
			foreach ($node['@graph'] as $entry) {
				if (is_array($entry)) {
					$nodes[] = $entry;
					$nodes = array_merge($nodes, $this->collectGraphNodes($entry));
				}
			}
		}

		return $nodes;
	}

	/**
	 * Replace an image reference like {"@id": "..."} by the referenced object of the graph
	 *
	 * @param array $recipe The recipe found in the graph
	 * @param array $graph The graph containing the referenced object
	 * @return array The recipe with the resolved image reference
	 */
	private function resolveImageReference(array $recipe, array $graph): array {
		$image = $recipe['image'] ?? null;

		if (!is_array($image) || !isset($image['@id']) || !is_string($image['@id'])) {
			return $recipe;
		}

		foreach ($graph as $node) {
			if (is_array($node) && ($node['@id'] ?? null) === $image['@id']) {
				$recipe['image'] = $node;
				break;
			}
		}

		return $recipe;
	}
}
