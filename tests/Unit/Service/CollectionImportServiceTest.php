<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Service;

use OCA\Cookbook\Service\CollectionImportService;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CollectionImportServiceTest extends TestCase {
	private CollectionImportService $service;

	protected function setUp(): void {
		parent::setUp();
		$this->service = new CollectionImportService($this->createStub(IL10N::class), $this->createStub(LoggerInterface::class));
	}

	private function parse(string $html, string $url = 'https://blog.example.com/recipes/'): array {
		$document = new \DOMDocument();
		@$document->loadHTML($html);

		return $this->service->extractRecipeLinks($document, $url);
	}

	public function testExtractsRecipeLinksOnly(): void {
		$html = <<<'HTML'
			<html>
			<head>
			<base href="https://blog.example.com/">
			<script type="application/ld+json">
			{"@type":"ItemList","itemListElement":[{"@type":"ListItem","url":"https://blog.example.com/soup/","name":"Soup"}]}
			</script>
			</head>
			<body>
			<a href="/recipes/cake/">Chocolate Cake</a>
			<a href="/category/desserts/">Desserts</a>
			<a href="/about">About</a>
			<a href="https://other.example.org/thing">External</a>
			<a href="/tag/sweet/">Sweet</a>
			</body>
			</html>
			HTML;

		$links = $this->parse($html);
		$urls = array_column($links, 'url');

		$this->assertContains('https://blog.example.com/soup/', $urls);
		$this->assertContains('https://blog.example.com/recipes/cake/', $urls);
		$this->assertNotContains('https://blog.example.com/category/desserts/', $urls);
		$this->assertNotContains('https://blog.example.com/about', $urls);
		$this->assertNotContains('https://other.example.org/thing', $urls);
		$this->assertNotContains('https://blog.example.com/tag/sweet/', $urls);
	}

	public function testTitlesAreFilled(): void {
		$html = '<html><body><a href="/recipes/cake/">Chocolate Cake</a></body></html>';

		$links = $this->parse($html);

		$this->assertSame('Chocolate Cake', $links[0]['title']);
	}

	public function testDeduplicates(): void {
		$html = '<html><body>'
			. '<a href="/recipes/cake/">Cake</a>'
			. '<a href="/recipes/cake/">Cake again</a>'
			. '</body></html>';

		$links = $this->parse($html);

		$this->assertCount(1, $links);
	}

	public function testPrefersArticleCardsOverNavigation(): void {
		$html = <<<'HTML'
			<html><body>
			<nav class="main-menu">
				<a href="/recipes/vegan">Vegan Recipes</a>
				<a href="/recipes/quick-and-easy">Quick and Easy Recipes</a>
			</nav>
			<article class="post-card">
				<a href="/chickpea-curry">Chickpea Curry</a>
			</article>
			<article class="post-card">
				<a href="/bistro-salad">Bistro Salad</a>
			</article>
			</body></html>
			HTML;

		$urls = array_column($this->parse($html), 'url');

		$this->assertContains('https://blog.example.com/chickpea-curry', $urls);
		$this->assertContains('https://blog.example.com/bistro-salad', $urls);
		$this->assertNotContains('https://blog.example.com/recipes/vegan', $urls);
		$this->assertNotContains('https://blog.example.com/recipes/quick-and-easy', $urls);
	}

	public function testCleansRatingPrefixFromTitles(): void {
		$html = '<html><body><article><a href="/chickpea-curry">121 reviews / 5 average Chickpea Curry</a></article></body></html>';

		$links = $this->parse($html);

		$this->assertSame('Chickpea Curry', $links[0]['title']);
	}
}
