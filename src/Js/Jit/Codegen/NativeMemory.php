<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use FFI;
use FFI\CData;
use RuntimeException;

final class NativeMemory
{
    private const READ_WRITE = 3;
    private const READ_EXECUTE = 5;
    private const PRIVATE_ANONYMOUS = 0x22;
    private const MAP_FAILED = -1;
    private const DECLARATIONS = <<<'C'
        void *mmap(void *address, size_t length, int protection, int flags, int file, long offset);
        int mprotect(void *address, size_t length, int protection);
        int munmap(void *address, size_t length);
        C;

    private readonly FFI $ffi;
    /** @var list<array{CData,int}> */
    private array $blocks = [];

    public function __construct()
    {
        $this->ffi = FFI::cdef(self::DECLARATIONS, 'libc.so.6');
    }

    public function map(int $size): CData
    {
        $block = $this->ffi->mmap(null, $size, self::READ_WRITE, self::PRIVATE_ANONYMOUS, -1, 0);
        if ($this->addressOf($block) === self::MAP_FAILED) {
            throw new RuntimeException('mmap failed');
        }

        $this->blocks[] = [$block, $size];

        return $this->ffi->cast('uint8_t *', $block);
    }

    public function __destruct()
    {
        foreach ($this->blocks as [$block, $size]) {
            $this->ffi->munmap($block, $size);
        }
    }

    public function addressOf(CData $pointer): int
    {
        return $this->ffi->cast('intptr_t', $pointer)->cdata;
    }

    public function wordsAt(CData $pointer): CData
    {
        return $this->ffi->cast('int64_t *', $pointer);
    }

    public function functionAt(CData $pointer, string $type): CData
    {
        return $this->ffi->cast($type, $pointer);
    }

    public function makeWritable(CData $pointer, int $size): void
    {
        $this->protect($pointer, $size, self::READ_WRITE);
    }

    public function makeExecutable(CData $pointer, int $size): void
    {
        $this->protect($pointer, $size, self::READ_EXECUTE);
    }

    private function protect(CData $pointer, int $size, int $protection): void
    {
        if ($this->ffi->mprotect($pointer, $size, $protection) !== 0) {
            throw new RuntimeException('mprotect failed');
        }
    }
}
