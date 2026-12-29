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

use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use zwuiix\store\exception\StoreException;
use zwuiix\store\security\StoreSecret;

use function array_is_list;
use function array_values;
use function enum_exists;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;

/**
 * @internal Converts values already retrieved by Store.
 */
final class StoreValueReader
{
	private function __construct()
	{
	}

	public static function asString(mixed $value, string $key) : ?string
	{
		if ($value instanceof StoreSecret) {
			return $value->reveal();
		}
		if ($value !== null && !is_string($value)) {
			throw new StoreException("Store value '{$key}' must be a string.");
		}

		return $value;
	}

	public static function asInt(mixed $value, string $key) : ?int
	{
		if ($value !== null && !is_int($value)) {
			throw new StoreException("Store value '{$key}' must be an integer.");
		}

		return $value;
	}

	public static function asFloat(mixed $value, string $key) : ?float
	{
		if ($value !== null && !is_float($value) && !is_int($value)) {
			throw new StoreException("Store value '{$key}' must be a float.");
		}

		return $value === null ? null : (float) $value;
	}

	public static function asBool(mixed $value, string $key) : ?bool
	{
		if ($value !== null && !is_bool($value)) {
			throw new StoreException("Store value '{$key}' must be a boolean.");
		}

		return $value;
	}

	/**
	 * @template T of BackedEnum
	 * @param class-string<T> $enum
	 * @return T|null
	 */
	public static function asEnum(mixed $value, string $key, string $enum) : ?BackedEnum
	{
		if ($value === null) {
			return null;
		}
		if (!enum_exists($enum)) {
			throw new StoreException("Store enum '{$enum}' must be a backed enum.");
		}
		if ($value instanceof $enum) {
			return $value;
		}

		try {
			return $enum::from($value);
		} catch (\Throwable $exception) {
			throw new StoreException("Store value '{$key}' is not a valid {$enum} value.", 0, $exception);
		}
	}

	/**
	 * @param array<mixed>|null $value
	 * @return list<mixed>|null
	 */
	public static function asList(?array $value, string $key) : ?array
	{
		if ($value !== null && !array_is_list($value)) {
			throw new StoreException("Store value '{$key}' must be a list.");
		}

		return $value;
	}

	/**
	 * @param array<mixed>|null $value
	 * @return array<string|int, mixed>|null
	 */
	public static function asMap(?array $value, string $key) : ?array
	{
		if ($value !== null && $value !== [] && array_is_list($value)) {
			throw new StoreException("Store value '{$key}' must be an associative map.");
		}

		return $value;
	}

	public static function asDateTime(mixed $value, string $key) : ?DateTimeImmutable
	{
		if ($value === null) {
			return null;
		}
		if ($value instanceof DateTimeImmutable) {
			return $value;
		}
		if (!$value instanceof DateTimeInterface && !is_string($value)) {
			throw new StoreException("Store value '{$key}' must be a date/time string.");
		}

		try {
			return $value instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($value) : new DateTimeImmutable($value);
		} catch (\Throwable $exception) {
			throw new StoreException("Store value '{$key}' is not a valid date/time.", 0, $exception);
		}
	}

	/** @return array<mixed>|null */
	public static function asArray(mixed $value, string $key) : ?array
	{
		if ($value !== null && !is_array($value)) {
			throw new StoreException("Store value '{$key}' must be an array.");
		}

		return $value;
	}

	/**
	 * @param array<mixed>|null $value
	 * @return list<string>
	 */
	public static function asStringList(?array $value, string $key) : array
	{
		$value ??= [];
		foreach ($value as $item) {
			if (!is_string($item)) {
				throw new StoreException("Store value '{$key}' must contain only strings.");
			}
		}

		return array_values($value);
	}
}
