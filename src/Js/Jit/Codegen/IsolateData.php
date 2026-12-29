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
    public const HANDLE_TOP = 312;
    public const HANDLE_BASE = 320;
    public const HANDLE_PRESSURE = 328;
    public const NULL_OBJECT = 336;
    public const HOLE_OBJECT = 344;
    public const RUNTIME_OBJECT = 352;
    public const RUNTIME_CLASS = 360;
    public const CALL_KNOWN_FUNCTION = 368;
    public const ZVAL_DESTRUCTOR = 376;
    public const ARGUMENTS_ZVAL = 384;
    public const RESULT_ZVAL = 392;
    public const STRING_PROTOTYPE = 400;
    public const CLASS_TABLE = 408;
    public const SCRIPT_FUNCTION_CLASS = 416;
    public const BIGINT_CLASS = 424;
    public const CALL_METHOD = 432;
    public const TRUTHY_METHOD = 440;
    public const CALLER_PC = 448;
    public const BUILTINS = 456;
    public const MAX_BUILTINS = 40;
    public const DISPATCH_TABLE = self::BUILTINS + self::MAX_BUILTINS * self::WORD;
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
