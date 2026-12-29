<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode;

final class Operands
{
    public const JUMP_TARGET = [
        Op::JUMP => 1, Op::JUMP_LOOP => 1, Op::SET_HANDLER => 1, Op::JUMP_IF_TRUE => 2, Op::JUMP_IF_FALSE => 2,
        Op::JUMP_IF_NULLISH => 2, Op::JUMP_IF_DEFINED => 2, Op::ITERATOR_NEXT => 3, Op::UNPACK_ITERATOR_RESULT => 3,
    ];
    public const ENDS_FLOW = [Op::JUMP => true, Op::JUMP_LOOP => true, Op::RETURN => true, Op::THROW => true];
    private const WRITES_NOTHING = [
        Op::STORE_GLOBAL => true, Op::STORE_SCOPED => true, Op::CHECK_INITIALIZED => true, Op::PUSH_SCOPE => true, Op::POP_SCOPE => true,
        Op::CLONE_SCOPE => true, Op::RESTORE_SCOPE => true, Op::JUMP => true, Op::JUMP_IF_TRUE => true, Op::JUMP_IF_FALSE => true,
        Op::JUMP_IF_NULLISH => true, Op::JUMP_IF_DEFINED => true, Op::JUMP_LOOP => true, Op::SET_NAMED => true, Op::SET_KEYED => true,
        Op::REQUIRE_OBJECT => true, Op::ARRAY_PUSH => true, Op::ARRAY_SPREAD => true, Op::DEFINE_FIELD => true, Op::DEFINE_METHOD => true,
        Op::DEFINE_GETTER => true, Op::DEFINE_SETTER => true, Op::COPY_PROPERTIES => true, Op::ITERATOR_CLOSE => true, Op::RETURN => true,
        Op::THROW => true, Op::THROW_CONST_ASSIGN => true, Op::SET_HANDLER => true, Op::DECLARE_GLOBAL => true, Op::RETHROW_RETURN => true,
        Op::APPEND_HOLE => true,
    ];
    private const NOTHING = [
        Op::LOAD_CONST, Op::LOAD_GLOBAL, Op::TYPEOF_GLOBAL, Op::LOAD_SCOPED, Op::LOAD_THIS, Op::LOAD_ARGUMENTS, Op::LOAD_REST,
        Op::LOAD_NEW_TARGET, Op::LOAD_HOME_OBJECT, Op::LOAD_CALLEE, Op::LOAD_EXCEPTION, Op::PUSH_SCOPE, Op::POP_SCOPE, Op::CLONE_SCOPE,
        Op::SAVE_SCOPE, Op::JUMP, Op::JUMP_LOOP, Op::NEW_OBJECT, Op::NEW_REGEXP, Op::TEMPLATE_OBJECT, Op::THROW_CONST_ASSIGN,
        Op::SET_HANDLER, Op::DECLARE_GLOBAL, Op::NEW_BIGINT, Op::INSTANTIATE_TEMPLATE,
    ];
    private const FIRST = [
        Op::CHECK_INITIALIZED, Op::RESTORE_SCOPE, Op::JUMP_IF_TRUE, Op::JUMP_IF_FALSE, Op::JUMP_IF_NULLISH, Op::JUMP_IF_DEFINED,
        Op::REQUIRE_OBJECT, Op::ITERATOR_CLOSE, Op::RETURN, Op::THROW, Op::RETHROW_RETURN, Op::APPEND_HOLE,
    ];
    private const SECOND = [
        Op::MOVE, Op::STORE_GLOBAL, Op::INCREMENT, Op::DECREMENT, Op::NEGATE, Op::TO_NUMBER, Op::NOT, Op::BIT_NOT, Op::TYPEOF,
        Op::GET_NAMED, Op::NEW_ARRAY, Op::CONCAT, Op::GET_ITERATOR, Op::GET_KEYS_ITERATOR, Op::ITERATOR_NEXT, Op::YIELD, Op::YIELD_DELEGATE,
        Op::AWAIT, Op::HAS_BINDING, Op::TO_OBJECT, Op::ASYNC_YIELD, Op::ASYNC_YIELD_DELEGATE, Op::GET_ASYNC_ITERATOR, Op::ASYNC_ITERATOR_NEXT,
        Op::UNPACK_ITERATOR_RESULT, Op::ASYNC_ITERATOR_CLOSE,
    ];
    private const OTHERS = [
        Op::STORE_SCOPED => [3], Op::NEW_FUNCTION => [3], Op::NEW_CLASS => [3], Op::NEW_LITERAL => [3],
        Op::SET_NAMED => [1, 3], Op::ARRAY_PUSH => [1, 2], Op::ARRAY_SPREAD => [1, 2],
        Op::SET_KEYED => [1, 2, 3], Op::DEFINE_FIELD => [1, 2, 3], Op::DEFINE_METHOD => [1, 2, 3], Op::DEFINE_GETTER => [1, 2, 3],
        Op::DEFINE_SETTER => [1, 2, 3], Op::COPY_PROPERTIES => [1, 2, 3],
        Op::CALL => [2, 3, 4], Op::CALL_SPREAD => [2, 3, 4], Op::GET_SUPER => [2, 3, 4], Op::SUPER_CALL => [2, 3, 4], Op::SUPER_CALL_SPREAD => [2, 3, 4],
    ];

    /** @var ?array<int,list<int>> */
    private static ?array $reads = null;

    /** @return array<int,list<int>> positions of the operands that hold one register or a list of them */
    public static function reads(): array
    {
        return self::$reads ??= self::OTHERS
            + array_fill_keys(self::NOTHING, [])
            + array_fill_keys(self::FIRST, [1])
            + array_fill_keys(self::SECOND, [2])
            + array_fill(0, Op::INSTANTIATE_TEMPLATE + 1, [2, 3]);
    }

    public static function written(array $instruction): ?int
    {
        return isset(self::WRITES_NOTHING[$instruction[0]]) ? null : $instruction[1];
    }
}
