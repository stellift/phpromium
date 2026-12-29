<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Cache;

use Phpromium\Js\Bytecode\CodeObject;

final class BytecodeStorage
{
    private const MAX_BYTES_IN_MEMORY = 1024 * 1024;

    public int $length = 0;
    public int $addedCount = 0;
    private int $savedLength = 0;
    /** @var list<CodeObject> */
    private array $loaded = [];
    /** @var ?resource */
    private $saved = null;
    /** @var ?resource */
    private $added = null;

    /** @param resource $file */
    public function attach($file): void
    {
        $this->saved = $file;
        $this->savedLength = $this->length;
    }

    public function track(CodeObject $code): void
    {
        $this->loaded[] = $code;
    }

    public function releaseUnusedInstructions(): void
    {
        $this->loaded = array_values(array_filter($this->loaded, static fn(CodeObject $code) => !$code->releaseUnusedInstructions()));
    }

    public function append(string $bytecode): StoredBytecode
    {
        $this->added ??= fopen('php://temp/maxmemory:' . self::MAX_BYTES_IN_MEMORY, 'w+b');
        fseek($this->added, 0, SEEK_END);
        fwrite($this->added, $bytecode);
        $stored = new StoredBytecode($this, $this->length, strlen($bytecode));
        $this->length += strlen($bytecode);
        $this->addedCount++;

        return $stored;
    }

    public function read(int $offset, int $length): string
    {
        return $offset < $this->savedLength
            ? stream_get_contents($this->saved, $length, $offset)
            : stream_get_contents($this->added, $length, $offset - $this->savedLength);
    }

    /** @param resource $target */
    public function copyTo($target): void
    {
        if ($this->saved !== null) {
            rewind($this->saved);
            stream_copy_to_stream($this->saved, $target, $this->savedLength);
        }
        if ($this->added !== null) {
            rewind($this->added);
            stream_copy_to_stream($this->added, $target);
        }
    }

    public function growth(): float
    {
        return $this->savedLength === 0 ? INF : ($this->length - $this->savedLength) / $this->savedLength;
    }

    public function __serialize(): array
    {
        return [$this->length];
    }

    public function __unserialize(array $data): void
    {
        [$this->length] = $data;
    }
}
