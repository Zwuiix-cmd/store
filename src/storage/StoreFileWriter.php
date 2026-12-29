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
use zwuiix\store\exception\StoreConflictException;
use zwuiix\store\exception\StoreException;
use zwuiix\store\exception\StoreLockException;
use zwuiix\store\merge\StoreConflictPolicy;
use function chmod;
use function date;
use function dirname;
use function fclose;
use function file_get_contents;
use function file_put_contents;
use function flock;
use function fopen;
use function ftruncate;
use function fwrite;
use function getmypid;
use function hash_file;
use function is_dir;
use function is_file;
use function microtime;
use function mkdir;
use function rename;
use function sprintf;
use function tempnam;
use function trim;
use function unlink;
use function usleep;
use const LOCK_EX;
use const LOCK_NB;
use const LOCK_UN;

/**
 * Owns atomic Store file replacement, conflict checks, backups and inter-process locking.
 */
final class StoreFileWriter
{
	/** @param Closure(string): void $onBackup */
	public function __construct(
		private readonly StoreFilePolicy   $filePolicy,
		private readonly StoreBackupPolicy $backupPolicy,
		private readonly Closure           $onBackup,
	) {
	}

	public function writeAtomically(string $path, string $contents, ?string $sourceHash) : void
	{
		$directory = dirname($path);
		if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
			throw new StoreException("Unable to create Store directory '{$directory}'.");
		}

		$tempPath = tempnam($directory, '.store-');
		if ($tempPath === false) {
			throw new StoreException("Unable to create a temporary Store file in '{$directory}'.");
		}

		try {
			if (file_put_contents($tempPath, $contents) === false) {
				throw new StoreException("Unable to save Store file '{$path}'.");
			}
			if (!chmod($tempPath, $this->filePolicy->mode())) {
				throw new StoreException("Unable to set Store file permissions for '{$path}'.");
			}

			$this->replaceTemporaryFile($tempPath, $path, $sourceHash);
		} finally {
			if (is_file($tempPath)) {
				@unlink($tempPath);
			}
		}
	}

	public function replaceTemporaryFile(string $temporaryPath, string $path, ?string $sourceHash) : void
	{
		$lock = null;
		if ($this->filePolicy->locking()) {
			$lockPath = $path . '.lock';
			$lock = fopen($lockPath, 'c+');
			if ($lock === false) {
				throw new StoreLockException("Unable to open Store lock '{$lockPath}'.");
			}

			$deadline = microtime(true) + $this->filePolicy->lockTimeout();
			while (!flock($lock, LOCK_EX | LOCK_NB)) {
				if (microtime(true) >= $deadline) {
					$owner = trim((string) @file_get_contents($lockPath));
					fclose($lock);
					$ownerMessage = $owner === '' ? 'the owner could not be identified' : "owner information: {$owner}";
					throw new StoreLockException(sprintf(
						"Unable to lock Store file '%s' after %.2f seconds; %s.",
						$path,
						$this->filePolicy->lockTimeout(),
						$ownerMessage,
					));
				}

				usleep($this->filePolicy->lockPollMicros());
			}

			if (!flock($lock, LOCK_EX)) {
				fclose($lock);
				throw new StoreLockException("Unable to lock Store file '{$path}'.");
			}
			ftruncate($lock, 0);
			fwrite($lock, sprintf('pid=%d; acquired=%s', getmypid(), date('c')));
		}

		try {
			$this->assertFileUnchanged($path, $sourceHash);
			$backupPath = StoreBackupManager::create($path, $this->backupPolicy);
			if ($backupPath !== null) {
				($this->onBackup)($backupPath);
			}

			if (!rename($temporaryPath, $path) || !chmod($path, $this->filePolicy->mode())) {
				throw new StoreException("Unable to save Store file '{$path}'.");
			}
		} finally {
			if ($lock !== null) {
				flock($lock, LOCK_UN);
				fclose($lock);
			}
		}
	}

	private function assertFileUnchanged(string $path, ?string $sourceHash) : void
	{
		if ($this->filePolicy->conflict() === StoreConflictPolicy::Overwrite || $sourceHash === null || !is_file($path)) {
			return;
		}

		$currentHash = hash_file('sha256', $path);
		if ($currentHash !== false && $currentHash !== $sourceHash) {
			throw new StoreConflictException("Store file '{$path}' changed since it was loaded.");
		}
	}
}
