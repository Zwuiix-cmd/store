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

use Closure;
use Throwable;
use zwuiix\store\Store;
use zwuiix\store\StoreHook;
use function array_filter;
use function array_values;

/**
 * @internal
 */
final class StoreHooks
{
	/** @var array<string, list<array{listener: mixed, callback: Closure}>> */
	private array $hooks = [];

	/** Keeps the original listener for removal and a callable bound in Store's scope. */
	public function on(StoreHook $event, mixed $listener, Closure $callback) : void
	{
		$this->hooks[$event->value][] = ['listener' => $listener, 'callback' => $callback];
	}

	public function off(StoreHook $event, mixed $listener) : void
	{
		$listeners = $this->hooks[$event->value] ?? [];
		$this->hooks[$event->value] = array_values(array_filter(
			$listeners,
			static fn (array $registered) : bool => $registered['listener'] !== $listener,
		));
	}

	public function emit(Store $store, StoreHook $event) : void
	{
		foreach ($this->hooks[$event->value] ?? [] as $hook) {
			($hook['callback'])($store);
		}
	}

	public function emitError(Store $store, Throwable $exception) : void
	{
		foreach ($this->hooks[StoreHook::Error->value] ?? [] as $hook) {
			($hook['callback'])($store, $exception);
		}
	}
}
