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

namespace zwuiix\store\runtime;

use zwuiix\store\data\PathAccessor;
use zwuiix\store\data\StoreChangeRecord;
use zwuiix\store\Store;
use zwuiix\store\event\StoreChangeEvent;
use zwuiix\store\exception\StoreException;
use function array_slice;
use function count;
use function microtime;
use function str_starts_with;

/**
 * Owns optional per-Store history, path listeners and audit recording.
 */
final class StoreObserver
{
	private ?StoreAuditLog $auditLog = null;

	private ?int $auditListener = null;

	private int $historyLimit = 0;

	/** @var list<StoreChangeRecord> */
	private array $history = [];

	/** @var array<int, array{path: string, listener: callable}> */
	private array $pathListeners = [];

	private int $nextPathListener = 1;

	public function enableHistory(int $limit) : void
	{
		if ($limit < 1) {
			throw new StoreException('A Store history must keep at least one record.');
		}

		$this->historyLimit = $limit;
		$this->history = array_slice($this->history, -$limit);
	}

	public function disableHistory() : void
	{
		$this->historyLimit = 0;
		$this->history = [];
	}

	/** @return list<StoreChangeRecord> */
	public function history() : array
	{
		return $this->history;
	}

	public function enableAudit(string $path, bool $includeValues) : void
	{
		$this->disableAudit();
		$this->auditLog = new StoreAuditLog($path, $includeValues);
		$this->auditListener = $this->watchPath('', function(StoreChangeEvent $event) : void {
			$this->auditLog?->record($event);
		});
	}

	public function auditLog() : ?StoreAuditLog
	{
		return $this->auditLog;
	}

	public function disableAudit() : void
	{
		if ($this->auditListener !== null) {
			$this->unwatchPath($this->auditListener);
		}
		$this->auditListener = null;
		$this->auditLog = null;
	}

	public function record(?string $path, mixed $oldValue, mixed $newValue, string $operation, int $revision) : void
	{
		if ($this->historyLimit > 0) {
			$this->history[] = new StoreChangeRecord($path, $oldValue, $newValue, $operation, $revision, microtime(true));
			if (count($this->history) > $this->historyLimit) {
				$this->history = array_slice($this->history, -$this->historyLimit);
			}
		}
	}

	public function notify(Store $store, ?string $path, mixed $oldValue, mixed $newValue, string $operation) : void
	{
		foreach ($this->pathListeners as $listener) {
			$watched = $listener['path'];
			if ($watched !== '' && $path !== null && $path !== $watched && !str_starts_with($path, $watched . '.')) {
				continue;
			}
			if ($watched !== '' && $path === null) {
				continue;
			}

			($listener['listener'])(new StoreChangeEvent($store, $path, $oldValue, $newValue, $operation));
		}
	}

	/** @param callable(StoreChangeEvent):void $listener */
	public function watchPath(string $path, callable $listener) : int
	{
		if ($path !== '') {
			$found = false;
			PathAccessor::get([], $path, $found);
		}

		$id = $this->nextPathListener++;
		$this->pathListeners[$id] = ['path' => $path, 'listener' => $listener];

		return $id;
	}

	public function unwatchPath(int $id) : bool
	{
		if (!isset($this->pathListeners[$id])) {
			return false;
		}

		unset($this->pathListeners[$id]);

		return true;
	}
}
