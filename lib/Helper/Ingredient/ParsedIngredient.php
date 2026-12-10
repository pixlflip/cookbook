<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Helper\Ingredient;

/**
 * Value object describing one parsed ingredient line.
 *
 * The parser is deliberately free of any Nextcloud dependency so it can be
 * unit tested in isolation.
 */
class ParsedIngredient {
	public function __construct(
		public string $raw,
		public ?float $quantity = null,
		public ?float $quantityMax = null,
		public ?string $unit = null,
		public ?string $dimension = null,
		public string $name = '',
		public ?string $notes = null,
		public bool $parsed = false,
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return [
			'raw' => $this->raw,
			'quantity' => $this->quantity,
			'quantityMax' => $this->quantityMax,
			'unit' => $this->unit,
			'dimension' => $this->dimension,
			'name' => $this->name,
			'notes' => $this->notes,
			'parsed' => $this->parsed,
		];
	}
}
