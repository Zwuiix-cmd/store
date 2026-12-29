<?php

/*
 *
 * Licensed under the Apache License, Version 2.0.
 *
 * You may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *     http://www.apache.org/licenses/LICENSE-2.0
 *
 * @author Zwuiix
 * @link https://github.com/Zwuiix-cmd/store
 *
 */

declare(strict_types=1);

namespace zwuiix\store\storage;

use Closure;
use Throwable;
use zwuiix\store\exception\StoreException;
use zwuiix\store\StoreCodecInterface;
use zwuiix\store\StoreFormat;
use function file_get_contents;

/**
 * @internal
 */
final class StoreFileReader
{
	/**
	 * Reads replacement data without updating the active Store.
	 *
	 * @param Closure(): StoreCodecInterface $activeCodec
	 * @return array{values: array<string, mixed>, contents: ?string, graph: ?StoreDependencyGraph, files: list<string>}
	 */
	public static function readReloadCandidate(
		string $path,
		StoreFormat $format,
		?string $passphrase,
		bool $withIncludes,
		Closure $activeCodec,
	) : array {
		if ($withIncludes) {
			$included = StoreIncludeLoader::load($path, $format, $passphrase);
			$contents = file_get_contents($path);

			return [
				'values' => $included['values'],
				'contents' => $contents === false ? null : $contents,
				'graph' => $included['graph'],
				'files' => $included['files'],
			];
		}

		$contents = file_get_contents($path);
		if ($contents === false) {
			throw new StoreException("Unable to read Store file '{$path}'.");
		}

		return [
			'values' => $activeCodec()->decode($contents, $passphrase),
			'contents' => $contents,
			'graph' => null,
			'files' => [],
		];
	}

	/**
	 * Tries retained backups from newest to oldest and restores the first valid one.
	 *
	 * @param Closure(): StoreCodecInterface $activeCodec
	 * @return array{string, array<string, mixed>, string}|null Recovered source, values and backup path.
	 */
	public static function recoverDecodedFile(
		string $path,
		?string $passphrase,
		StoreBackupPolicy $backupPolicy,
		Closure $activeCodec,
	) : ?array {
		if ($path === '' || !$backupPolicy->enabled()) {
			return null;
		}

		foreach (StoreBackupManager::list($path, $backupPolicy) as $backupPath) {
			$contents = file_get_contents($backupPath);
			if ($contents === false) {
				continue;
			}
			try {
				$values = $activeCodec()->decode($contents, $passphrase);
				StoreBackupManager::restore($backupPath, $path, $backupPolicy);

				return [$contents, $values, $backupPath];
			} catch (Throwable) {
				continue;
			}
		}

		return null;
	}
}
