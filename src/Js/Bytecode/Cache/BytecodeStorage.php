<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Cache;

use Phpromium\Js\Bytecode\CodeObject;

final class BytecodeStorage
{
    private const MAX_BYTES_IN_MEMORY = 1024 * 1024;
    private const WORTHWHILE_FUNCTIONS = 20;
    private const WORTHWHILE_GROWTH = 0.02;

    public int $length = 0;
    public bool $isTemporary = false;
    private bool $isInMemory = true;
    private int $addedCount = 0;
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
        $this->added ??= fopen('php://memory', 'w+b');
        fseek($this->added, 0, SEEK_END);
        fwrite($this->added, $bytecode);
        $stored = new StoredBytecode($this, $this->length, strlen($bytecode));
        $this->length += strlen($bytecode);
        $this->addedCount++;
        $this->isInMemory && $this->length - $this->savedLength > self::MAX_BYTES_IN_MEMORY && $this->moveToFile();

        return $stored;
    }

    private function moveToFile(): void
    {
        $file = TemporaryFiles::open();
        rewind($this->added);
        stream_copy_to_stream($this->added, $file);
        fclose($this->added);
        $this->added = $file;
        $this->isInMemory = false;
    }

    public function read(int $offset, int $length): string
    {
        return $offset < $this->savedLength
            ? stream_get_contents($this->saved, $length, $offset)
            : stream_get_contents($this->added, $length, $offset - $this->savedLength);
    }

    public function bytes(): string
    {
        return $this->read(0, $this->length);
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

    public function isWorthSaving(): bool
    {
        return $this->savedLength === 0 || $this->isTemporary
            ? $this->length > 0
            : $this->addedCount >= self::WORTHWHILE_FUNCTIONS && $this->length - $this->savedLength >= $this->savedLength * self::WORTHWHILE_GROWTH;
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
