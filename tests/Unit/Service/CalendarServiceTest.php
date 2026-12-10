<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\tests\Unit\Service;

use OCA\Cookbook\Helper\UserConfigHelper;
use OCA\Cookbook\Service\CalendarService;
use OCA\Cookbook\Service\MealPlanService;
use OCA\Cookbook\Service\RecipeService;
use OCA\DAV\CalDAV\CalDavBackend;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;
use OCP\Constants;
use PHPUnit\Framework\TestCase;

class CalendarServiceTest extends TestCase {
	/** @var array<string, array<string, mixed>> */
	private array $publishState = [];
	/** @var list<array{uri: string, ics: string}> */
	private array $created = [];
	/** @var list<array{0: int, 1: string, 2: string}> */
	private array $updated = [];
	/** @var list<array{0: int, 1: string}> */
	private array $deleted = [];
	/** @var list<array<string, mixed>> */
	private array $planEntries = [];
	private CalendarService $sut;
	private CalDavBackend $calDavBackend;
	private string $calendarKey = '1';
	private string $oldCalendarKey = '99';

	protected function setUp(): void {
		parent::setUp();

		$this->publishState = [];
		$this->created = [];
		$this->updated = [];
		$this->deleted = [];
		$this->planEntries = [
			['id' => 'entry1', 'date' => '2026-12-14', 'slot' => 'dinner', 'recipeId' => 1, 'name' => 'Chili', 'servings' => 4],
		];

		$calendar = $this->createMock(ICreateFromString::class);
		$calendar->method('getUri')->willReturn('personal');
		$calendar->method('getDisplayName')->willReturn('Personal');
		$calendar->method('getDisplayColor')->willReturn('#00679e');
		$calendar->method('getKey')->willReturnCallback(fn () => $this->calendarKey);
		$calendar->method('getPermissions')->willReturn(Constants::PERMISSION_ALL);
		$calendar->method('createFromString')->willReturnCallback(function (string $uri, string $ics): void {
			$this->created[] = ['uri' => $uri, 'ics' => $ics];
		});

		$oldCalendar = $this->createMock(ICreateFromString::class);
		$oldCalendar->method('getUri')->willReturn('old-calendar');
		$oldCalendar->method('getKey')->willReturnCallback(fn () => $this->oldCalendarKey);
		$oldCalendar->method('getPermissions')->willReturn(Constants::PERMISSION_ALL);
		$oldCalendar->method('createFromString')->willReturnCallback(function (string $uri, string $ics): void {
			$this->created[] = ['uri' => $uri, 'ics' => $ics];
		});

		$manager = $this->createMock(IManager::class);
		$manager->method('getCalendarsForPrincipal')->willReturn([$calendar, $oldCalendar]);

		$userConfig = $this->createMock(UserConfigHelper::class);
		$userConfig->method('getCalendarPublishState')->willReturnCallback(fn () => $this->publishState);
		$userConfig->method('setCalendarPublishState')->willReturnCallback(function (array $state): void {
			$this->publishState = $state;
		});
		$userConfig->method('getMealPlanSlotTimes')->willReturn(UserConfigHelper::DEFAULT_SLOT_TIMES);
		$userConfig->method('getMealPlanSlotDurations')->willReturn(UserConfigHelper::DEFAULT_SLOT_DURATIONS);
		$userConfig->method('getTimezone')->willReturn('UTC');

		$this->calDavBackend = $this->createMock(CalDavBackend::class);
		$this->calDavBackend->expects($this->never())->method('getCalendarByUri');
		$this->calDavBackend->method('getCalendarObject')->willReturn(['id' => 1]);
		$this->calDavBackend->method('deleteCalendarObject')->willReturnCallback(function (int $calendarId, string $objectUri): void {
			$this->deleted[] = [$calendarId, $objectUri];
		});
		$this->calDavBackend->method('updateCalendarObject')->willReturnCallback(function (int $calendarId, string $objectUri, string $ics): void {
			$this->updated[] = [$calendarId, $objectUri, $ics];
		});

		$mealPlan = $this->createMock(MealPlanService::class);
		$mealPlan->method('getEntries')->willReturnCallback(function (?string $start = null, ?string $end = null): array {
			if ($start === null && $end === null) {
				return array_values($this->planEntries);
			}

			return array_values(array_filter($this->planEntries, fn ($entry) => ($start === null || $entry['date'] >= $start) && ($end === null || $entry['date'] <= $end)));
		});

		$recipes = $this->createMock(RecipeService::class);
		$recipes->method('getRecipeById')->willReturn(['name' => 'Chili', 'url' => 'https://example.com/chili']);

		$this->sut = new CalendarService($manager, $userConfig, $this->calDavBackend, $mealPlan, $recipes, 'admin');
	}

	public function testPublishCreatesEvent(): void {
		$result = $this->sut->publish('2026-12-14', '2026-12-20', 'personal');

		$this->assertSame(1, $result['created']);
		$this->assertCount(1, $this->created);
		$this->assertSame('cookbook-entry1.ics', $this->created[0]['uri']);
		$this->assertStringContainsString('SUMMARY:Chili', $this->created[0]['ics']);
		$this->assertStringContainsString('https://example.com/chili', $this->created[0]['ics']);
		$this->assertStringContainsString('DTSTART;TZID=UTC:20261214T173000', $this->created[0]['ics']);
		$this->assertArrayHasKey('entry1', $this->publishState);
		$this->assertNotEmpty($this->publishState['entry1']['uid']);
	}

	public function testRepublishIsIdempotent(): void {
		$this->sut->publish('2026-12-14', '2026-12-20', 'personal');
		$result = $this->sut->publish('2026-12-14', '2026-12-20', 'personal');

		$this->assertSame(0, $result['created']);
		$this->assertSame(1, $result['unchanged']);
		$this->assertCount(1, $this->created, 'no duplicate event was written');
	}

	public function testChangedEntryIsUpdatedInPlace(): void {
		$this->sut->publish('2026-12-14', '2026-12-20', 'personal');
		$uid = $this->publishState['entry1']['uid'];

		$this->planEntries[0]['name'] = 'Chili con carne';
		$result = $this->sut->publish('2026-12-14', '2026-12-20', 'personal');

		$this->assertSame(1, $result['updated']);
		$this->assertCount(1, $this->created, 'the event is not created twice');
		$this->assertCount(1, $this->updated);
		$this->assertSame('cookbook-entry1.ics', $this->updated[0][1]);
		$this->assertSame($uid, $this->publishState['entry1']['uid'], 'UID stays stable');
		$this->assertStringContainsString('SUMMARY:Chili con carne', $this->updated[0][2]);
	}

	public function testRemovedEntryIsDeleted(): void {
		$this->sut->publish('2026-12-14', '2026-12-20', 'personal');

		$this->planEntries = [];
		$result = $this->sut->publish('2026-12-14', '2026-12-20', 'personal');

		$this->assertSame(1, $result['deleted']);
		$this->assertSame([[1, 'cookbook-entry1.ics']], $this->deleted);
		$this->assertArrayNotHasKey('entry1', $this->publishState);
	}

	public function testSwitchingCalendarMovesTheEvent(): void {
		$this->publishState = [
			'entry1' => [
				'calendarUri' => 'old-calendar',
				'objectUri' => 'cookbook-entry1.ics',
				'uid' => 'old-uid',
				'hash' => 'old-hash',
			],
		];

		$result = $this->sut->publish('2026-12-14', '2026-12-20', 'personal');

		$this->assertSame(1, $result['deleted']);
		$this->assertSame(1, $result['created']);
		$this->assertSame([[99, 'cookbook-entry1.ics']], $this->deleted);
		$this->assertSame('personal', $this->publishState['entry1']['calendarUri']);
	}

	/**
	 * A calendar shared with the user has the id of the *owner's* calendar as
	 * its key. Updates and deletes must use that key, not a lookup by the
	 * current user's principal (which would return null for shared calendars).
	 */
	public function testSharedCalendarUsesCalendarKeyForUpdateAndDelete(): void {
		$this->calendarKey = '42';

		$this->sut->publish('2026-12-14', '2026-12-20', 'personal');
		$this->assertSame('42', $this->publishState['entry1']['calendarId']);

		$this->planEntries[0]['name'] = 'Chili shared';
		$updated = $this->sut->publish('2026-12-14', '2026-12-20', 'personal');

		$this->assertSame(1, $updated['updated']);
		$this->assertSame(42, $this->updated[0][0], 'update goes to the backing calendar id');

		$this->planEntries = [];
		$deleted = $this->sut->publish('2026-12-14', '2026-12-20', 'personal');

		$this->assertSame(1, $deleted['deleted']);
		$this->assertSame(42, $this->deleted[0][0], 'delete goes to the backing calendar id');
	}
}
