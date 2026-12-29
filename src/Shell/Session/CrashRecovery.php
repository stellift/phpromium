<?php

declare(strict_types=1);

namespace Phpromium\Shell\Session;

use Closure;

final class CrashRecovery
{
    private const FATAL = E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR | E_RECOVERABLE_ERROR;
    private const SPARE_MEMORY = 1 << 27;
    private const MARKER = 'PHPROMIUM_RESTARTED_AT';
    private const MIN_INTERVAL = 5;

    public static function isRestarted(): bool
    {
        return getenv(self::MARKER) !== false;
    }

    /** @param Closure(): void $release frees the window before the process is replaced */
    public static function install(Closure $release): void
    {
        register_shutdown_function(static function () use ($release): void {
            $error = error_get_last();
            if ($error === null || ($error['type'] & self::FATAL) === 0 || !function_exists('pcntl_exec')) {
                return;
            }
            ini_set('memory_limit', (string) (memory_get_usage(true) + self::SPARE_MEMORY));
            if (time() - (int) getenv(self::MARKER) < self::MIN_INTERVAL) {
                return;
            }
            $command = explode("\0", rtrim((string) @file_get_contents('/proc/self/cmdline'), "\0"));
            $release();
            pcntl_exec(PHP_BINARY, array_slice($command, 1), [...getenv(), self::MARKER => (string) time()]);
        });
    }
}
