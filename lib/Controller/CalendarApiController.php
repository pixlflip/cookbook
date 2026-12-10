<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Controller;

use OCA\Cookbook\Helper\RestParameterParser;
use OCA\Cookbook\Service\CalendarService;
use OCP\AppFramework\ApiController;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

class CalendarApiController extends ApiController {
	private CalendarService $service;
	private RestParameterParser $parser;

	public function __construct(
		string $AppName,
		IRequest $request,
		CalendarService $service,
		RestParameterParser $parser,
	) {
		parent::__construct($AppName, $request);

		$this->service = $service;
		$this->parser = $parser;
	}

	/**
	 * List the calendars the user can write to.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): JSONResponse {
		try {
			return new JSONResponse([
				'calendars' => $this->service->getWritableCalendars(),
				'lastCalendar' => $this->service->getLastCalendar(),
			], Http::STATUS_OK);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Publish (or re-publish) the meal plan of a date range.
	 */
	#[NoAdminRequired]
	public function publish(): JSONResponse {
		try {
			$data = $this->parser->getParameters();

			$result = $this->service->publish(
				(string)($data['start'] ?? ''),
				(string)($data['end'] ?? ''),
				(string)($data['calendarUri'] ?? '')
			);

			return new JSONResponse($result, Http::STATUS_OK);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}
}
