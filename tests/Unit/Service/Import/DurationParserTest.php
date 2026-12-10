<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Service\Import;

use OCA\Cookbook\Service\Import\DurationParser;
use PHPUnit\Framework\TestCase;

class DurationParserTest extends TestCase {
	public static function provider(): array {
		return [
			'null' => [null, null],
			'empty' => ['', null],
			'iso passthrough' => ['PT1H30M', 'PT1H30M'],
			'plain minutes int' => [45, 'PT0H45M'],
			'plain minutes string' => ['45', 'PT0H45M'],
			'minutes words' => ['45 minutes', 'PT0H45M'],
			'hours and minutes' => ['1 hr 30 mins', 'PT1H30M'],
			'colon format' => ['1:30', 'PT1H30M'],
			'colon with seconds' => ['1:30:15', 'PT1H30M15S'],
			'unparsable' => ['sometime', null],
		];
	}

	/**
	 * @dataProvider provider
	 */
	public function testToIso($input, ?string $expected): void {
		$this->assertSame($expected, DurationParser::toIso($input));
	}
}
