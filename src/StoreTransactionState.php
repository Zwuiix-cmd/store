<?php

/*
 *
 * Licensed under the Apache License, Version 2.0.
 *
 * (C) Engine Project
 *
 * @author Zwuiix
 * @link https://github.com/Zwuiix-cmd/store
 *
 */

declare(strict_types=1);

namespace zwuiix\store;

use function array_pop;
use function count;

/** @internal Owns the nested stack of Store transaction snapshots. */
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
