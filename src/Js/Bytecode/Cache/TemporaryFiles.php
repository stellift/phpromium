<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Cache;

final class TemporaryFiles
{
    private const MEMORY_DIRECTORY = '/dev/shm';
    private const MIN_FREE_BYTES = 1024 ** 3;

    private static ?string $parent = null;

    private static function parent(): string
    {
        return self::$parent ??= is_dir(self::MEMORY_DIRECTORY) && is_writable(self::MEMORY_DIRECTORY) && @disk_free_space(self::MEMORY_DIRECTORY) >= self::MIN_FREE_BYTES
            ? self::MEMORY_DIRECTORY
            : sys_get_temp_dir();
    }

    private static function newPath(): string
    {
        return self::parent() . '/phpromium-' . bin2hex(random_bytes(12));
    }

    /** @return ?string a new directory that only the user can read */
    public static function createDirectory(): ?string
    {
        $path = self::newPath();

        return @mkdir($path, 0700) ? $path : null;
    }

    /** @return resource a file without a name */
    public static function open(): mixed
    {
        $path = self::newPath();
        $mask = umask(0077);
        $file = @fopen($path, 'x+b');
        umask($mask);
        if ($file === false) {
            return fopen('php://temp', 'w+b');
        }
        unlink($path);

        return $file;
    }
}
