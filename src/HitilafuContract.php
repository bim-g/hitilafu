<?php

namespace Wepesi\Hitilafu;

use Throwable;

interface HitilafuContract
{
    public static function register(): HitilafuContract;
    public static function unregister(): void;
    public static function isRegistered(): bool;
    public function setTheme(string $theme = 'dark'): HitilafuContract;
    public function setEditor(string $editor): HitilafuContract;
    public function setBasePath(string $path): HitilafuContract;
    public function setAppName(string $name): HitilafuContract;
    public function setDebug(bool $debug): HitilafuContract;
    public function hideKeys(array $keys): HitilafuContract;
    public function addSolution(string $pattern, string $title, string $description, array $links = []): HitilafuContract;
    public function onError(callable $reporter): HitilafuContract;
    public function handleError(int $errno, string $errstr, ?string $errfile = null, ?int $errline = null);
    public function handleException(Throwable $exception);
    public function handleShutdown();
}