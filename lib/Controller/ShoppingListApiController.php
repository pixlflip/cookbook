<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Controller;

use OCA\Cookbook\Exception\InvalidIdException;
use OCA\Cookbook\Helper\Ingredient\AisleClassifier;
use OCA\Cookbook\Helper\RestParameterParser;
use OCA\Cookbook\Service\ShoppingListService;
use OCP\AppFramework\ApiController;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

class ShoppingListApiController extends ApiController {
	private ShoppingListService $service;
	private RestParameterParser $parser;

	public function __construct(
		string $AppName,
		IRequest $request,
		ShoppingListService $service,
		RestParameterParser $parser,
	) {
		parent::__construct($AppName, $request);

		$this->service = $service;
		$this->parser = $parser;
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): JSONResponse {
		return new JSONResponse($this->service->listLists(), Http::STATUS_OK);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function aisles(): JSONResponse {
		return new JSONResponse([
			'aisles' => AisleClassifier::AISLES,
			'overrides' => $this->service->getAisleOverrides(),
		], Http::STATUS_OK);
	}

	#[NoAdminRequired]
	public function generate(): JSONResponse {
		try {
			$data = $this->parser->getParameters();
			$start = (string)($data['start'] ?? '');
			$end = (string)($data['end'] ?? '');
			$name = isset($data['name']) ? (string)$data['name'] : null;

			return new JSONResponse($this->service->generateList($start, $end, $name), Http::STATUS_CREATED);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function create(): JSONResponse {
		try {
			$data = $this->parser->getParameters();

			return new JSONResponse(
				$this->service->createList((string)($data['name'] ?? ''), is_array($data['items'] ?? null) ? $data['items'] : []),
				Http::STATUS_CREATED
			);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(string $id): JSONResponse {
		try {
			return new JSONResponse($this->service->getList($id), Http::STATUS_OK);
		} catch (InvalidIdException $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	public function update(string $id): JSONResponse {
		try {
			$data = $this->parser->getParameters();

			return new JSONResponse($this->service->renameList($id, (string)($data['name'] ?? '')), Http::STATUS_OK);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function destroy(string $id): JSONResponse {
		try {
			$this->service->deleteList($id);

			return new JSONResponse(['msg' => 'Deleted'], Http::STATUS_OK);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function addItem(string $id): JSONResponse {
		try {
			$data = $this->parser->getParameters();
			$aisle = isset($data['aisle']) && $data['aisle'] !== '' ? (string)$data['aisle'] : null;

			return new JSONResponse($this->service->addItem($id, (string)($data['text'] ?? ''), $aisle), Http::STATUS_CREATED);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function updateItem(string $id, string $itemId): JSONResponse {
		try {
			return new JSONResponse($this->service->updateItem($id, $itemId, $this->parser->getParameters()), Http::STATUS_OK);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function deleteItem(string $id, string $itemId): JSONResponse {
		try {
			$this->service->deleteItem($id, $itemId);

			return new JSONResponse(['msg' => 'Deleted'], Http::STATUS_OK);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function moveItem(string $id, string $itemId): JSONResponse {
		try {
			$data = $this->parser->getParameters();

			return new JSONResponse($this->service->moveItemToAisle($id, $itemId, (string)($data['aisle'] ?? '')), Http::STATUS_OK);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function export(string $id): Response {
		try {
			return new DataDisplayResponse(
				$this->service->exportAsText($id),
				Http::STATUS_OK,
				['Content-Type' => 'text/plain; charset=utf-8']
			);
		} catch (InvalidIdException $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			return new JSONResponse(['msg' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}
}
