<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Controller\Implementation;

use Exception;
use OCA\Cookbook\Exception\ImportException;
use OCA\Cookbook\Exception\InvalidJSONFileException;
use OCA\Cookbook\Exception\NoRecipeNameGivenException;
use OCA\Cookbook\Exception\RecipeExistsException;
use OCA\Cookbook\Helper\AcceptHeaderParsingHelper;
use OCA\Cookbook\Helper\Filter\Output\RecipeJSONOutputFilter;
use OCA\Cookbook\Helper\Filter\Output\RecipeStubFilter;
use OCA\Cookbook\Helper\RestParameterParser;
use OCA\Cookbook\Helper\UrlRedactionHelper;
use OCA\Cookbook\Service\DbCacheService;
use OCA\Cookbook\Service\CollectionImportService;
use OCA\Cookbook\Service\HtmlDownloadService;
use OCA\Cookbook\Service\Import\ImportService;
use OCA\Cookbook\Service\RecipeService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

class RecipeImplementation {
	/** @var RecipeService */
	private $service;
	/** @var DbCacheService */
	private $dbCacheService;
	/** @var IURLGenerator */
	private $urlGenerator;
	/** @var RestParameterParser */
	private $restParser;
	/** @var RecipeJSONOutputFilter */
	private $outputFilter;
	/** @var RecipeStubFilter */
	private $stubFilter;
	/** @var AcceptHeaderParsingHelper */
	private $acceptHeaderParser;
	/** @var IRequest */
	private $request;
	/** @var IL10N */
	private $l;
	/** @var LoggerInterface */
	private $logger;

	public function __construct(
		IRequest $request,
		RecipeService $recipeService,
		DbCacheService $dbCacheService,
		IURLGenerator $iURLGenerator,
		RestParameterParser $restParameterParser,
		RecipeJSONOutputFilter $recipeJSONOutputFilter,
		RecipeStubFilter $stubFilter,
		AcceptHeaderParsingHelper $acceptHeaderParsingHelper,
		IL10N $iL10N,
		LoggerInterface $logger,
		private string $userId,
		private UrlRedactionHelper $urlRedactionHelper,
		private CollectionImportService $collectionImportService,
		private HtmlDownloadService $htmlDownloadService,
		private ImportService $importService,
	) {
		$this->request = $request;
		$this->service = $recipeService;
		$this->dbCacheService = $dbCacheService;
		$this->urlGenerator = $iURLGenerator;
		$this->restParser = $restParameterParser;
		$this->outputFilter = $recipeJSONOutputFilter;
		$this->stubFilter = $stubFilter;
		$this->acceptHeaderParser = $acceptHeaderParsingHelper;
		$this->l = $iL10N;
		$this->logger = $logger;
	}

	/**
	 * List all recipes as stubs
	 */
	public function index() {
		$this->dbCacheService->triggerCheck();

		if (empty($_GET['keywords'])) {
			$recipes = $this->service->getAllRecipesInSearchIndex();
		} else {
			$recipes = $this->service->findRecipesInSearchIndex(isset($_GET['keywords']) ? $_GET['keywords'] : '');
		}

		foreach ($recipes as $i => $recipe) {
			$recipes[$i]['imageUrl'] = $this->urlGenerator->linkToRoute('cookbook.recipe.image', ['id' => $recipe['recipe_id'], 'size' => 'thumb', 't' => $this->service->getRecipeFolderEtag($recipe['recipe_id'])]);
			$recipes[$i]['imagePlaceholderUrl'] = $this->urlGenerator->linkToRoute('cookbook.recipe.image', ['id' => $recipe['recipe_id'], 'size' => 'thumb16', 't' => $this->service->getRecipeFolderEtag($recipe['recipe_id'])]);

			$recipes[$i] = $this->stubFilter->apply($recipes[$i]);
		}

		return new JSONResponse($recipes, Http::STATUS_OK);
	}

	/**
	 * Fetch a single recipe
	 *
	 * @param int $id
	 * @return JSONResponse
	 */
	public function show($id) {
		$this->dbCacheService->triggerCheck();

		$json = $this->service->getRecipeById($id);

		if ($json === null) {
			return new JSONResponse(['msg' => $this->l->t('Recipe not found.')], Http::STATUS_NOT_FOUND);
		}

		$json['printImage'] = $this->service->getPrintImage();
		$json['imageUrl'] = $this->urlGenerator->linkToRoute('cookbook.recipe.image', ['id' => $json['id'], 'size' => 'full', 't' => $this->service->getRecipeFolderEtag($json['id'])]);

		$json = $this->outputFilter->filter($json);

		return new JSONResponse($json, Http::STATUS_OK);
	}

	/**
	 * Update an existing recipe.
	 *
	 * @param $id The id of the recipe in question
	 * @return JSONResponse
	 * @todo Parameter id is never used. Fix that
	 */
	public function update($id) {
		$this->dbCacheService->triggerCheck();

		$recipeData = $this->restParser->getParameters();
		try {
			$file = $this->service->addRecipe($recipeData);
		} catch (RecipeExistsException $ex) {
			return new JSONResponse(['msg' => $ex->getMessage()], Http::STATUS_CONFLICT);
		} catch (NoRecipeNameGivenException $ex) {
			return new JSONResponse(['msg' => $ex->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		try {
			$this->dbCacheService->addRecipe($file);
		} catch (InvalidJSONFileException $ex) {

			try {
				$this->service->deleteRecipe($file->getParent()->getId());
			} catch (Exception $deleteEx) {
				$this->logger->warning('Cannot remove file after failed parsing: {ex}', ['ex' => $deleteEx]);
			}

			return new JSONResponse(['msg' => $ex->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse($file->getParent()->getId(), Http::STATUS_OK);
	}

	/**
	 * Create a new recipe.
	 *
	 * @return JSONResponse
	 */
	public function create() {
		$this->dbCacheService->triggerCheck();

		$recipeData = $this->restParser->getParameters();
		try {
			$file = $this->service->addRecipe($recipeData);
		} catch (RecipeExistsException $ex) {
			return new JSONResponse(['msg' => $ex->getMessage()], Http::STATUS_CONFLICT);
		} catch (NoRecipeNameGivenException $ex) {
			return new JSONResponse(['msg' => $ex->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		try {
			$this->dbCacheService->addRecipe($file);
		} catch (InvalidJSONFileException $ex) {

			try {
				$this->service->deleteRecipe($file->getParent()->getId());
			} catch (Exception $deleteEx) {
				$this->logger->warning('Cannot remove file after failed parsing: {ex}', ['ex' => $deleteEx]);
			}

			return new JSONResponse(['msg' => $ex->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse($file->getParent()->getId(), Http::STATUS_OK);
	}

	/**
	 * Remove a recipe
	 *
	 * @param int $id The ifd of the recipe in question
	 * @return JSONResponse
	 */
	public function destroy($id) {
		$this->dbCacheService->triggerCheck();

		try {
			$this->service->deleteRecipe($id);
			return new JSONResponse('Recipe ' . $id . ' deleted successfully', Http::STATUS_OK);
		} catch (\Exception $e) {
			$this->logger->error('Failed to delete recipe {id}: {reason}', ['id' => $id, 'reason' => $e->getMessage(), 'exception' => $e]);
			return new JSONResponse(['msg' => $this->l->t('An unexpected error occurred.')], Http::STATUS_BAD_REQUEST);
		}
	}

	/**
	 * Get the image associated with a recipe
	 *
	 * @param $id The id of the recipe
	 * @return JSONResponse|FileDisplayResponse|DataDisplayResponse
	 */
	public function image($id) {
		$this->dbCacheService->triggerCheck();

		$acceptHeader = $this->request->getHeader('Accept');
		$acceptedExtensions = $this->acceptHeaderParser->parseHeader($acceptHeader);

		// Image URLs handed out by the API carry the recipe folder's ETag as `t`,
		// so a changed image always gets a new URL. Versioned URLs can therefore
		// be cached by the browser for a long time; unversioned ones only briefly.
		// `private` because the images sit behind the user's login.
		$cacheControl = empty($_GET['t'])
			? 'private, max-age=300'
			: 'private, max-age=31536000, immutable';

		try {
			$file = $this->service->getRecipeImageFileByFolderId($id, $_GET['size'] ?? 'full');

			return new FileDisplayResponse($file, Http::STATUS_OK, ['Content-Type' => 'image/jpeg', 'Cache-Control' => $cacheControl]);
		} catch (\Exception $e) {
			if (array_search('svg', $acceptedExtensions, true) === false) {
				// We may not serve a SVG image. Tell the client about the missing image.
				$json = [
					'msg' => $this->l->t('No image with the matching MIME type was found on the server.'),
				];

				return new JSONResponse($json, Http::STATUS_NOT_ACCEPTABLE);
			} else {
				// The client accepts the SVG file. Send it.
				$file = file_get_contents(dirname(__FILE__) . '/../../../img/recipe.svg');

				return new DataDisplayResponse($file, Http::STATUS_OK, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => $cacheControl]);
			}
		}
	}

	/**
	 * @todo Move this code into a dedicated class and service
	 */
	private function isDownloadUrlValid(string $url): bool {
		$urlValid = filter_var($url, FILTER_VALIDATE_URL);
		if ($urlValid === false) {
			$this->logger->info('Download URL is not a valid URL.');
			return false;
		}

		$parsedUrl = parse_url($url);

		$scheme = $parsedUrl['scheme'] ?? '';
		$allowedSchemes = ['http', 'https'];
		if (!in_array($scheme, $allowedSchemes, true)) {
			$this->logger->info('Download URL uses invalid scheme: {scheme}', ['scheme' => $scheme]);
			return false;
		}

		$host = $parsedUrl['host'] ?? '';
		if (empty($host)) {
			$this->logger->info('Download URL does not have a valid host.');
			return false;
		}

		if ($host === 'localhost') {
			$this->logger->info('Download URL host is localhost, which is not allowed.');
			return false;
		}

		if (filter_var($host, FILTER_VALIDATE_IP)) {
			$this->logger->info('Download URL host is an IP address, which is not allowed: {host}', ['host' => $host]);
			return false;
		}

		return true;
	}

	/**
	 * Trigger the import of a recipe.
	 *
	 * The URL is extracted from the request directly.
	 */
	public function import() {
		$this->dbCacheService->triggerCheck();

		$data = $this->restParser->getParameters();

		if (!isset($data['url'])) {
			return new JSONResponse(['msg' => 'Field "url" is required'], Http::STATUS_BAD_REQUEST);
		}

		if (!is_string($data['url'])) {
			return new JSONResponse(['msg' => 'Field "url" must be a string'], Http::STATUS_BAD_REQUEST);
		}

		$result = $this->importOne($data['url']);

		if ($result['status'] === 'imported') {
			return new JSONResponse($result['recipe'], Http::STATUS_OK);
		}

		return new JSONResponse(
			array_filter([
				'msg' => $result['msg'] ?? null,
				'step' => $result['step'] ?? null,
			], fn ($x) => $x !== null),
			$result['code'] ?? Http::STATUS_BAD_REQUEST
		);
	}

	/**
	 * Import several URLs one after another.
	 *
	 * A failing URL is reported but never aborts the batch.
	 */
	public function importBulk() {
		$this->dbCacheService->triggerCheck();

		$data = $this->restParser->getParameters();
		$urls = $data['urls'] ?? null;

		if (!is_array($urls)) {
			return new JSONResponse(['msg' => 'Field "urls" must be an array'], Http::STATUS_BAD_REQUEST);
		}

		$maxUrls = 100;
		if (count($urls) > $maxUrls) {
			return new JSONResponse(['msg' => $this->l->t('At most %d URLs can be imported at once.', [$maxUrls])], Http::STATUS_BAD_REQUEST);
		}

		$results = [];
		foreach ($urls as $url) {
			if (!is_string($url) || trim($url) === '') {
				$results[] = [
					'url' => is_string($url) ? $url : '',
					'status' => 'failed',
					'msg' => $this->l->t('Invalid URL.'),
				];
				continue;
			}

			$trimmed = trim($url);
			$result = $this->importOne($trimmed);

			$entry = ['url' => $trimmed, 'status' => $result['status']];
			if ($result['status'] === 'imported') {
				$entry['recipe'] = $result['recipe'];
			} else {
				$entry['msg'] = $result['msg'] ?? '';
				if (isset($result['step'])) {
					$entry['step'] = $result['step'];
				}
			}

			$results[] = $entry;
		}

		return new JSONResponse(['results' => $results]);
	}

	/**
	 * Import a single URL and return a structured result.
	 *
	 * @return array{status: string, recipe?: array, msg?: string, step?: string, code?: int}
	 */
	private function importOne(string $url): array {
		$url = str_replace(' ', '%20', trim($url));
		$redactedUrl = $this->urlRedactionHelper->redact($url);

		if (!$this->isDownloadUrlValid($url)) {
			$this->logger->warning('Attempt to download recipe by user {user} from invalid URL: {url}', ['url' => $redactedUrl, 'user' => $this->userId]);

			return ['status' => 'failed', 'msg' => $this->l->t('The provided URL is not allowed.'), 'code' => Http::STATUS_BAD_REQUEST];
		}

		$this->logger->info('Starting recipe import from {url}', ['url' => $redactedUrl]);

		// Import error traces must not carry the URL (credentials, tokens) or content derived from it
		ini_set('zend.exception_ignore_args', '1');

		try {
			$recipe_file = $this->service->downloadRecipe($url);
			$recipe_json = $this->service->parseRecipeFile($recipe_file);
		} catch (RecipeExistsException $ex) {
			return ['status' => 'duplicate', 'msg' => $ex->getMessage(), 'code' => Http::STATUS_CONFLICT];
		} catch (ImportException $e) {
			$this->logger->warning('Import of {url} failed at step "{step}": {reason}', [
				'url' => $redactedUrl, 'step' => $e->getStep(), 'reason' => $e->getMessage(), 'exception' => $e,
			]);

			return ['status' => 'failed', 'msg' => $e->getMessage(), 'step' => $e->getStep(), 'code' => Http::STATUS_BAD_REQUEST];
		} catch (\Exception $e) {
			$this->logger->error('Unexpected error during import of {url}: {reason}', [
				'url' => $redactedUrl, 'reason' => $e->getMessage(), 'exception' => $e,
			]);

			return ['status' => 'failed', 'msg' => $this->l->t('An unexpected error occurred during import.'), 'code' => Http::STATUS_BAD_REQUEST];
		}

		try {
			$this->dbCacheService->addRecipe($recipe_file);
		} catch (\Exception $e) {
			try {
				$this->service->deleteRecipe($recipe_file->getParent()->getId());
			} catch (Exception $deleteEx) {
				$this->logger->warning('Cannot remove file after failed parsing: {ex}', ['ex' => $deleteEx]);
			}

			if ($e instanceof InvalidJSONFileException) {
				return ['status' => 'failed', 'msg' => $e->getMessage(), 'code' => Http::STATUS_BAD_REQUEST];
			}

			$this->logger->error('Unexpected error while caching imported recipe from {url}: {reason}', [
				'url' => $redactedUrl, 'reason' => $e->getMessage(), 'exception' => $e,
			]);

			return ['status' => 'failed', 'msg' => $this->l->t('An unexpected error occurred during import.'), 'code' => Http::STATUS_BAD_REQUEST];
		}

		return ['status' => 'imported', 'recipe' => $recipe_json];
	}

	/**
	 * Extract recipe links from a collection page.
	 */
	public function collection() {
		$data = $this->restParser->getParameters();
		$url = $data['url'] ?? null;

		if (!is_string($url) || trim($url) === '') {
			return new JSONResponse(['msg' => 'Field "url" is required'], Http::STATUS_BAD_REQUEST);
		}

		$url = trim($url);

		if (!$this->isDownloadUrlValid($url)) {
			return new JSONResponse(['msg' => $this->l->t('The provided URL is not allowed.')], Http::STATUS_BAD_REQUEST);
		}

		try {
			$this->htmlDownloadService->downloadRecipe($url);
			$dom = $this->htmlDownloadService->getDom();

			if ($dom === null) {
				throw new ImportException($this->l->t('Could not parse the collection page.'), step: 'download');
			}

			$links = $this->collectionImportService->extractRecipeLinks($dom, $url);
		} catch (ImportException $e) {
			return new JSONResponse(['msg' => $e->getMessage(), 'step' => $e->getStep()], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error('Collection import failed: {reason}', ['reason' => $e->getMessage(), 'exception' => $e]);

			return new JSONResponse(['msg' => $this->l->t('An unexpected error occurred during import.')], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['links' => $links]);
	}

	/**
	 * Import every recipe of an uploaded file (whole collection).
	 */
	public function importFile() {
		$file = $this->request->getUploadedFile('file');

		if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
			return new JSONResponse(['msg' => $this->l->t('No file was uploaded.')], Http::STATUS_BAD_REQUEST);
		}

		$maxSize = 100 * 1024 * 1024;
		if (($file['size'] ?? 0) > $maxSize) {
			return new JSONResponse(['msg' => $this->l->t('The import file is too large.')], Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}

		$duplicateMode = (string)$this->request->getParam('duplicateMode', 'skip');

		try {
			$summary = $this->importService->importFile(
				(string)$file['tmp_name'],
				(string)$file['name'],
				(string)($file['type'] ?? ''),
				$duplicateMode === 'copy',
			);
		} catch (ImportException $e) {
			return new JSONResponse(['msg' => $e->getMessage(), 'step' => $e->getStep()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($summary->toArray());
	}

	/**
	 * Search for a recipe
	 *
	 * @param string $query The query to search for
	 * @return JSONResponse
	 */
	public function search($query) {
		$this->dbCacheService->triggerCheck();

		$query = urldecode($query);
		try {
			$recipes = $this->service->findRecipesInSearchIndex($query);

			foreach ($recipes as $i => $recipe) {
				$recipes[$i]['imageUrl'] = $this->urlGenerator->linkToRoute(
					'cookbook.recipe.image',
					[
						'id' => $recipe['recipe_id'],
						'size' => 'thumb',
						't' => $this->service->getRecipeFolderEtag($recipe['recipe_id'])
					]
				);
				$recipes[$i]['imagePlaceholderUrl'] = $this->urlGenerator->linkToRoute(
					'cookbook.recipe.image',
					[
						'id' => $recipe['recipe_id'],
						'size' => 'thumb16',
						't' => $this->service->getRecipeFolderEtag($recipe['recipe_id'])
					]
				);

				$recipes[$i] = $this->stubFilter->apply($recipes[$i]);
			}

			return new JSONResponse($recipes, 200, ['Content-Type' => 'application/json']);
		} catch (\Exception $e) {
			$this->logger->error('Recipe search failed: {reason}', ['reason' => $e->getMessage(), 'exception' => $e]);
			return new JSONResponse(['msg' => $this->l->t('An unexpected error occurred.')], Http::STATUS_BAD_REQUEST);
		}
	}

	/**
	 * Get all recipes in a category
	 *
	 * @param string $category The category to filter the recipes by
	 * @return JSONResponse
	 */
	public function getAllInCategory($category) {
		$this->dbCacheService->triggerCheck();

		$category = urldecode($category);
		try {
			$recipes = $this->service->getRecipesByCategory($category);
			foreach ($recipes as $i => $recipe) {
				$recipes[$i]['imageUrl'] = $this->urlGenerator->linkToRoute(
					'cookbook.recipe.image',
					[
						'id' => $recipe['recipe_id'],
						'size' => 'thumb',
						't' => $this->service->getRecipeFolderEtag($recipe['recipe_id'])
					]
				);
				$recipes[$i]['imagePlaceholderUrl'] = $this->urlGenerator->linkToRoute(
					'cookbook.recipe.image',
					[
						'id' => $recipe['recipe_id'],
						'size' => 'thumb16',
						't' => $this->service->getRecipeFolderEtag($recipe['recipe_id'])
					]
				);

				$recipes[$i] = $this->stubFilter->apply($recipes[$i]);
			}

			return new JSONResponse($recipes, Http::STATUS_OK, ['Content-Type' => 'application/json']);
		} catch (\Exception $e) {
			$this->logger->error('Listing recipes of a category failed: {reason}', ['reason' => $e->getMessage(), 'exception' => $e]);
			return new JSONResponse(['msg' => $this->l->t('An unexpected error occurred.')], Http::STATUS_BAD_REQUEST);
		}
	}

	/**
	 * Get all recipes with a tag associated
	 *
	 * The filtering is done such that a recipe is in the result if any keyword is attached.
	 *
	 * @param string $keywords The keywords to look for
	 * @return JSONResponse
	 */
	public function getAllWithTags($keywords) {
		$this->dbCacheService->triggerCheck();
		$keywords = urldecode($keywords);

		try {
			$recipes = $this->service->getRecipesByKeywords($keywords);
			foreach ($recipes as $i => $recipe) {
				$recipes[$i]['imageUrl'] = $this->urlGenerator->linkToRoute(
					'cookbook.recipe.image',
					[
						'id' => $recipe['recipe_id'],
						'size' => 'thumb',
						't' => $this->service->getRecipeFolderEtag($recipe['recipe_id'])
					]
				);
				$recipes[$i]['imagePlaceholderUrl'] = $this->urlGenerator->linkToRoute(
					'cookbook.recipe.image',
					[
						'id' => $recipe['recipe_id'],
						'size' => 'thumb16',
						't' => $this->service->getRecipeFolderEtag($recipe['recipe_id'])
					]
				);

				$recipes[$i] = $this->stubFilter->apply($recipes[$i]);
			}

			return new JSONResponse($recipes, Http::STATUS_OK, ['Content-Type' => 'application/json']);
		} catch (\Exception $e) {
			$this->logger->error('Listing recipes with keywords failed: {reason}', ['reason' => $e->getMessage(), 'exception' => $e]);
			return new JSONResponse(['msg' => $this->l->t('An unexpected error occurred.')], Http::STATUS_BAD_REQUEST);
		}
	}
}
