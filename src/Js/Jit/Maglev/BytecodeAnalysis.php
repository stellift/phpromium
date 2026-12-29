<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Bytecode\Feedback;
use Phpromium\Js\Bytecode\Op;
use Phpromium\Js\Bytecode\Operands;
use Phpromium\Js\Frame;
use Phpromium\Js\Syntax\FunctionLiteral;
use UnitEnum;

final class BytecodeAnalysis
{
    private const CONDITIONAL_JUMPS = [Op::JUMP_IF_TRUE, Op::JUMP_IF_FALSE, Op::JUMP_IF_NULLISH, Op::JUMP_IF_DEFINED];
    private const SPECIALIZABLE = [
        ...self::CONDITIONAL_JUMPS, Op::LOAD_CONST, Op::LOAD_GLOBAL, Op::LOAD_SCOPED, Op::MOVE, Op::CHECK_INITIALIZED,
        Op::ADD, Op::SUB, Op::MUL, Op::DIV, Op::MOD, Op::BIT_AND, Op::BIT_OR, Op::BIT_XOR,
        Op::SHIFT_LEFT, Op::SHIFT_RIGHT, Op::SHIFT_RIGHT_UNSIGNED,
        Op::EQUAL, Op::NOT_EQUAL, Op::STRICT_EQUAL, Op::STRICT_NOT_EQUAL,
        Op::LESS, Op::LESS_EQUAL, Op::GREATER, Op::GREATER_EQUAL,
        Op::INCREMENT, Op::DECREMENT, Op::NEGATE, Op::TO_NUMBER, Op::NOT, Op::BIT_NOT,
        Op::JUMP, Op::JUMP_LOOP, Op::CALL, Op::RETURN,
    ];
    private const GENERIC = [
        Op::STORE_GLOBAL, Op::TYPEOF_GLOBAL, Op::STORE_SCOPED, Op::LOAD_THIS, Op::LOAD_HOME_OBJECT, Op::LOAD_CALLEE,
        Op::PUSH_SCOPE, Op::POP_SCOPE, Op::CLONE_SCOPE, Op::SAVE_SCOPE, Op::RESTORE_SCOPE,
        Op::EXP, Op::INSTANCE_OF, Op::IN, Op::TYPEOF, Op::GET_NAMED, Op::SET_NAMED, Op::GET_KEYED, Op::SET_KEYED, Op::DELETE_KEYED,
        Op::GET_SUPER, Op::REQUIRE_OBJECT, Op::CALL_SPREAD, Op::CONSTRUCT, Op::CONSTRUCT_SPREAD,
        Op::NEW_OBJECT, Op::NEW_ARRAY, Op::ARRAY_PUSH, Op::ARRAY_SPREAD, Op::APPEND_HOLE, Op::DEFINE_FIELD, Op::DEFINE_METHOD,
        Op::DEFINE_GETTER, Op::DEFINE_SETTER, Op::COPY_PROPERTIES, Op::NEW_REGEXP, Op::NEW_FUNCTION, Op::NEW_CLASS, Op::TEMPLATE_OBJECT,
        Op::CONCAT, Op::GET_ITERATOR, Op::GET_KEYS_ITERATOR, Op::ITERATOR_NEXT, Op::ITERATOR_CLOSE, Op::THROW, Op::THROW_CONST_ASSIGN,
        Op::LOAD_ARGUMENTS, Op::LOAD_REST, Op::SET_HANDLER, Op::LOAD_EXCEPTION, Op::HAS_BINDING, Op::NEW_BIGINT, Op::TO_OBJECT, Op::NEW_LITERAL, Op::INSTANTIATE_TEMPLATE,
    ];
    private const DERIVED_CONSTRUCTOR = [Op::LOAD_NEW_TARGET, Op::SUPER_CALL, Op::SUPER_CALL_SPREAD, Op::CONSTRUCT_RESULT];
    private const READS_SCOPE = [
        Op::LOAD_SCOPED => true, Op::STORE_SCOPED => true, Op::PUSH_SCOPE => true, Op::POP_SCOPE => true, Op::CLONE_SCOPE => true,
        Op::SAVE_SCOPE => true, Op::NEW_FUNCTION => true, Op::NEW_CLASS => true,
    ];
    private const WRITES_SCOPE = [Op::PUSH_SCOPE => true, Op::POP_SCOPE => true, Op::CLONE_SCOPE => true, Op::RESTORE_SCOPE => true];
    private const MAX_INSTRUCTIONS = 2000;

    /** @var array<int,array<int,true>> */
    public readonly array $loopAssignments;
    /** @var array<int,int> */
    private readonly array $loopEnds;
    /** @var array<int,array<int,true>> */
    private array $liveIn = [];
    /** @var array<int,array<int,true>> */
    private array $read = [];
    /** @var array<int,array<int,true>> */
    private array $written = [];
    /** @var array<int,list<int>> */
    private array $successors = [];
    /** @var array<int,int> */
    private array $handlers = [];
    public readonly int $scopeRegister;

    public function __construct(CodeObject $code, private readonly bool $tracksScope)
    {
        $this->scopeRegister = $code->registerCount + 1;
        foreach ($code->instructions as $pc => $instruction) {
            $this->describe($pc, $instruction);
        }
        $this->findHandlers($code->instructions);
        $this->loopEnds = self::findLoopEnds($code->instructions);
        $this->loopAssignments = $this->findLoops($code->instructions);
        $this->computeLiveness();
    }

    public static function isSupported(CodeObject $code): bool
    {
        $literal = $code->literal;
        if ($literal->isGenerator || $literal->isAsync) {
            return false;
        }
        $code->ensureBytecode();
        $loops = array_column(array_filter($code->instructions, static fn(array $instruction) => $instruction[0] === Op::JUMP_LOOP), 1);

        return count($code->instructions) <= self::MAX_INSTRUCTIONS
            && count($loops) === count(array_unique($loops))
            && self::usesOnly($code, [...self::SPECIALIZABLE, ...self::GENERIC, ...($literal->kind === FunctionLiteral::DERIVED_CONSTRUCTOR ? self::DERIVED_CONSTRUCTOR : [])]);
    }

    public static function isSpecializable(CodeObject $code): bool
    {
        $isPrimitive = static fn(mixed $constant) => !is_string($constant) && (!is_object($constant) || $constant instanceof UnitEnum);

        return self::usesOnly($code, self::SPECIALIZABLE)
            && array_all($code->constants, $isPrimitive)
            && array_all($code->instructions, static fn(array $instruction) => $instruction[0] !== Op::LOAD_CONST || $isPrimitive($instruction[2]));
    }

    /** @param list<int> $operations */
    private static function usesOnly(CodeObject $code, array $operations): bool
    {
        return array_diff(array_column($code->instructions, 0), $operations) === [];
    }

    public static function hasFeedback(CodeObject $code): bool
    {
        return array_any($code->feedback, static fn(int $feedback) => $feedback !== Feedback::NONE)
            || !array_any($code->instructions, static fn(array $instruction) => $instruction[0] >= Op::ADD && $instruction[0] <= Op::BIT_NOT);
    }

    public static function hasLoopOrCall(CodeObject $code): bool
    {
        return array_any($code->instructions, static fn(array $instruction) => $instruction[0] === Op::JUMP_LOOP || $instruction[0] === Op::CALL);
    }

    /** @return array<int,true> */
    public function liveIn(int $pc): array
    {
        return $this->liveIn[$pc];
    }

    public function loopSize(int $header): int
    {
        return $this->loopEnds[$header] - $header;
    }

    public function isInnermostLoop(int $header): bool
    {
        return !array_any($this->loopEnds, fn(int $end, int $start) => $start > $header && $start < $this->loopEnds[$header]);
    }

    /** @return array<int,int> */
    private static function findLoopEnds(array $instructions): array
    {
        $jumps = array_filter($instructions, static fn(array $instruction) => $instruction[0] === Op::JUMP_LOOP);

        return array_combine(array_column($jumps, 1), array_keys($jumps));
    }

    /** @return array<int,array<int,true>> */
    private function findLoops(array $instructions): array
    {
        $loops = [];
        foreach ($instructions as $end => $instruction) {
            if ($instruction[0] === Op::JUMP_LOOP) {
                $loops[$instruction[1]] = array_replace(...array_slice($this->written, $instruction[1], $end - $instruction[1] + 1));
            }
        }

        return $loops;
    }

    private function describe(int $pc, array $instruction): void
    {
        $operation = $instruction[0];
        $read = $this->tracksScope && isset(self::READS_SCOPE[$operation]) ? [$this->scopeRegister] : [];
        foreach (Operands::reads()[$operation] as $position) {
            $operand = $instruction[$position];
            array_push($read, ...(is_array($operand) ? $operand : ($operand === null ? [] : [$operand])));
        }
        $written = Operands::written($instruction);
        $this->read[$pc] = array_fill_keys($read, true);
        $this->written[$pc] = ($written === null ? [] : [$written => true]) + (isset(self::WRITES_SCOPE[$operation]) ? [$this->scopeRegister => true] : []);
        $target = $operation !== Op::SET_HANDLER && isset(Operands::JUMP_TARGET[$operation]) ? [$instruction[Operands::JUMP_TARGET[$operation]]] : [];
        $this->successors[$pc] = isset(Operands::ENDS_FLOW[$operation]) ? $target : [$pc + 1, ...$target];
    }

    /** @param list<array> $instructions */
    private function findHandlers(array $instructions): void
    {
        $pending = [0 => Frame::NO_HANDLER];
        while ($pending !== []) {
            $pc = array_key_last($pending);
            $handler = array_pop($pending);
            if (isset($this->handlers[$pc]) || !isset($instructions[$pc])) {
                continue;
            }
            $this->handlers[$pc] = $handler;
            if ($instructions[$pc][0] === Op::SET_HANDLER) {
                $handler = $instructions[$pc][1];
                $pending += $handler === Frame::NO_HANDLER ? [] : [$handler => $handler];
            }
            foreach ($this->successors[$pc] as $successor) {
                $pending[$successor] ??= $handler;
            }
        }
    }

    public function handlerAt(int $pc): int
    {
        return $this->handlers[$pc] ?? Frame::NO_HANDLER;
    }

    /** @return array<int,true> */
    public function liveInHandler(int $pc): array
    {
        return $this->liveIn[$this->handlerAt($pc)] ?? [];
    }

    private function computeLiveness(): void
    {
        $this->liveIn = array_fill(0, count($this->successors) + 1, []);
        do {
            $hasChanged = false;
            for ($pc = count($this->successors) - 1; $pc >= 0; $pc--) {
                $live = array_diff_key($this->liveOut($pc), $this->written[$pc]) + $this->read[$pc] + $this->liveInHandler($pc);
                $hasChanged = $hasChanged || count($live) !== count($this->liveIn[$pc]);
                $this->liveIn[$pc] = $live;
            }
        } while ($hasChanged);
    }

    public function writtenBy(int $pc): ?int
    {
        return array_key_first(array_diff_key($this->written[$pc], [$this->scopeRegister => true]));
    }

    /** @return array<int,true> */
    public function liveOut(int $pc): array
    {
        $live = [];
        foreach ($this->successors[$pc] as $successor) {
            $live += $this->liveIn[$successor];
        }

        return $live;
    }
}
