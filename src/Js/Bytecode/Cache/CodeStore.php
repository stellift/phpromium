<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Cache;

use Phpromium\Js\Bytecode\CodeObject;

final class CodeStore
{
    private const MAX_BYTES = 256 * 1024 * 1024;
    private const LENGTHS_LENGTH = 16;
    private const FOOTER_LENGTH = self::LENGTHS_LENGTH + 32;
    private const EXTENSION = '.code';
    private const SOURCE_EXTENSION = '.source';
    private const SIMILAR_LENGTH = 65_536;
    private const START_LENGTH = 64;

    private const COMPILED_FROM = [
        '.', 'Bytecode', 'Bytecode/Cache', 'Bytecode/Background', 'Syntax', 'Runtime', 'Jit', 'Jit/Codegen', 'Jit/Deoptimizer', 'Jit/Maglev', 'Jit/Maglev/Ir', 'Jit/Zend',
    ];
    private ?string $version = null;

    public function __construct(private readonly string $directory) {}

    public static function userDirectory(): ?string
    {
        $cache = (string) getenv('XDG_CACHE_HOME');
        $home = (string) getenv('HOME');

        return match (true) {
            str_starts_with($cache, '/') => "$cache/phpromium/code",
            str_starts_with($home, '/') => "$home/.cache/phpromium/code",
            default => null,
        };
    }

    private static function engineVersion(): string
    {
        $root = dirname(__DIR__, 2);
        $state = PHP_VERSION . php_uname('m');
        foreach (self::COMPILED_FROM as $directory) {
            foreach (glob("$root/$directory/*.php") as $file) {
                $state .= $file . filemtime($file) . filesize($file);
            }
        }

        return hash('sha256', $state);
    }

    public function read(string $source): ?CodeObject
    {
        return self::readFile($this->fileOf($source), $source);
    }

    public function has(string $source): bool
    {
        return is_file($this->fileOf($source));
    }

    public static function readFile(string $path, string $source): ?CodeObject
    {
        $file = is_file($path) ? @fopen($path, 'rb') : false;
        if ($file === false) {
            return null;
        }
        $bodyLength = fstat($file)['size'] - self::FOOTER_LENGTH;
        $footer = $bodyLength > 0 ? stream_get_contents($file, self::FOOTER_LENGTH, $bodyLength) : '';
        if ($footer === '' || !hash_equals(substr($footer, self::LENGTHS_LENGTH), self::checksum($file, $bodyLength, substr($footer, 0, self::LENGTHS_LENGTH)))) {
            @unlink($path);
            return null;
        }
        @touch($path);
        ['graph' => $graphLength, 'functions' => $functionsLength] = unpack('Pgraph/Pfunctions', $footer);
        $graph = stream_get_contents($file, $graphLength, $bodyLength - $graphLength - $functionsLength);
        $functions = stream_get_contents($file, $functionsLength, $bodyLength - $functionsLength);

        return ScriptArchive::unpack($source, $graph, $functions, $file);
    }

    public function write(string $source, CodeObject $code): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true)) {
            return;
        }
        if (self::writeFile($this->fileOf($source), $code) && strlen($source) >= self::SIMILAR_LENGTH) {
            $this->writeSource($source);
        }
    }

    public static function writeFile(string $path, CodeObject $code): bool
    {
        $temporary = dirname($path) . '/' . bin2hex(random_bytes(8)) . '.partial';
        $file = @fopen($temporary, 'w+b');
        if ($file === false) {
            return false;
        }
        $graph = ScriptArchive::pack($code);
        $functions = $code->literal->source->storedFunctions();
        $code->storage->copyTo($file);
        $lengths = pack('P2', strlen($graph), strlen($functions));
        $bodyLength = $code->storage->length + strlen($graph) + strlen($functions);
        $isWritten = @fwrite($file, $graph) === strlen($graph) && @fwrite($file, $functions) === strlen($functions) && ftell($file) === $bodyLength;
        $footer = $isWritten ? $lengths . self::checksum($file, $bodyLength, $lengths) : '';
        $isWritten = $isWritten && fseek($file, $bodyLength) === 0 && @fwrite($file, $footer) === self::FOOTER_LENGTH;
        fclose($file);
        if (!$isWritten || !@rename($temporary, $path)) {
            @unlink($temporary);

            return false;
        }

        return true;
    }

    private function writeSource(string $source): void
    {
        $temporary = $this->directory . '/' . bin2hex(random_bytes(8)) . '.partial';
        if (@file_put_contents($temporary, hash('sha256', $source, true) . $source) !== strlen($source) + 32 || !@rename($temporary, $this->fileOfSimilar($source))) {
            @unlink($temporary);
        }
    }

    /** @return ?string the source stored last among those that look like the given one from afar */
    public function similarSource(string $source): ?string
    {
        $path = strlen($source) >= self::SIMILAR_LENGTH ? $this->fileOfSimilar($source) : '';
        $content = is_file($path) ? (string) @file_get_contents($path) : '';
        $known = substr($content, 32);
        if ($known === '' || !is_file($this->fileOf($known)) || !hash_equals(substr($content, 0, 32), hash('sha256', $known, true))) {
            return null;
        }
        @touch($path);

        return $known;
    }

    /** @param resource $file */
    private static function checksum($file, int $length, string $lengths): string
    {
        $context = hash_init('sha256');
        fseek($file, 0);
        hash_update_stream($context, $file, $length);
        hash_update($context, $lengths);

        return hash_final($context, true);
    }

    private function fileOf(string $source): string
    {
        $this->version ??= self::engineVersion();

        return $this->directory . '/' . hash('sha256', $this->version . $source) . self::EXTENSION;
    }

    private function fileOfSimilar(string $source): string
    {
        $this->version ??= self::engineVersion();
        $traits = [$this->version, substr_count($source, "\n"), substr($source, 0, self::START_LENGTH)];

        return $this->directory . '/' . hash('sha256', implode("\0", $traits)) . self::SOURCE_EXTENSION;
    }

    public function discardOldest(): void
    {
        $ages = [];
        foreach ([...glob($this->directory . '/*' . self::EXTENSION), ...glob($this->directory . '/*' . self::SOURCE_EXTENSION)] as $file) {
            $ages[$file] = (int) @filemtime($file);
        }
        arsort($ages);
        $total = 0;
        foreach (array_keys($ages) as $file) {
            $total += (int) @filesize($file);
            if ($total > self::MAX_BYTES) {
                @unlink($file);
            }
        }
    }
}
