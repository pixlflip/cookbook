<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Service\Import;

use OCA\Cookbook\Exception\ImportException;
use OCA\Cookbook\Service\Import\ZipHelper;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

class ZipHelperTest extends TestCase {
	private string $file;

	protected function setUp(): void {
		parent::setUp();
		$this->file = tempnam(sys_get_temp_dir(), 'zip') . '.zip';
	}

	protected function tearDown(): void {
		if (is_file($this->file)) {
			unlink($this->file);
		}
		parent::tearDown();
	}

	private function buildZip(array $entries): void {
		$zip = new \ZipArchive();
		$this->assertTrue($zip->open($this->file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
		foreach ($entries as $name => $content) {
			$zip->addFromString($name, $content);
		}
		$zip->close();
	}

	public function testIsZip(): void {
		$this->buildZip(['a.json' => '{}']);
		$this->assertTrue(ZipHelper::isZip($this->file));

		$plain = tempnam(sys_get_temp_dir(), 'plain');
		file_put_contents($plain, 'not a zip');
		$this->assertFalse(ZipHelper::isZip($plain));
		unlink($plain);
	}

	public function testRejectsPathTraversalEntry(): void {
		$this->buildZip(['../evil.json' => '{}']);

		$l = $this->createStub(IL10N::class);
		$zip = ZipHelper::open($this->file, $l);

		try {
			$this->expectException(ImportException::class);
			foreach (ZipHelper::entries($zip, $l) as $entry) {
				// Should throw before yielding anything
			}
		} finally {
			$zip->close();
		}
	}

	public function testReadsEntries(): void {
		$this->buildZip(['a.json' => '{"x":1}', 'dir/b.json' => '{"y":2}']);

		$l = $this->createStub(IL10N::class);
		$zip = ZipHelper::open($this->file, $l);
		$total = 0;
		$contents = [];

		try {
			foreach (ZipHelper::entries($zip, $l) as $index => $name) {
				$contents[$name] = ZipHelper::readEntry($zip, $index, $total, $l);
			}
		} finally {
			$zip->close();
		}

		$this->assertSame(['a.json' => '{"x":1}', 'dir/b.json' => '{"y":2}'], $contents);
		$this->assertSame(14, $total);
	}
}
