<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use FFI\CData;

final class IsolateData
{
    public const REGISTERS = 0;
    public const DOUBLE_REGISTERS = 128;
    public const C_ENTRY_SP = 256;
    public const STACK_LIMIT = 264;
    public const INTERRUPT_BUDGET = 272;
    public const DEOPT_PC = 280;
    public const DEOPT_KIND = 288;
    public const DEOPTIMIZATION_ENTRY = 296;
    public const DOUBLE_TO_I_ENTRY = 304;
    public const ARGUMENTS = 312;
    public const MAX_ARGUMENTS = 1024;
    public const DISPATCH_TABLE = self::ARGUMENTS + self::MAX_ARGUMENTS * self::WORD;
    public const DISPATCH_TABLE_SIZE = 8192;
    public const STACK_COPY = self::DISPATCH_TABLE + self::DISPATCH_TABLE_SIZE * self::WORD;
    public const STACK_SIZE = 0x8_0000;
    public const SIZE = self::STACK_COPY + self::STACK_SIZE + 0x2_0000;
    public const WORD = 8;

    private readonly CData $words;
    public readonly int $address;

    public function __construct(private readonly NativeMemory $memory)
    {
        $block = $memory->map(self::SIZE);
        $this->address = $memory->addressOf($block);
        $this->words = $memory->wordsAt($block);
    }

    public static function field(int $offset): Operand
    {
        return new Operand(Register::ROOT, $offset);
    }

    public static function dispatchEntry(int $handle): Operand
    {
        return self::field(self::DISPATCH_TABLE + $handle * self::WORD);
    }

    public function read(int $offset): int
    {
        return $this->words[$offset >> 3];
    }

    public function write(int $offset, int $value): void
    {
        $this->words[$offset >> 3] = $value;
    }
}
