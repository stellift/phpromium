<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode;

use ReflectionClass;

/**
 * Register machine instructions: [op, a, b, c, d].
 * In the notes below, "r" is a register.
 */
final class Op
{
    // Values and variables
    public const LOAD_CONST = 0;        // a <- constant b
    public const MOVE = 1;              // a <- r b
    public const LOAD_GLOBAL = 2;       // a <- global b
    public const STORE_GLOBAL = 3;      // global a <- r b (c: must already exist)
    public const TYPEOF_GLOBAL = 4;     // a <- typeof global b
    public const LOAD_SCOPED = 5;       // a <- scope[b levels up].slot c
    public const STORE_SCOPED = 6;      // scope[a levels up].slot b <- r c
    public const CHECK_INITIALIZED = 7; // throws if r a is still in the TDZ (b: name)
    public const LOAD_THIS = 8;
    public const LOAD_ARGUMENTS = 9;
    public const LOAD_REST = 10;        // a <- arguments from index b
    public const LOAD_NEW_TARGET = 11;
    public const LOAD_HOME_OBJECT = 12;
    public const LOAD_CALLEE = 13;
    public const LOAD_EXCEPTION = 14;

    // Heap scopes
    public const PUSH_SCOPE = 15;       // a: slot count
    public const POP_SCOPE = 16;        // a: level count
    public const CLONE_SCOPE = 17;      // fresh copy per loop iteration
    public const SAVE_SCOPE = 18;       // a <- current scope
    public const RESTORE_SCOPE = 19;    // current scope <- r a

    // Arithmetic: a <- r b (op) r c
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

    // Comparisons: a <- r b (op) r c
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

    // Unary: a <- (op) r b
    public const INCREMENT = 42;
    public const DECREMENT = 43;
    public const NEGATE = 44;
    public const TO_NUMBER = 45;
    public const NOT = 46;
    public const BIT_NOT = 47;
    public const TYPEOF = 48;

    // Jumps
    public const JUMP = 49;             // a: target
    public const JUMP_IF_TRUE = 50;     // r a, b: target
    public const JUMP_IF_FALSE = 51;
    public const JUMP_IF_NULLISH = 52;
    public const JUMP_IF_DEFINED = 53;
    public const JUMP_LOOP = 54;        // backward jump: counts hotness, checks interrupts

    // Properties
    public const GET_NAMED = 55;        // a <- r b [constant c]
    public const SET_NAMED = 56;        // r a [constant b] <- r c
    public const GET_KEYED = 57;        // a <- r b [r c]
    public const SET_KEYED = 58;        // r a [r b] <- r c
    public const DELETE_KEYED = 59;     // a <- delete r b [r c]
    public const GET_SUPER = 60;        // a <- prototype of home b [r c], receiver r d
    public const REQUIRE_OBJECT = 61;   // throws if r a is null or undefined

    // Calls
    public const CALL = 62;             // a <- r b called with this = r c and registers d
    public const CALL_SPREAD = 63;      // a <- r b, this = r c, arguments in array r d
    public const CONSTRUCT = 64;        // a <- new r b (registers c)
    public const CONSTRUCT_SPREAD = 65; // a <- new r b (array r c)
    public const SUPER_CALL = 66;       // a <- super(array r b), home r c, new.target r d
    public const CONSTRUCT_RESULT = 67; // a <- r b if object, else this r c

    // Literals
    public const NEW_OBJECT = 68;
    public const NEW_ARRAY = 69;        // a <- [registers b]
    public const ARRAY_PUSH = 70;       // appends r b to r a
    public const ARRAY_SPREAD = 71;     // appends the items of r b to r a
    public const DEFINE_FIELD = 72;     // r a [r b] <- r c, bypassing setters
    public const DEFINE_METHOD = 73;    // r a [r b] <- r c, non-enumerable
    public const DEFINE_GETTER = 74;    // r a [r b], function r c, d: enumerable
    public const DEFINE_SETTER = 75;
    public const COPY_PROPERTIES = 76;  // r a <- properties of r b, except keys in registers c
    public const NEW_REGEXP = 77;       // a <- /b/c
    public const NEW_FUNCTION = 78;     // a <- child function b, home r c (or null)
    public const NEW_CLASS = 79;        // a <- child constructor b, superclass r c (or null), initializers d
    public const TEMPLATE_OBJECT = 80;  // a <- string array b with .raw c
    public const CONCAT = 81;           // a <- template from registers b

    // Iteration
    public const GET_ITERATOR = 82;     // a <- iterator of r b
    public const GET_KEYS_ITERATOR = 83;
    public const ITERATOR_NEXT = 84;    // a <- next of r b, or jumps to c
    public const ITERATOR_CLOSE = 85;

    // Control
    public const RETURN = 86;
    public const THROW = 87;
    public const THROW_CONST_ASSIGN = 88;
    public const SET_HANDLER = 89;      // a: current catch target, or -1
    public const YIELD = 90;            // a <- yield r b
    public const YIELD_DELEGATE = 91;
    public const AWAIT = 92;
    public const DECLARE_GLOBAL = 93;   // creates global a as undefined if missing

    public static function name(int $op): string
    {
        static $names;
        $names ??= array_flip((new ReflectionClass(self::class))->getConstants());

        return $names[$op];
    }
}
