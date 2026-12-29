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

namespace zwuiix\store\merge;

use zwuiix\store\data\StoreValueTree;
use zwuiix\store\exception\StoreException;

/**
 * @internal
 */
final class StoreMerger
{
	/**
	 * @param array<string, mixed> $base
	 * @param array<string, mixed> $local
	 * @param array<string, mixed> $remote
	 */
	public static function merge(array $base, array $local, array $remote) : StoreMergeResult
	{
		$conflicts = [];
		$values = StoreValueTree::merge($base, $local, $remote, $conflicts);

		return new StoreMergeResult($values, $conflicts);
	}

	/**
	 * @param callable(StoreMergeConflict): mixed $resolver
	 * @return array<string, mixed>
	 */
	public static function resolve(StoreMergeResult $result, callable $resolver) : array
	{
		$values = $result->values();
		foreach ($result->conflicts() as $conflict) {
			$decision = $resolver($conflict);
			if (!$decision instanceof StoreMergeDecision) {
				throw new StoreException('A Store merge resolver must return StoreMergeDecision.');
			}

			[$exists, $value] = match ($decision->source()) {
				'local' => [$conflict->localExists(), $conflict->localValue()],
				'remote' => [$conflict->remoteExists(), $conflict->remoteValue()],
				'value' => [true, $decision->customValue()],
				default => throw new StoreException('Unknown Store merge decision source.'),
			};
			StoreValueTree::write($values, $conflict->path(), $exists, $value);
		}

		return $values;
	}
}
