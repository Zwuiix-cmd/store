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

namespace zwuiix\store;

// (C) Engine Project

use function array_pop;
use function count;

/**
 * @internal Owns the nested stack of Store transaction snapshots.
 */
final class StoreTransactionState
{
	/** @var list<StoreTransactionSnapshot> */
	private array $snapshots = [];

	public function begin(StoreTransactionSnapshot $snapshot) : void
	{
		$this->snapshots[] = $snapshot;
	}

	public function finish() : ?StoreTransactionSnapshot
	{
		return array_pop($this->snapshots);
	}

	public function depth() : int
	{
		return count($this->snapshots);
	}

	public function isActive() : bool
	{
		return $this->snapshots !== [];
	}
}
