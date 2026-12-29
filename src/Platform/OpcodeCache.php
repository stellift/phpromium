<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class OpcodeCache
{
    private const MARKER = 'PHPROMIUM_OPCODE_CACHE';

    public static function enable(): void
    {
        if (getenv(self::MARKER) !== false || !filter_var(ini_get('opcache.enable_cli'), FILTER_VALIDATE_BOOL) || ini_get('opcache.file_cache') !== '' || !function_exists('pcntl_exec')) {
            return;
        }
        $directory = self::directory();
        $command = explode("\0", (string) @file_get_contents('/proc/self/cmdline'));
        array_pop($command);
        if ($directory === null || count($command) < 2 || (!is_dir($directory) && !@mkdir($directory, 0700, true)) || !is_writable($directory) || fileowner($directory) !== fileowner('/proc/self')) {
            return;
        }
        @pcntl_exec(PHP_BINARY, ['-d', "opcache.file_cache=$directory", ...array_slice($command, 1)], [...getenv(), self::MARKER => '1']);
    }

    private static function directory(): ?string
    {
        $cache = (string) getenv('XDG_CACHE_HOME');
        $home = (string) getenv('HOME');

        return match (true) {
            str_starts_with($cache, '/') => "$cache/phpromium/php",
            str_starts_with($home, '/') => "$home/.cache/phpromium/php",
            default => null,
        };
    }
}
