<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\Cookbook\Helper\UserConfigHelper;
use OCA\DAV\CalDAV\CalDavBackend;
use OCP\Calendar\ICalendar;
use OCP\Calendar\ICalendarIsWritable;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;
use OCP\Constants;

/**
 * Publishes the meal plan as events into one of the user's calendars.
 *
 * Calendars are discovered and events are written through the public
 * OCP\Calendar API. Nextcloud's public API has no method to delete a single
 * event, so deletion of events whose plan entry disappeared is done via the
 * server side DAV backend (never through CalDAV HTTP requests).
 */
class CalendarService {
	private const PRODID = '-//pixlflip//Cookbook Meal Plan//EN';

	private IManager $calendarManager;
	private UserConfigHelper $userConfig;
	private CalDavBackend $calDavBackend;
	private MealPlanService $mealPlan;
	private RecipeService $recipes;
	private string $userId;

	public function __construct(
		IManager $calendarManager,
		UserConfigHelper $userConfig,
		CalDavBackend $calDavBackend,
		MealPlanService $mealPlan,
		RecipeService $recipes,
		string $userId,
	) {
		$this->calendarManager = $calendarManager;
		$this->userConfig = $userConfig;
		$this->calDavBackend = $calDavBackend;
		$this->mealPlan = $mealPlan;
		$this->recipes = $recipes;
		$this->userId = $userId;
	}

	/**
	 * All calendars the current user can write to.
	 *
	 * @return list<array{uri: string, name: string, color: ?string, key: string}>
	 */
	public function getWritableCalendars(): array {
		$result = [];

		foreach ($this->calendarManager->getCalendarsForPrincipal($this->getPrincipalUri()) as $calendar) {
			if (!$calendar instanceof ICreateFromString) {
				continue;
			}

			if (!$this->isWritable($calendar)) {
				continue;
			}

			$result[] = [
				'uri' => $calendar->getUri(),
				'name' => $calendar->getDisplayName() ?? $calendar->getUri(),
				'color' => $calendar->getDisplayColor(),
				'key' => $calendar->getKey(),
			];
		}

		return $result;
	}

	/**
	 * The calendar the user published to last (empty if none).
	 */
	public function getLastCalendar(): string {
		return $this->userConfig->getLastCalendar();
	}

	private function isWritable(ICalendar $calendar): bool {
		if ($calendar instanceof ICalendarIsWritable) {
			return $calendar->isWritable();
		}

		return ($calendar->getPermissions() & Constants::PERMISSION_CREATE) !== 0;
	}

	/**
	 * @return array<string, mixed> publish summary
	 */
	public function publish(string $start, string $end, string $calendarUri): array {
		$calendar = $this->findCalendar($calendarUri);
		if ($calendar === null) {
			throw new InvalidArgumentException('The selected calendar is not writable');
		}

		// getKey() is the id of the backing calendar (also for calendars shared
		// with this user), see OCA\DAV\CalDAV\CalendarImpl::getKey().
		$calendarId = (int)$calendar->getKey();

		$entries = $this->mealPlan->getEntries($start, $end);
		$state = $this->userConfig->getCalendarPublishState();
		$slotTimes = $this->userConfig->getMealPlanSlotTimes();
		$slotDurations = $this->userConfig->getMealPlanSlotDurations();
		$timezone = new DateTimeZone($this->userConfig->getTimezone());

		$summary = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'deleted' => 0, 'errors' => []];

		foreach ($entries as $entry) {
			$entryId = (string)$entry['id'];
			$existing = $state[$entryId] ?? null;

			if ($existing !== null && $existing['calendarUri'] !== $calendarUri) {
				// The user publishes to another calendar now: remove the old event first.
				$this->deleteEvent($existing);
				$summary['deleted']++;
				$existing = null;
			}

			$uid = $existing['uid'] ?? $this->generateUid($entryId);
			$objectUri = $existing['objectUri'] ?? $this->objectUriFor($entryId);
			$event = $this->buildEvent($entry, $uid, $slotTimes, $slotDurations, $timezone);

			$hash = sha1(implode('|', [$calendarUri, $event['summary'], $event['description'], $event['dtstart'], $event['dtend']]));

			if ($existing !== null && ($existing['hash'] ?? null) === $hash) {
				$summary['unchanged']++;
				continue;
			}

			try {
				$objectExists = $existing !== null
					&& $this->calDavBackend->getCalendarObject($calendarId, $objectUri) !== null;

				if ($objectExists) {
					// OCP has no update method either. Keep the UID and object URI
					// stable and overwrite the existing calendar object.
					$this->calDavBackend->updateCalendarObject($calendarId, $objectUri, $event['ics']);
				} else {
					$calendar->createFromString($objectUri, $event['ics']);
				}
			} catch (\Throwable $e) {
				$summary['errors'][] = $entryId . ': ' . $e->getMessage();
				continue;
			}

			$state[$entryId] = [
				'calendarUri' => $calendarUri,
				'calendarId' => (string)$calendarId,
				'objectUri' => $objectUri,
				'uid' => $uid,
				'hash' => $hash,
				'summary' => $event['summary'],
				'dtstart' => $event['dtstart'],
				'updatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
			];

			if ($existing === null) {
				$summary['created']++;
			} else {
				$summary['updated']++;
			}
		}

		// Delete events of entries that no longer exist in the plan at all.
		$allEntryIds = array_map(fn ($entry) => (string)$entry['id'], $this->mealPlan->getEntries());
		foreach ($state as $entryId => $meta) {
			if (in_array($entryId, $allEntryIds, true)) {
				continue;
			}

			try {
				$this->deleteEvent($meta);
				$summary['deleted']++;
			} catch (\Throwable $e) {
				$summary['errors'][] = $entryId . ': ' . $e->getMessage();
				continue;
			}

			unset($state[$entryId]);
		}

		$this->userConfig->setCalendarPublishState($state);
		$this->userConfig->setLastCalendar($calendarUri);

		return $summary;
	}

	private function findCalendar(string $calendarUri): ?ICreateFromString {
		foreach ($this->calendarManager->getCalendarsForPrincipal($this->getPrincipalUri()) as $calendar) {
			if ($calendar instanceof ICreateFromString && $calendar->getUri() === $calendarUri && $this->isWritable($calendar)) {
				return $calendar;
			}
		}

		return null;
	}

	private function getCalendarId(string $calendarUri): ?int {
		$calendar = $this->findCalendar($calendarUri);
		if ($calendar === null) {
			return null;
		}

		return (int)$calendar->getKey();
	}

	/**
	 * @param array<string, mixed> $meta
	 */
	private function deleteEvent(array $meta): void {
		// Only delete from calendars that are confirmed writable for this user.
		$calendarId = $this->getCalendarId((string)$meta['calendarUri']);
		if ($calendarId === null) {
			return;
		}

		$objectUri = (string)$meta['objectUri'];

		if ($this->calDavBackend->getCalendarObject($calendarId, $objectUri) === null) {
			return;
		}

		$this->calDavBackend->deleteCalendarObject($calendarId, $objectUri);
	}

	/**
	 * @param array<string, mixed> $entry
	 * @param array<string, string> $slotTimes
	 * @param array<string, int> $slotDurations
	 * @return array{ics: string, summary: string, description: string, dtstart: string, dtend: string}
	 */
	private function buildEvent(array $entry, string $uid, array $slotTimes, array $slotDurations, DateTimeZone $timezone): array {
		$slot = (string)($entry['slot'] ?? MealPlanService::DEFAULT_SLOT);
		$time = $slotTimes[$slot] ?? '17:30';
		$duration = (int)($slotDurations[$slot] ?? 60);

		$start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $entry['date'] . ' ' . $time, $timezone);
		if ($start === false) {
			$start = new DateTimeImmutable($entry['date'] . ' 17:30', $timezone);
		}
		$end = $start->modify('+' . $duration . ' minutes');

		$summary = (string)($entry['name'] ?? 'Meal');
		$descriptionParts = [];
		$recipeUrl = $this->getRecipeUrl($entry);
		if ($recipeUrl !== null) {
			$descriptionParts[] = 'Recipe: ' . $recipeUrl;
		}
		if (!empty($entry['servings'])) {
			$descriptionParts[] = 'Servings: ' . $entry['servings'];
		}
		$descriptionParts[] = 'Planned with Cookbook: ' . $entry['date'] . ' (' . $slot . ')';
		$description = implode("\n", $descriptionParts);

		$dtstart = $start->format('Ymd\THis');
		$dtend = $end->format('Ymd\THis');
		$tzid = $timezone->getName();
		$stamp = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Ymd\THis\Z');

		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:' . self::PRODID,
			'CALSCALE:GREGORIAN',
			'BEGIN:VEVENT',
			'UID:' . $uid,
			'DTSTAMP:' . $stamp,
			'DTSTART;TZID=' . $tzid . ':' . $dtstart,
			'DTEND;TZID=' . $tzid . ':' . $dtend,
			'SUMMARY:' . $this->escape($summary),
			'DESCRIPTION:' . $this->escape($description),
			'STATUS:CONFIRMED',
			'END:VEVENT',
			'END:VCALENDAR',
		];

		$ics = implode('', array_map(fn ($line) => $this->fold($line) . "\r\n", $lines));

		return [
			'ics' => $ics,
			'summary' => $summary,
			'description' => $description,
			'dtstart' => $dtstart,
			'dtend' => $dtend,
		];
	}

	/**
	 * @param array<string, mixed> $entry
	 */
	private function getRecipeUrl(array $entry): ?string {
		$recipeId = $entry['recipeId'] ?? null;
		if ($recipeId === null) {
			return null;
		}

		try {
			$recipe = $this->recipes->getRecipeById((int)$recipeId);
		} catch (\Throwable) {
			return null;
		}

		$url = $recipe['url'] ?? null;

		return is_string($url) && $url !== '' ? $url : null;
	}

	private function getPrincipalUri(): string {
		return 'principals/users/' . $this->userId;
	}

	private function generateUid(string $entryId): string {
		return 'cookbook-' . $entryId . '-' . bin2hex(random_bytes(4)) . '@cookbook.local';
	}

	private function objectUriFor(string $entryId): string {
		return 'cookbook-' . preg_replace('/[^A-Za-z0-9_-]/', '', $entryId) . '.ics';
	}

	private function escape(string $text): string {
		$text = str_replace('\\', '\\\\', $text);
		$text = str_replace(["\r\n", "\r", "\n"], '\\n', $text);
		$text = str_replace([';', ','], ['\\;', '\\,'], $text);

		return $text;
	}

	private function fold(string $line): string {
		$result = '';
		$first = true;

		while (strlen($line) > ($first ? 75 : 74)) {
			$length = $first ? 75 : 74;
			$chunk = mb_strcut($line, 0, $length, 'UTF-8');
			if ($chunk === '') {
				break;
			}
			$result .= $chunk . "\r\n ";
			$line = substr($line, strlen($chunk));
			$first = false;
		}

		return $result . $line;
	}
}
