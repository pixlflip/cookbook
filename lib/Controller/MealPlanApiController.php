<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Controller;

use OCA\Cookbook\Helper\RestParameterParser;
use OCA\Cookbook\Helper\UserConfigHelper;
use OCA\Cookbook\Service\MealPlanService;
use OCP\AppFramework\ApiController;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

class MealPlanApiController extends ApiController {
	private MealPlanService $service;
	private RestParameterParser $parser;
	private UserConfigHelper $userConfig;

	public function __construct(
		string $AppName,
		IRequest $request,
		MealPlanService $service,
		RestParameterParser $parser,
		UserConfigHelper $userConfig,
	) {
		parent::__construct($AppName, $request);

		$this->service = $service;
		$this->parser = $parser;
		$this->userConfig = $userConfig;
	}

	/**
	 * List meal plan entries, optionally limited to a date range.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): JSONResponse {
		$start = $this->request->getParam('start');
		$end = $this->request->getParam('end');

		return new JSONResponse(
			$this->service->getEntries($start !== null && $start !== '' ? (string)$start : null, $end !== null && $end !== '' ? (string)$end : null),
			Http::STATUS_OK
		);
	}

	#[NoAdminRequired]
	public function create(): JSONResponse {
		try {
			$entry = $this->service->addEntry($this->parser->getParameters());

			return new JSONResponse($entry, Http::STATUS_CREATED);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function update(string $id): JSONResponse {
		try {
			$entry = $this->service->updateEntry($id, $this->parser->getParameters());

			return new JSONResponse($entry, Http::STATUS_OK);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function destroy(string $id): JSONResponse {
		try {
			$this->service->deleteEntry($id);

			return new JSONResponse(['msg' => 'Deleted'], Http::STATUS_OK);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function settings(): JSONResponse {
		return new JSONResponse([
			'slotTimes' => $this->userConfig->getMealPlanSlotTimes(),
			'slotDurations' => $this->userConfig->getMealPlanSlotDurations(),
			'slots' => MealPlanService::SLOTS,
			'defaultSlot' => MealPlanService::DEFAULT_SLOT,
		], Http::STATUS_OK);
	}

	#[NoAdminRequired]
	public function updateSettings(): JSONResponse {
		try {
			$data = $this->parser->getParameters();

			if (isset($data['slotTimes']) && is_array($data['slotTimes'])) {
				$this->userConfig->setMealPlanSlotTimes($data['slotTimes']);
			}
			if (isset($data['slotDurations']) && is_array($data['slotDurations'])) {
				$this->userConfig->setMealPlanSlotDurations($data['slotDurations']);
			}

			return new JSONResponse([
				'slotTimes' => $this->userConfig->getMealPlanSlotTimes(),
				'slotDurations' => $this->userConfig->getMealPlanSlotDurations(),
			], Http::STATUS_OK);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}
}
