<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Helper\Ingredient;

/**
 * Parses a free-text ingredient line into quantity, unit, name and notes.
 *
 * This class is intentionally free of Nextcloud dependencies: it is a pure
 * function of its input and is unit tested separately.
 */
class IngredientParser {
	private const UNICODE_FRACTIONS = [
		'½' => '1/2',
		'⅓' => '1/3',
		'⅔' => '2/3',
		'¼' => '1/4',
		'¾' => '3/4',
		'⅕' => '1/5',
		'⅖' => '2/5',
		'⅗' => '3/5',
		'⅘' => '4/5',
		'⅙' => '1/6',
		'⅚' => '5/6',
		'⅐' => '1/7',
		'⅛' => '1/8',
		'⅜' => '3/8',
		'⅝' => '5/8',
		'⅞' => '7/8',
		'⅑' => '1/9',
		'⅒' => '1/10',
	];

	private const QUANTITY = '(?:\d+\s+\d+\s*\/\s*\d+|\d+\s*\/\s*\d+|\d*\.\d+|\d+)';

	private UnitRegistry $units;

	public function __construct(?UnitRegistry $units = null) {
		$this->units = $units ?? new UnitRegistry();
	}

	public function parse(string $line): ParsedIngredient {
		$raw = trim($line);

		if ($raw === '') {
			return new ParsedIngredient($raw, name: $raw);
		}

		$working = $raw;

		// Pull out parenthetical/bracketed notes but keep them for display.
		/** @var list<string> $notes */
		$notes = [];
		$working = preg_replace_callback('/[\(\[]([^\)\]]*)[\)\]]/u', function (array $m) use (&$notes) {
			$notes[] = trim($m[1]);

			return ' ';
		}, $working) ?? $working;
		$working = $this->normalizeSpaces($working);

		// Some sources use U+2044 FRACTION SLASH instead of "/".
		$working = str_replace('⁄', '/', $working);

		// Turn unicode fractions into ascii fractions ("1½" -> "1 1/2").
		$working = preg_replace_callback('/(?<=\d)([' . implode('', array_keys(self::UNICODE_FRACTIONS)) . '])/u', function (array $m) {
			return ' ' . $m[1];
		}, $working) ?? $working;
		$working = strtr($working, self::UNICODE_FRACTIONS);

		// Leading quantity, optionally a range ("2-3", "2 to 3").
		$quantity = null;
		$quantityMax = null;
		$pattern = '/^\s*(' . self::QUANTITY . ')(?:\s*(?:-|–|—|to)\s*(' . self::QUANTITY . '))?\s*/u';

		if (preg_match($pattern, $working, $m)) {
			$quantity = $this->toNumber($m[1]);
			if (isset($m[2]) && $m[2] !== '') {
				$quantityMax = $this->toNumber($m[2]);
			}
			$working = substr($working, strlen($m[0]));
		}

		$unit = null;
		$dimension = null;

		// Try to match a unit at the start of the remainder.
		if ($quantity !== null && preg_match('/^([A-Za-z]+\.?)(?:\s+([A-Za-z]+\.?))?\s*/u', $working, $m)) {
			$candidates = [];
			if (isset($m[2]) && $m[2] !== '') {
				$candidates[] = $this->normalizeUnitToken($m[1] . ' ' . $m[2]);
			}
			$candidates[] = $this->normalizeUnitToken($m[1]);

			foreach ($candidates as $candidate) {
				$info = $this->units->lookup($candidate);
				if ($info !== null) {
					$unit = $info['unit'];
					$dimension = $info['dimension'];
					// Consume the matched token(s).
					$consumed = $candidate === $this->normalizeUnitToken($m[1] . ' ' . ($m[2] ?? ''))
						? strlen($m[1] . ' ' . ($m[2] ?? ''))
						: strlen($m[1]);
					$working = ltrim(substr($working, $consumed));
					break;
				}
			}
		}

		// Drop a leading "of" ("2 cups of flour").
		$working = preg_replace('/^of\s+/i', '', $working) ?? $working;

		$name = $this->normalizeName($working);

		if ($quantity !== null && $name === '') {
			$name = $raw;
		}

		return new ParsedIngredient(
			raw: $raw,
			quantity: $quantity,
			quantityMax: $quantityMax,
			unit: $unit,
			dimension: $dimension,
			name: $name,
			notes: count($notes) > 0 ? implode('; ', $notes) : null,
			parsed: $quantity !== null,
		);
	}

	private function normalizeUnitToken(string $token): string {
		// Single letter units are case sensitive: T = tablespoon, t = teaspoon.
		$trimmed = rtrim(trim($token), '.');
		if ($trimmed === 'T') {
			return 'tbsp';
		}
		if ($trimmed === 't') {
			return 'tsp';
		}

		$token = strtolower($trimmed);
		$token = str_replace('.', '', $token);
		$token = $this->normalizeSpaces($token);

		return $token;
	}

	private function normalizeName(string $name): string {
		$name = trim($name);
		$name = trim($name, " \t\n\r\0\x0B,;.-");
		$name = $this->normalizeSpaces($name);

		return $name;
	}

	private function normalizeSpaces(string $text): string {
		return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
	}

	private function toNumber(string $value): float {
		$value = trim($value);

		if (str_contains($value, ' ')) {
			// Mixed number, e.g. "1 1/2".
			[$whole, $fraction] = preg_split('/\s+/', $value, 2);

			return (float)$whole + $this->toNumber($fraction);
		}

		if (str_contains($value, '/')) {
			[$num, $den] = explode('/', $value);
			$den = (float)$den;

			return $den == 0.0 ? 0.0 : (float)$num / $den;
		}

		return (float)$value;
	}
}
