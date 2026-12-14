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

use pocketmine\promise\Promise;
use pocketmine\promise\PromiseResolver;
use pocketmine\Server;
use zwuiix\store\async\StoreLoadAsyncTask;
use zwuiix\store\async\StoreRemoteLoadAsyncTask;
use zwuiix\store\exception\StoreException;
use zwuiix\store\storage\StoreBackupPolicy;
use zwuiix\store\storage\StoreFilePolicy;
use zwuiix\store\storage\StoreRemote;
use zwuiix\store\runtime\StoreLogger;
use function is_string;
use function parse_url;
use function pathinfo;
use const PATHINFO_EXTENSION;
use const PHP_URL_PATH;

/**
 * Creates and loads Store documents from local or remote sources.
 *
 * @internal
 */
final class StoreDocumentFactory
{
	private function __construct()
	{
	}

	/** @param array<string, mixed> $defaults */
	public static function openWithPolicy(
		string               $file,
		StoreFormat|int|null $format = null,
		array                $defaults = [],
		?string              $passphrase = null,
		?StoreFilePolicy     $filePolicy = null,
		?StoreBackupPolicy   $backupPolicy = null,
		?StoreLogger         $logger = null,
	) : Store {
		if ($format === null) {
			$customCodec = StoreCodecRegistry::extension(pathinfo($file, PATHINFO_EXTENSION));
			if ($customCodec !== null) {
				return self::openWithCodec($file, $customCodec, $defaults, $passphrase, $filePolicy, $backupPolicy, $logger);
			}
		}

		return new Store($file, $format, $defaults, $passphrase, null, $filePolicy, $backupPolicy, $logger);
	}

	/** @param array<string, mixed> $defaults */
	public static function openWithCodec(
		string               $file,
		StoreCodecInterface  $codec,
		array                $defaults = [],
		?string              $passphrase = null,
		?StoreFilePolicy     $filePolicy = null,
		?StoreBackupPolicy   $backupPolicy = null,
		?StoreLogger         $logger = null,
	) : Store {
		return new Store($file, self::resolveFormat($file, null), $defaults, $passphrase, null, $filePolicy, $backupPolicy, $logger, true, $codec);
	}

	/** @param array<string, mixed> $defaults */
	public static function fromStringWithCodec(string $contents, StoreCodecInterface $codec, ?string $path = null, ?string $passphrase = null, array $defaults = []) : Store
	{
		$data = $codec->decode($contents, $passphrase);

		return new Store($path ?? '', $path === null ? StoreFormat::Json : StoreFormat::fromPath($path), $defaults, $passphrase, $data, null, null, null, true, $codec);
	}

	/** @param array<string, mixed> $defaults */
	public static function fromString(
		string      $contents,
		StoreFormat $format = StoreFormat::Json,
		?string     $path = null,
		?string     $passphrase = null,
		array       $defaults = [],
	) : Store {
		$data = StoreCodecRegistry::get($format)->decode($contents, $passphrase);

		return new Store($path ?? '', $format, $defaults, $passphrase, $data);
	}

	/** @param array<string, mixed> $values */
	public static function fromArray(
		array       $values,
		StoreFormat $format = StoreFormat::Json,
		?string     $path = null,
		?string     $passphrase = null,
	) : Store {
		return new Store($path ?? '', $format, [], $passphrase, $values);
	}

	/**
	 * @param array<string, mixed> $defaults
	 */
	public static function openRemote(
		string               $url,
		StoreFormat|int|null $format = null,
		array                $defaults = [],
		?string              $cacheFile = null,
		int                  $ttl = 300,
		int                  $timeout = 5,
		?string              $passphrase = null,
		?string              $sha256 = null,
		?string              $signature = null,
		?string              $publicKey = null,
	) : Store {
		$contents = StoreRemote::fetch($url, $cacheFile, $ttl, $timeout, $sha256, $signature, $publicKey);
		if ($format === null) {
			$path = parse_url($url, PHP_URL_PATH);
			$format = StoreFormat::fromPath(is_string($path) ? $path : $url);
		}

		return self::fromString($contents, self::resolveFormat($url, $format), null, $passphrase, $defaults);
	}

	/**
	 * @param array<string, mixed> $defaults
	 * @return Promise<Store>
	 */
	public static function openRemoteAsync(
		string               $url,
		StoreFormat|int|null $format = null,
		array                $defaults = [],
		?string              $cacheFile = null,
		int                  $ttl = 300,
		int                  $timeout = 5,
		?string              $passphrase = null,
		?string              $sha256 = null,
		?string              $signature = null,
		?string              $publicKey = null,
	) : Promise {
		$path = parse_url($url, PHP_URL_PATH);
		$resolvedFormat = self::resolveFormat($url, $format ?? StoreFormat::fromPath(is_string($path) ? $path : $url));
		$resolver = new PromiseResolver();
		Server::getInstance()->getAsyncPool()->submitTask(new StoreRemoteLoadAsyncTask(
			$url,
			$resolvedFormat,
			$defaults,
			$cacheFile,
			$ttl,
			$timeout,
			$passphrase,
			$sha256,
			$signature,
			$publicKey,
			$resolver,
		));

		return $resolver->getPromise();
	}

	/**
	 * @param array<string, mixed> $defaults
	 * @return Promise<Store>
	 */
	public static function openAsync(
		string               $file,
		StoreFormat|int|null $format,
		array                $defaults,
		?string              $passphrase,
		bool                 $dispatchEvents,
	) : Promise {
		$resolver = new PromiseResolver();
		$promise = $resolver->getPromise();
		$resolvedFormat = self::resolveFormat($file, $format);
		Server::getInstance()->getAsyncPool()->submitTask(new StoreLoadAsyncTask(
			$file,
			$resolvedFormat,
			$defaults,
			$passphrase,
			$dispatchEvents,
			$resolver,
		));

		return $promise;
	}

	public static function resolveFormat(string $file, StoreFormat|int|null $format) : StoreFormat
	{
		if ($format instanceof StoreFormat) {
			return $format;
		}
		if ($format === null) {
			return StoreFormat::fromPath($file);
		}

		return match ((string) $format) {
			'0' => StoreFormat::Ini,
			'1' => StoreFormat::Json,
			'2' => StoreFormat::Yaml,
			default => throw new StoreException("Unsupported numeric Store format '{$format}'."),
		};
	}
}
