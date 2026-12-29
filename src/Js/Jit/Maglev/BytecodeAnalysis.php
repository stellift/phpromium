<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Bytecode\Feedback;
use Phpromium\Js\Bytecode\Op;
use Phpromium\Js\Jit\Codegen\TaggedValue;

final class BytecodeAnalysis
{
    private const LOADS = [Op::LOAD_CONST, Op::LOAD_GLOBAL, Op::LOAD_SCOPED];
    private const CONDITIONAL_JUMPS = [Op::JUMP_IF_TRUE, Op::JUMP_IF_FALSE, Op::JUMP_IF_NULLISH, Op::JUMP_IF_DEFINED];
    private const SUPPORTED = [
        ...self::LOADS, ...self::CONDITIONAL_JUMPS, Op::MOVE, Op::CHECK_INITIALIZED,
        Op::ADD, Op::SUB, Op::MUL, Op::DIV, Op::MOD, Op::BIT_AND, Op::BIT_OR, Op::BIT_XOR,
        Op::SHIFT_LEFT, Op::SHIFT_RIGHT, Op::SHIFT_RIGHT_UNSIGNED,
        Op::EQUAL, Op::NOT_EQUAL, Op::STRICT_EQUAL, Op::STRICT_NOT_EQUAL,
        Op::LESS, Op::LESS_EQUAL, Op::GREATER, Op::GREATER_EQUAL,
        Op::INCREMENT, Op::DECREMENT, Op::NEGATE, Op::TO_NUMBER, Op::NOT, Op::BIT_NOT,
        Op::JUMP, Op::JUMP_LOOP, Op::CALL, Op::RETURN,
    ];
    private const MAX_INSTRUCTIONS = 2000;

    /** @var array<int,array<int,true>> */
    public readonly array $loopAssignments;
    /** @var array<int,int> */
    private readonly array $loopEnds;
    /** @var array<int,array<int,true>> */
    private array $liveIn = [];

    public function __construct(CodeObject $code)
    {
        $this->loopEnds = self::findLoopEnds($code->instructions);
        $this->loopAssignments = self::findLoops($code->instructions);
        $this->computeLiveness($code->instructions);
    }

    public static function isSupported(CodeObject $code): bool
    {
        $literal = $code->literal;
        if ($literal->isGenerator || $literal->isAsync || $literal->isClassConstructor()) {
            return false;
        }
        $code->ensureBytecode();
        $loops = array_column(array_filter($code->instructions, static fn(array $instruction) => $instruction[0] === Op::JUMP_LOOP), 1);

        return count($code->instructions) <= self::MAX_INSTRUCTIONS
            && count($loops) === count(array_unique($loops))
            && array_all($code->instructions, self::isSupportedInstruction(...))
            && array_all($code->constants, static fn(mixed $constant) => TaggedValue::encode($constant) !== null);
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

    private static function isSupportedInstruction(array $instruction): bool
    {
        return in_array($instruction[0], self::SUPPORTED, true)
            && ($instruction[0] !== Op::LOAD_CONST || TaggedValue::encode($instruction[2]) !== null);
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
    private static function findLoops(array $instructions): array
    {
        $loops = [];
        foreach ($instructions as $end => $instruction) {
            if ($instruction[0] !== Op::JUMP_LOOP) {
                continue;
            }
            $assigned = [];
            for ($pc = $instruction[1]; $pc < $end; $pc++) {
                $written = self::written($instructions[$pc]);
                if ($written !== null) {
                    $assigned[$written] = true;
                }
            }
            $loops[$instruction[1]] = $assigned;
        }

        return $loops;
    }

    private function computeLiveness(array $instructions): void
    {
        $this->liveIn = array_fill(0, count($instructions) + 1, []);
        do {
            $hasChanged = false;
            for ($pc = count($instructions) - 1; $pc >= 0; $pc--) {
                $live = $this->liveBefore($pc, $instructions[$pc]);
                $hasChanged = $hasChanged || count($live) !== count($this->liveIn[$pc]);
                $this->liveIn[$pc] = $live;
            }
        } while ($hasChanged);
    }

    /** @return array<int,true> */
    private function liveBefore(int $pc, array $instruction): array
    {
        $live = [];
        foreach (self::successors($pc, $instruction) as $successor) {
            $live += $this->liveIn[$successor];
        }
        $written = self::written($instruction);
        if ($written !== null) {
            unset($live[$written]);
        }

        return $live + array_fill_keys(self::read($instruction), true);
    }

    /** @return list<int> */
    private static function successors(int $pc, array $instruction): array
    {
        return match (true) {
            $instruction[0] === Op::RETURN => [],
            $instruction[0] === Op::JUMP, $instruction[0] === Op::JUMP_LOOP => [$instruction[1]],
            in_array($instruction[0], self::CONDITIONAL_JUMPS, true) => [$pc + 1, $instruction[2]],
            default => [$pc + 1],
        };
    }

    /** @return list<int> */
    private static function read(array $instruction): array
    {
        [$op, $a, $b, $c, $d] = $instruction;

        return match (true) {
            in_array($op, self::LOADS, true), $op === Op::JUMP, $op === Op::JUMP_LOOP => [],
            $op === Op::CHECK_INITIALIZED, $op === Op::RETURN, in_array($op, self::CONDITIONAL_JUMPS, true) => [$a],
            $op === Op::CALL => [$b, $c, ...$d],
            $op >= Op::ADD && $op <= Op::GREATER_EQUAL => [$b, $c],
            default => [$b],
        };
    }

    private static function written(array $instruction): ?int
    {
        $isRead = in_array($instruction[0], [Op::CHECK_INITIALIZED, Op::RETURN, Op::JUMP, Op::JUMP_LOOP, ...self::CONDITIONAL_JUMPS], true);

        return $isRead ? null : $instruction[1];
    }
}
