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
    public const ALLOCATE = 456;
    public const CLONE_OBJECT = 464;
    public const DUPLICATE_ARRAY = 472;
    public const APPEND_ELEMENT = 480;
    public const ADD_PROPERTY = 488;
    public const NEW_ARRAY = 496;
    public const INITIALIZE_PACKED = 504;
    public const LONG_TO_STRING = 512;
    public const HASH_STRING = 520;
    public const OBJECT_PROTOTYPE = 528;
    public const JS_OBJECT_CLASS = 536;
    public const NATIVE_FUNCTION_CLASS = 544;
    public const LIST_ITERATOR_CLASS = 552;
    public const ARRAY_ITERATOR_CLASS = 560;
    public const OBJECT_BOILERPLATE = 568;
    public const GUARDED_KEYS = 576;
    public const HAS_PROXIES = 584;
    public const CHARACTERS = 592;
    public const ASCII_HASHES = 600;
    public const EMPTY_STRING = 608;
    public const PROTOTYPE_KEY = 616;
    public const TYPE_UNDEFINED = 624;
    public const TYPE_OBJECT = 632;
    public const TYPE_BOOLEAN = 640;
    public const TYPE_NUMBER = 648;
    public const TYPE_STRING = 656;
    public const TYPE_FUNCTION = 664;
    public const RANDOM_STATE_0 = 672;
    public const RANDOM_STATE_1 = 680;
    public const CONSTRUCT_METHOD = 688;
    public const ARRAY_PROTOTYPE = 696;
    public const BUILTINS = 704;
    public const MAX_BUILTINS = 80;
    public const DISPATCH_TABLE = self::BUILTINS + self::MAX_BUILTINS * self::WORD;
    public const DISPATCH_TABLE_SIZE = 8192;
    public const STACK_COPY = self::DISPATCH_TABLE + self::DISPATCH_TABLE_SIZE * self::WORD;
    public const STACK_SIZE = 0x8_0000;
    public const SIZE = self::STACK_COPY + self::STACK_SIZE + 0x2_0000;
    public const WORD = 8;
    public const ASCII_HASH_COUNT = 4096;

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
