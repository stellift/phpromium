<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use FFI;
use FFI\CData;
use RuntimeException;

final class CodeSpace
{
    private const SIZE = 0x100_0000;
    private const PAGE_SIZE = 4096;
    private const ALIGNMENT = 32;

    private readonly CData $base;
    private readonly int $address;
    private int $used = 0;

    public function __construct(private readonly NativeMemory $memory)
    {
        $this->base = $memory->map(self::SIZE);
        $this->address = $memory->addressOf($this->base);
        $memory->makeExecutable($this->base, self::SIZE);
    }

    public function install(string $code): int
    {
        $size = strlen($code);
        if ($this->used + $size > self::SIZE) {
            throw new RuntimeException('Code space exhausted');
        }
        $offset = $this->used;
        $firstPage = $offset & -self::PAGE_SIZE;
        $length = ($offset + $size - $firstPage + self::PAGE_SIZE - 1) & -self::PAGE_SIZE;
        $this->memory->makeWritable($this->base + $firstPage, $length);
        FFI::memcpy($this->base + $offset, $code, $size);
        $this->memory->makeExecutable($this->base + $firstPage, $length);
        $this->used = ($offset + $size + self::ALIGNMENT - 1) & -self::ALIGNMENT;

        return $this->address + $offset;
    }

    public function functionAt(int $address, string $type): CData
    {
        return $this->memory->functionAt($this->base + ($address - $this->address), $type);
    }
}
