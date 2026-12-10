<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Helper\Filter\JSON;

use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Select the best image URL.
 *
 * This filter makes a few sanity checks on the recipe image URL.
 * It tries to guess the image URL with the highest resolution heuristically.
 *
 * It ensures that the image property is no object but a pure URL.
 */
class ExtractImageUrlFilter extends AbstractJSONFilter {
	/** @var IL10N */
	private $l;

	/** @var LoggerInterface */
	private $logger;

	public function __construct(IL10N $l, LoggerInterface $logger) {
		$this->l = $l;
		$this->logger = $logger;
	}

	#[\Override]
	public function apply(array &$json): bool {
		if (!isset($json['image']) || !$json['image']) {
			$json['image'] = '';
			return true;
		}

		if (is_string($json['image'])) {
			// We do not change anything here
			return false;
		}

		if (!is_array($json['image'])) {
			// It is neither a plain string nor a JSON object
			$this->logger->info($this->l->t('The given image for the recipe %s cannot be parsed. Aborting and skipping it.', [$json['name']]));
			$json['image'] = '';

			return true;
		}

		// We have an array of images or an object
		if (isset($json['image']['url']) || isset($json['image']['contentUrl'])) {
			// We have a single object. Use it.
			$json['image'] = $json['image']['url'] ?? $json['image']['contentUrl'];

			return true;
		}

		if (isset($json['image']['@id'])) {
			// This seems to ben object part of a @graph structure. We cannot handle this for now.
			$json['image'] = '';
			return true;
		}

		// We have an array of images. Extract the URLs together with optional dimensions
		$images = [];
		foreach ($json['image'] as $entry) {
			if (is_string($entry)) {
				$images[] = ['url' => $entry, 'area' => null];
				continue;
			}

			if (is_array($entry)) {
				$url = $entry['url'] ?? $entry['contentUrl'] ?? null;
				if (!is_string($url) || $url === '') {
					continue;
				}

				$area = null;
				if (isset($entry['width'], $entry['height']) && is_numeric($entry['width']) && is_numeric($entry['height'])) {
					$area = (int)$entry['width'] * (int)$entry['height'];
				}

				$images[] = ['url' => $url, 'area' => $area];
			}
		}

		if (count($images) === 1) {
			$json['image'] = $images[0]['url'];

			return true;
		}

		if (count($images) === 0) {
			$this->logger->info($this->l->t('No valid recipe was left after heuristics of recipe %s.', [$json['name']]));
			$json['image'] = '';

			return true;
		}

		// Prefer explicit dimensions when the publisher provides them.
		$withArea = array_filter($images, fn ($x) => $x['area'] !== null);
		if ($withArea !== []) {
			usort($withArea, fn ($a, $b) => $b['area'] <=> $a['area']);
			$json['image'] = $withArea[0]['url'];

			return true;
		}

		$maxSum = -1;
		$changed = false;

		foreach ($images as $img) {
			$regex = preg_match_all('/\d+/', $img['url'], $matches);

			if ($regex !== false && $regex > 0) {
				$sum = array_sum(array_map(fn ($x) => ((int)$x), $matches[0]));

				if ($sum > $maxSum) {
					$json['image'] = $img['url'];
					$maxSum = $sum;
					$changed = true;
				}
			}
		}

		if (!$changed) {
			$this->logger->info($this->l->t('Heuristics failed for image extraction of recipe %s.', [$json['name']]));

			$json['image'] = $images[0]['url'];
		}

		return true;
	}
}
