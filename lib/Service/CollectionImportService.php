<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service;

use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Extract candidate recipe links from a page that lists many recipes
 * (a blog category page, a roundup, or a public collection page).
 *
 * This class only works on an already downloaded DOM document so it can be
 * tested offline.
 */
class CollectionImportService {
	private const MAX_LINKS = 500;

	/** Path fragments that indicate a recipe detail page. */
	private const RECIPE_HINTS = ['/recipe/', '/recipes/', '/rezept/', '/receta/', '/ricetta/'];

	/** Path fragments that indicate a listing rather than a recipe. */
	private const LISTING_HINTS = [
		'/category/', '/categories/', '/tag/', '/tags/', '/author/', '/search',
		'/page/', '/collection/', '/collections/', '/topic/', '/topics/',
		'/recipes/collection', '/recipe/all', '/cookbooks/', '/meal-plan',
	];

	public function __construct(
		private IL10N $l,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @return array<array{url: string, title: string}>
	 */
	public function extractRecipeLinks(\DOMDocument $document, string $pageUrl): array {
		$xpath = new \DOMXPath($document);

		$baseUrl = $this->determineBaseUrl($xpath, $pageUrl);
		$host = parse_url($baseUrl, PHP_URL_HOST) ?: '';

		$candidates = [];

		// 1. Explicit JSON-LD ItemList entries are the most reliable source.
		foreach ($this->extractJsonLdListItems($document, $baseUrl) as $url => $title) {
			$candidates[$url] = $title;
		}

		// 2. Plain anchors that look like recipe detail pages.
		foreach ($xpath->query('//a[@href]') as $anchor) {
			if (!($anchor instanceof \DOMElement)) {
				continue;
			}

			$url = $this->resolveUrl($anchor->getAttribute('href'), $baseUrl);
			if ($url === null) {
				continue;
			}

			$parsedHost = parse_url($url, PHP_URL_HOST) ?: '';
			if ($host !== '' && $parsedHost !== $host) {
				// Keep cross-domain links only if the anchor explicitly marks a recipe.
				if (!str_contains(strtolower($anchor->getAttribute('class') . ' ' . $anchor->getAttribute('rel')), 'recipe')) {
					continue;
				}
			}

			$title = $this->normalizeTitle($anchor->textContent);
			if ($this->isNavigationAnchor($anchor)) {
				continue;
			}
			if (!$this->looksLikeRecipeLink($url, $title, $anchor)) {
				continue;
			}
			if (!isset($candidates[$url]) || ($candidates[$url] === '' && $title !== '')) {
				$candidates[$url] = $title;
			}
		}

		$result = [];
		foreach ($candidates as $url => $title) {
			if (count($result) >= self::MAX_LINKS) {
				break;
			}

			$result[] = [
				'url' => $url,
				'title' => $title !== '' ? $title : $this->titleFromUrl($url),
			];
		}

		$this->logger->debug('Collection import found {count} recipe links on {url}', [
			'count' => count($result),
			'url' => $pageUrl,
		]);

		return $result;
	}

	private function determineBaseUrl(\DOMXPath $xpath, string $pageUrl): string {
		$base = $xpath->query('//base[@href]');
		if ($base !== false && $base->length > 0) {
			$baseNode = $base->item(0);
			if ($baseNode instanceof \DOMElement) {
				$resolved = $this->resolveUrl($baseNode->getAttribute('href'), $pageUrl);
				if ($resolved !== null) {
					return $resolved;
				}
			}
		}

		$canonical = $xpath->query("//link[@rel='canonical']/@href");
		if ($canonical !== false && $canonical->length > 0) {
			$resolved = $this->resolveUrl($canonical->item(0)->nodeValue, $pageUrl);
			if ($resolved !== null) {
				return $resolved;
			}
		}

		return $pageUrl;
	}

	/**
	 * @return array<string, string> url => title
	 */
	private function extractJsonLdListItems(\DOMDocument $document, string $baseUrl): array {
		$xpath = new \DOMXPath($document);
		$result = [];

		foreach ($xpath->query("//script[@type='application/ld+json']") as $node) {
			$data = json_decode((string)$node->nodeValue, true);
			if (!is_array($data)) {
				continue;
			}

			$stack = [$data];
			while ($stack !== []) {
				$item = array_pop($stack);
				if (!is_array($item)) {
					continue;
				}

				$type = $item['@type'] ?? null;
				$types = is_array($type) ? $type : [$type];

				if (in_array('ListItem', $types, true) || in_array('Recipe', $types, true)) {
					$url = $item['url'] ?? null;
					$name = $item['name'] ?? null;
					if (is_string($url)) {
						$resolved = $this->resolveUrl($url, $baseUrl);
						if ($resolved !== null && ($result[$resolved] ?? '') === '') {
							$result[$resolved] = is_string($name) ? $this->normalizeTitle($name) : '';
						}
					}
				}

				foreach ($item as $child) {
					if (is_array($child)) {
						$stack[] = $child;
					}
				}
			}
		}

		return $result;
	}

	private function isNavigationAnchor(\DOMElement $anchor): bool {
		$node = $anchor->parentNode;
		$blockedTags = ['nav', 'header', 'footer'];
		$blockedClasses = ['nav', 'menu', 'sidebar', 'footer', 'breadcrumb', 'widget'];

		for ($i = 0; $node instanceof \DOMElement && $i < 6; $i++) {
			if (in_array(strtolower($node->tagName), $blockedTags, true)) {
				return true;
			}

			$marker = strtolower($node->getAttribute('class') . ' ' . $node->getAttribute('id'));
			foreach ($blockedClasses as $word) {
				if ($marker !== '' && str_contains($marker, $word)) {
					return true;
				}
			}

			$node = $node->parentNode;
		}

		return false;
	}

	private function looksLikeRecipeLink(string $url, string $title, \DOMElement $anchor): bool {
		$path = strtolower((string)parse_url($url, PHP_URL_PATH));

		if ($path === '' || $path === '/') {
			return false;
		}

		foreach (self::LISTING_HINTS as $hint) {
			if (str_contains($path, $hint)) {
				return false;
			}
		}

		// Navigation entries often read "Vegan Recipes" etc.
		if (preg_match('/\brecipes?$/i', $title)) {
			return false;
		}

		// Short links like "DF" or "GF" are category shortcuts.
		if ($title !== '' && mb_strlen($title) <= 3) {
			return false;
		}

		$classAndRel = strtolower($anchor->getAttribute('class') . ' ' . $anchor->getAttribute('rel') . ' ' . $anchor->getAttribute('itemprop'));
		if (str_contains($classAndRel, 'recipe')) {
			return true;
		}

		foreach (self::RECIPE_HINTS as $hint) {
			if (str_contains($path, $hint)) {
				return true;
			}
		}

		// Links inside an article are usually the cards of a listing page.
		if ($this->hasAncestorTag($anchor, 'article')) {
			return $title !== '' && mb_strlen($title) >= 3;
		}

		// Otherwise require a slug-like deep link with a human readable title.
		$segments = array_values(array_filter(explode('/', $path)));
		if (count($segments) >= 2 && $title !== '' && mb_strlen($title) >= 4) {
			$exclude = ['about', 'contact', 'privacy', 'terms', 'login', 'register', 'shop', 'cart', 'newsletter'];
			foreach ($exclude as $word) {
				if (in_array($word, $segments, true)) {
					return false;
				}
			}

			$last = end($segments);

			return strlen($last) >= 15 || preg_match('/\d/', $last) === 1;
		}

		return false;
	}

	private function hasAncestorTag(\DOMElement $element, string $tag): bool {
		$node = $element->parentNode;

		while ($node instanceof \DOMElement) {
			if (strtolower($node->tagName) === $tag) {
				return true;
			}

			$node = $node->parentNode;
		}

		return false;
	}

	private function resolveUrl(string $href, string $baseUrl): ?string {
		$href = trim($href);
		if ($href === '' || str_starts_with($href, '#') || str_starts_with(strtolower($href), 'javascript:') || str_starts_with(strtolower($href), 'mailto:')) {
			return null;
		}

		if (str_starts_with($href, '//')) {
			$scheme = parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https';
			$href = $scheme . ':' . $href;
		} elseif (str_starts_with($href, '/')) {
			$origin = $this->origin($baseUrl);
			$href = $origin . $href;
		} elseif (!preg_match('#^https?://#i', $href)) {
			$dir = rtrim(dirname((string)parse_url($baseUrl, PHP_URL_PATH)), '/');
			$origin = $this->origin($baseUrl);
			$href = $origin . $dir . '/' . $href;
		}

		if (!preg_match('#^https?://#i', $href)) {
			return null;
		}

		// Drop fragments and normalize.
		$href = explode('#', $href)[0];

		return $href;
	}

	private function origin(string $url): string {
		$scheme = parse_url($url, PHP_URL_SCHEME) ?: 'https';
		$host = parse_url($url, PHP_URL_HOST) ?: '';

		return sprintf('%s://%s', $scheme, $host);
	}

	private function normalizeTitle(string $title): string {
		$title = preg_replace('/\s+/u', ' ', $title) ?? $title;
		// Recipe cards often prefix the title with the rating, e.g. "121 reviews / 5 average Name".
		$title = preg_replace('/^\s*[\d.,]+\s*reviews?\s*\/\s*[\d.]+\s*average\s+/iu', '', $title) ?? $title;

		return trim($title);
	}

	private function titleFromUrl(string $url): string {
		$path = (string)parse_url($url, PHP_URL_PATH);
		$slug = basename(rtrim($path, '/'));
		$slug = preg_replace('/[-_]+/', ' ', $slug) ?? $slug;

		return ucfirst(trim($slug));
	}
}
