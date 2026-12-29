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

use pocketmine\promise\Promise;
use pocketmine\promise\PromiseResolver;

/**
 * Owns the coalescing, waiting callers, and invalidation state for one Store's asynchronous saves.
 */
final class StoreAsyncSaveState
{
	/** @var Promise<bool>|null */
	private ?Promise $activePromise = null;

	private ?int $activeRevision = null;

	private int $generation = 0;

	/** @var list<PromiseResolver<bool>> */
	private array $queuedResolvers = [];

	/** Returns a shared or waiting promise when a save is active, otherwise `null`. @return Promise<bool>|null */
	public function join(int $revision) : ?Promise
	{
		if ($this->activePromise === null) {
			return null;
		}
		if ($this->activeRevision === $revision) {
			return $this->activePromise;
		}

		$resolver = new PromiseResolver();
		$this->queuedResolvers[] = $resolver;

		return $resolver->getPromise();
	}

	/** @param Promise<bool> $promise */
	public function begin(int $revision, Promise $promise) : void
	{
		$this->activeRevision = $revision;
		$this->activePromise = $promise;
	}

	/** @return Promise<bool>|null */
	public function activePromise() : ?Promise
	{
		return $this->activePromise;
	}

	public function activeRevision() : ?int
	{
		return $this->activeRevision;
	}

	/** Clear state only when the completion belongs to the current operation. */
	public function finish(Promise $promise) : void
	{
		if ($this->activePromise === $promise) {
			$this->activePromise = null;
			$this->activeRevision = null;
		}
	}

	public function generation() : int
	{
		return $this->generation;
	}

	/** Invalidates results from any worker already encoding or writing a temporary file. */
	public function invalidate() : void
	{
		$this->generation++;
	}

	public function hasQueued() : bool
	{
		return $this->queuedResolvers !== [];
	}

	public function resolveQueued(bool $saved) : void
	{
		$resolvers = $this->queuedResolvers;
		$this->queuedResolvers = [];
		foreach ($resolvers as $resolver) {
			$resolver->resolve($saved);
		}
	}

	public function rejectQueued() : void
	{
		$resolvers = $this->queuedResolvers;
		$this->queuedResolvers = [];
		foreach ($resolvers as $resolver) {
			$resolver->reject();
		}
	}
}
