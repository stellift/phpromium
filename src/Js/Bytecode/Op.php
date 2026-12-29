<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode;

use ReflectionClass;

final class Op
{
    public const LOAD_CONST = 0;
    public const MOVE = 1;
    public const LOAD_GLOBAL = 2;
    public const STORE_GLOBAL = 3;
    public const TYPEOF_GLOBAL = 4;
    public const LOAD_SCOPED = 5;
    public const STORE_SCOPED = 6;
    public const CHECK_INITIALIZED = 7;
    public const LOAD_THIS = 8;
    public const LOAD_ARGUMENTS = 9;
    public const LOAD_REST = 10;
    public const LOAD_NEW_TARGET = 11;
    public const LOAD_HOME_OBJECT = 12;
    public const LOAD_CALLEE = 13;
    public const LOAD_EXCEPTION = 14;

    public const PUSH_SCOPE = 15;
    public const POP_SCOPE = 16;
    public const CLONE_SCOPE = 17;
    public const SAVE_SCOPE = 18;
    public const RESTORE_SCOPE = 19;

    public const ADD = 20;
    public const SUB = 21;
    public const MUL = 22;
    public const DIV = 23;
    public const MOD = 24;
    public const EXP = 25;
    public const BIT_AND = 26;
    public const BIT_OR = 27;
    public const BIT_XOR = 28;
    public const SHIFT_LEFT = 29;
    public const SHIFT_RIGHT = 30;
    public const SHIFT_RIGHT_UNSIGNED = 31;

    public const EQUAL = 32;
    public const NOT_EQUAL = 33;
    public const STRICT_EQUAL = 34;
    public const STRICT_NOT_EQUAL = 35;
    public const LESS = 36;
    public const LESS_EQUAL = 37;
    public const GREATER = 38;
    public const GREATER_EQUAL = 39;
    public const INSTANCE_OF = 40;
    public const IN = 41;

    public const INCREMENT = 42;
    public const DECREMENT = 43;
    public const NEGATE = 44;
    public const TO_NUMBER = 45;
    public const NOT = 46;
    public const BIT_NOT = 47;
    public const TYPEOF = 48;

    public const JUMP = 49;
    public const JUMP_IF_TRUE = 50;
    public const JUMP_IF_FALSE = 51;
    public const JUMP_IF_NULLISH = 52;
    public const JUMP_IF_DEFINED = 53;
    public const JUMP_LOOP = 54;

    public const GET_NAMED = 55;
    public const SET_NAMED = 56;
    public const GET_KEYED = 57;
    public const SET_KEYED = 58;
    public const DELETE_KEYED = 59;
    public const GET_SUPER = 60;
    public const REQUIRE_OBJECT = 61;

    public const CALL = 62;
    public const CALL_SPREAD = 63;
    public const CONSTRUCT = 64;
    public const CONSTRUCT_SPREAD = 65;
    public const SUPER_CALL = 66;
    public const CONSTRUCT_RESULT = 67;

    public const NEW_OBJECT = 68;
    public const NEW_ARRAY = 69;
    public const ARRAY_PUSH = 70;
    public const ARRAY_SPREAD = 71;
    public const DEFINE_FIELD = 72;
    public const DEFINE_METHOD = 73;
    public const DEFINE_GETTER = 74;
    public const DEFINE_SETTER = 75;
    public const COPY_PROPERTIES = 76;
    public const NEW_REGEXP = 77;
    public const NEW_FUNCTION = 78;
    public const NEW_CLASS = 79;
    public const TEMPLATE_OBJECT = 80;
    public const CONCAT = 81;

    public const GET_ITERATOR = 82;
    public const GET_KEYS_ITERATOR = 83;
    public const ITERATOR_NEXT = 84;
    public const ITERATOR_CLOSE = 85;

    public const RETURN = 86;
    public const THROW = 87;
    public const THROW_CONST_ASSIGN = 88;
    public const SET_HANDLER = 89;
    public const YIELD = 90;
    public const YIELD_DELEGATE = 91;
    public const AWAIT = 92;
    public const DECLARE_GLOBAL = 93;

    public const SUPER_CALL_SPREAD = 94;
    public const HAS_BINDING = 95;
    public const NEW_BIGINT = 96;

    public const TO_OBJECT = 97;

    public const ASYNC_YIELD = 98;
    public const ASYNC_YIELD_DELEGATE = 99;
    public const GET_ASYNC_ITERATOR = 100;
    public const ASYNC_ITERATOR_NEXT = 101;
    public const UNPACK_ITERATOR_RESULT = 102;
    public const ASYNC_ITERATOR_CLOSE = 103;
    public const RETHROW_RETURN = 104;

    public const NEW_LITERAL = 105;

    public const APPEND_HOLE = 106;

    public const INSTANTIATE_TEMPLATE = 107;

    public static function name(int $op): string
    {
        static $names;
        $names ??= array_flip((new ReflectionClass(self::class))->getConstants());

        return $names[$op];
    }
}
