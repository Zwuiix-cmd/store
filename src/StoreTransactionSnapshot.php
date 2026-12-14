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

/** @internal Immutable Store state captured at one nesting level. */
final readonly class StoreTransactionSnapshot
{
	/**
	 * @param array<string, mixed> $values
	 * @param array<string, mixed> $loadedValues
	 * @param array<string, mixed> $nestedCache
	 */
	public function __construct(
		public array $values,
		public array $loadedValues,
		public array $nestedCache,
		public int $revision,
		public bool $dirty,
		public bool $autoSavePending,
	) {
	}
}
