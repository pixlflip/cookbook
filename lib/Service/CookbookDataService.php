<?php

// SPDX-FileCopyrightText: 2026 Nextcloud cookbook contributors
//
// SPDX-License-Identifier: AGPL-3.0-only OR AGPL-3.0-or-later

namespace OCA\Cookbook\Service;

use OCA\Cookbook\Helper\UserFolderHelper;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use Psr\Log\LoggerInterface;

/**
 * Reads and writes the app's JSON documents inside the hidden .cookbook
 * folder of the user's recipe directory.
 *
 * Because this folder lives inside the recipe folder, it is shared together
 * with the recipes when the folder is shared with another family member.
 */
class CookbookDataService {
	public const DATA_FOLDER = '.cookbook';

	private UserFolderHelper $userFolder;
	private LoggerInterface $logger;

	public function __construct(
		UserFolderHelper $userFolder,
		LoggerInterface $logger,
	) {
		$this->userFolder = $userFolder;
		$this->logger = $logger;
	}

	public function getDataFolder(): Folder {
		$recipeFolder = $this->userFolder->getFolder();

		try {
			$node = $recipeFolder->get(self::DATA_FOLDER);
		} catch (NotFoundException) {
			$node = $recipeFolder->newFolder(self::DATA_FOLDER);
		}

		if (!($node instanceof Folder)) {
			throw new \RuntimeException('The cookbook data folder ' . self::DATA_FOLDER . ' is not a directory.');
		}

		return $node;
	}

	/**
	 * Read a JSON document relative to the data folder.
	 *
	 * Missing files and corrupt JSON both yield the given default.
	 *
	 * @param array<string, mixed> $default
	 * @return array<string, mixed>
	 */
	public function readJson(string $path, array $default = []): array {
		try {
			$node = $this->getDataFolder()->get($path);
		} catch (NotFoundException) {
			return $default;
		}

		if (!($node instanceof File)) {
			return $default;
		}

		$content = $node->getContent();
		$decoded = json_decode($content, true);

		if (!is_array($decoded)) {
			$this->logger->warning('Cookbook data file {path} is corrupt, using defaults.', ['path' => $path]);

			return $default;
		}

		return $decoded;
	}

	/**
	 * Write a JSON document relative to the data folder, creating parent
	 * folders as needed.
	 *
	 * @param array<string, mixed> $data
	 */
	public function writeJson(string $path, array $data): void {
		$folder = $this->getDataFolder();
		$parts = explode('/', trim($path, '/'));
		$fileName = array_pop($parts);

		foreach ($parts as $part) {
			try {
				$child = $folder->get($part);
			} catch (NotFoundException) {
				$child = $folder->newFolder($part);
			}

			if (!($child instanceof Folder)) {
				throw new \RuntimeException('Cannot create cookbook data folder ' . $part . ': a file with that name exists.');
			}

			$folder = $child;
		}

		try {
			$file = $folder->get($fileName);
		} catch (NotFoundException) {
			$file = $folder->newFile($fileName);
		}

		if (!($file instanceof File)) {
			throw new \RuntimeException('Cannot write cookbook data file ' . $path . ': a folder with that name exists.');
		}

		try {
			$file->putContent(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
		} catch (NotPermittedException $e) {
			throw new \RuntimeException('Cannot write cookbook data file ' . $path . ': ' . $e->getMessage(), 0, $e);
		}
	}

	public function exists(string $path): bool {
		try {
			return $this->getDataFolder()->get($path) instanceof File;
		} catch (NotFoundException) {
			return false;
		}
	}

	/**
	 * List the names (without .json) of all JSON documents in a sub folder.
	 *
	 * @return list<string>
	 */
	public function listJson(string $folderPath): array {
		try {
			$folder = $this->getDataFolder()->get($folderPath);
		} catch (NotFoundException) {
			return [];
		}

		if (!($folder instanceof Folder)) {
			return [];
		}

		$result = [];
		foreach ($folder->getDirectoryListing() as $node) {
			if ($node instanceof File && str_ends_with($node->getName(), '.json')) {
				$result[] = substr($node->getName(), 0, -5);
			}
		}

		sort($result);

		return $result;
	}

	public function delete(string $path): void {
		try {
			$node = $this->getDataFolder()->get($path);
			$node->delete();
		} catch (NotFoundException) {
			// Already gone.
		}
	}
}
