<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Closure;

final class GlyphStore
{
    private const EXTENSION = '.glyphs';
    private const CHECKSUM_LENGTH = 16;
    private const MAX_FILES = 400;
    private const MAX_FILE_BYTES = 1024 * 1024;
    private const MAX_BYTES = 32 * 1024 * 1024;
    private const DRAWING_CODE = ['GlyphRasterizer.php', 'GlyphFlattener.php', 'GlyphOutlines.php', 'CompositeGlyph.php', 'Font.php', 'OpenTypeFile.php', 'Hinting', 'Variation', 'Cff', 'Woff'];

    /** @var array<string,array<string,array{int,int,array<int,array<int,int>>}>> glyphs by file name and position */
    private static array $files = [];
    /** @var array<string,true> */
    private static array $changed = [];
    private static ?string $version = null;

    /**
     * @param string $font everything that decides the shape of the glyphs, except the size
     * @param Closure(): array{int,int,array<int,array<int,int>>} $create
     * @return array{int,int,array<int,array<int,int>>}
     */
    public static function glyph(string $font, float $size, string $position, Closure $create): array
    {
        $name = hash('xxh128', "$font:$size");
        self::$files[$name] ??= self::read($name);
        if (!isset(self::$files[$name][$position])) {
            if (self::$changed === []) {
                register_shutdown_function(self::save(...));
            }
            self::$changed[$name] = true;
            self::$files[$name][$position] = $create();
        }

        return self::$files[$name][$position];
    }

    private static function directory(): ?string
    {
        $cache = (string) getenv('XDG_CACHE_HOME');
        $home = (string) getenv('HOME');

        return match (true) {
            str_starts_with($cache, '/') => "$cache/phpromium/glyphs",
            str_starts_with($home, '/') => "$home/.cache/phpromium/glyphs",
            default => null,
        };
    }

    private static function path(string $name): string
    {
        self::$version ??= self::codeVersion();

        return self::directory() . '/' . self::$version . $name . self::EXTENSION;
    }

    private static function codeVersion(): string
    {
        $state = PHP_VERSION;
        foreach (self::DRAWING_CODE as $name) {
            $path = __DIR__ . "/$name";
            foreach (is_dir($path) ? glob("$path/*.php") : [$path] as $file) {
                $state .= filemtime($file) . ':' . filesize($file) . ';';
            }
        }

        return hash('xxh64', $state);
    }

    /** @return array<string,array{int,int,array<int,array<int,int>>}> */
    private static function read(string $name): array
    {
        $data = self::directory() === null ? false : @file_get_contents(self::path($name));
        $body = $data === false ? '' : substr($data, self::CHECKSUM_LENGTH);
        if ($body === '' || hash('xxh64', $body) !== substr($data, 0, self::CHECKSUM_LENGTH)) {
            return [];
        }

        return unserialize($body, ['allowed_classes' => false]);
    }

    private static function save(): void
    {
        $directory = self::directory();
        if ($directory === null || (!is_dir($directory) && !@mkdir($directory, 0700, true))) {
            return;
        }
        $written = 0;
        foreach (array_slice(array_keys(self::$changed), 0, self::MAX_FILES) as $name) {
            $body = serialize(self::$files[$name]);
            $temporary = $directory . '/' . bin2hex(random_bytes(8)) . '.partial';
            if (strlen($body) + self::CHECKSUM_LENGTH > self::MAX_FILE_BYTES) {
                continue;
            }
            $written += strlen($body) + self::CHECKSUM_LENGTH;
            if ($written > self::MAX_BYTES) {
                break;
            }
            $isWritten = @file_put_contents($temporary, hash('xxh64', $body) . $body) === strlen($body) + self::CHECKSUM_LENGTH;
            if (!$isWritten || !@rename($temporary, self::path($name))) {
                @unlink($temporary);
            }
        }
        self::discardOldest($directory);
    }

    private static function discardOldest(string $directory): void
    {
        $ages = [];
        foreach (glob($directory . '/*' . self::EXTENSION) as $file) {
            $ages[$file] = (int) @filemtime($file);
        }
        arsort($ages);
        $total = 0;
        foreach (array_keys($ages) as $index => $file) {
            $total += (int) @filesize($file);
            if ($index >= self::MAX_FILES || $total > self::MAX_BYTES) {
                @unlink($file);
            }
        }
    }
}
