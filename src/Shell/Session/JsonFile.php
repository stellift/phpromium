<?php

declare(strict_types=1);

namespace Phpromium\Shell\Session;

final class JsonFile
{
    private const PRIVATE_FILE = 0o600;
    private const PRIVATE_DIRECTORY = 0o700;

    public function __construct(public readonly string $path) {}

    /** @return array<string,mixed> */
    public function read(): array
    {
        $data = json_decode((string) @file_get_contents($this->path), true);

        return is_array($data) ? $data : [];
    }

    /** @param array<string,mixed> $data */
    public function write(array $data): void
    {
        $directory = dirname($this->path);
        if (!is_dir($directory) && !@mkdir($directory, self::PRIVATE_DIRECTORY, true)) {
            return;
        }
        $temporary = "$this->path.new";
        if (@file_put_contents($temporary, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)) !== false) {
            @chmod($temporary, self::PRIVATE_FILE);
            @rename($temporary, $this->path);
        }
    }

    public function delete(): void
    {
        @unlink($this->path);
    }
}
