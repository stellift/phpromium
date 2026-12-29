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
        $state = PHP_VERSION;
        foreach (['Bytecode', 'Bytecode/Cache', 'Syntax', 'Runtime'] as $directory) {
            foreach (glob("$root/$directory/*.php") as $file) {
                $state .= $file . filemtime($file) . filesize($file);
            }
        }

        return hash('sha256', $state);
    }

    public function read(string $source): ?CodeObject
    {
        $path = $this->fileOf($source);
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
        $temporary = $this->directory . '/' . bin2hex(random_bytes(8)) . '.partial';
        $file = @fopen($temporary, 'w+b');
        if ($file === false) {
            return;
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
        if (!$isWritten || !@rename($temporary, $this->fileOf($source))) {
            @unlink($temporary);
            return;
        }
        $this->discardOldest();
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

    private function discardOldest(): void
    {
        $ages = [];
        foreach (glob($this->directory . '/*' . self::EXTENSION) as $file) {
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
