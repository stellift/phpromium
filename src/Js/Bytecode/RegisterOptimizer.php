<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode;

use Phpromium\Js\Runtime\Hole;

final class RegisterOptimizer
{
    private const MAX_CONSTANTS = 32;
    private const MAX_INSTRUCTIONS = 4000;
    private const PURE = [Op::LOAD_CONST => true, Op::MOVE => true];
    private const WRITES_BEFORE_JUMPING = [Op::ITERATOR_NEXT => true, Op::UNPACK_ITERATOR_RESULT => true];

    /** @var list<array> */
    private array $instructions;
    /** @var array<int,list<int>> */
    private readonly array $reads;
    /** @var array<int,true> positions that begin a block */
    private array $leaders = [0 => true];
    /** @var array<int,array<int,true>> handlers that can be active in the block at a position; other blocks are unreachable */
    private array $handlers = [];
    /** @var array<int,int> position of the load => register of its constant */
    private array $constantRegisters = [];
    /** @var array<int,true> */
    private array $removed = [];
    /** @var array<int,array<int,true>> */
    private array $liveIn = [];

    private function __construct(private readonly CodeObject $code)
    {
        $this->instructions = $code->instructions;
        $this->reads = Operands::reads();
        foreach ($this->instructions as $pc => $instruction) {
            $operand = Operands::JUMP_TARGET[$instruction[0]] ?? null;
            if ($operand !== null || isset(Operands::ENDS_FLOW[$instruction[0]])) {
                $this->leaders[$pc + 1] = true;
            }
            if ($operand !== null && $instruction[$operand] >= 0) {
                $this->leaders[$instruction[$operand]] = true;
            }
        }
    }

    public static function optimize(CodeObject $code): void
    {
        if (count($code->instructions) > self::MAX_INSTRUCTIONS) {
            return;
        }
        $optimizer = new self($code);
        $optimizer->chooseConstants();
        $optimizer->propagate();
        if ($optimizer->hasPureWrites()) {
            $optimizer->computeLiveness();
            $optimizer->removeDeadWrites();
        }
        $optimizer->compact();
    }

    private function chooseConstants(): void
    {
        $weights = [];
        $loads = [];
        foreach ($this->countReadsOfConstants() as $pc => $count) {
            $value = $this->instructions[$pc][2];
            $key = is_object($value) ? $value::class . $value->name : gettype($value) . var_export($value, true);
            $weights[$key] = ($weights[$key] ?? 0) + $count;
            $loads[$key][] = $pc;
        }
        arsort($weights);
        $chosen = [];
        $available = self::MAX_CONSTANTS;
        foreach (array_keys($weights) as $key) {
            $needed = is_string($this->instructions[$loads[$key][0]][2]) ? count($loads[$key]) : 1;
            if ($needed <= $available) {
                $available -= $needed;
                foreach ($loads[$key] as $index => $pc) {
                    $chosen[$pc] = $needed === 1 ? $loads[$key][0] : $pc;
                }
            }
        }
        ksort($chosen);
        $registers = [];
        foreach ($chosen as $pc => $first) {
            if (!isset($registers[$first])) {
                $registers[$first] = $this->code->registerCount++;
                $this->code->constants[] = $this->instructions[$first][2];
            }
            $this->constantRegisters[$pc] = $registers[$first];
        }
    }

    /** @return array<int,int> how often each load of a constant is read inside its block */
    private function countReadsOfConstants(): array
    {
        $counts = [];
        $origins = [];
        foreach ($this->instructions as $pc => $instruction) {
            if (isset($this->leaders[$pc])) {
                $origins = [];
            }
            foreach ($this->reads[$instruction[0]] as $operand) {
                foreach ((array) $instruction[$operand] as $register) {
                    if (isset($origins[$register])) {
                        $counts[$origins[$register]] = ($counts[$origins[$register]] ?? 0) + 1;
                    }
                }
            }
            $written = Operands::written($instruction);
            if ($written === null) {
                continue;
            }
            $origin = $instruction[0] === Op::MOVE ? $origins[$instruction[2]] ?? null : null;
            unset($origins[$written]);
            if ($instruction[0] === Op::LOAD_CONST) {
                $origins[$written] = $pc;
            } elseif ($origin !== null) {
                $origins[$written] = $origin;
            }
        }

        return $counts;
    }

    private function propagate(): void
    {
        $sources = [];
        foreach ($this->instructions as $pc => $instruction) {
            if (isset($this->leaders[$pc])) {
                $sources = [];
            }
            $op = $instruction[0];
            if ($sources !== []) {
                foreach ($this->reads[$op] as $operand) {
                    $registers = $instruction[$operand];
                    if (is_array($registers)) {
                        foreach ($registers as $index => $register) {
                            $registers[$index] = $sources[$register] ?? $register;
                        }
                        $instruction[$operand] = $registers;
                    } elseif ($registers !== null) {
                        $instruction[$operand] = $sources[$registers] ?? $registers;
                    }
                }
            }
            if ($op === Op::LOAD_CONST && isset($this->constantRegisters[$pc])) {
                $instruction = [Op::MOVE, $instruction[1], $this->constantRegisters[$pc], null, null];
                $op = Op::MOVE;
            }
            $this->instructions[$pc] = $instruction;
            $written = Operands::written($instruction);
            if ($written === null) {
                if ($op === Op::CHECK_INITIALIZED && $this->isInitialized($instruction[1])) {
                    $this->removed[$pc] = true;
                }
                continue;
            }
            if ($sources !== []) {
                unset($sources[$written]);
                foreach (array_keys($sources, $written, true) as $copy) {
                    unset($sources[$copy]);
                }
            }
            if ($op === Op::MOVE) {
                if ($instruction[2] === $written) {
                    $this->removed[$pc] = true;
                } else {
                    $sources[$written] = $instruction[2];
                }
            }
        }
    }

    private function hasPureWrites(): bool
    {
        foreach ($this->instructions as $pc => $instruction) {
            if (isset(self::PURE[$instruction[0]]) && !isset($this->removed[$pc])) {
                return true;
            }
        }

        return false;
    }

    private function isInitialized(int $register): bool
    {
        $first = $this->code->registerCount - count($this->code->constants);

        return $register >= $first && $this->code->constants[$register - $first] !== Hole::Uninitialized;
    }

    private function computeLiveness(): void
    {
        $starts = array_keys($this->leaders);
        sort($starts);
        $length = count($this->instructions);
        $starts = array_values(array_filter($starts, static fn(int $start) => $start < $length));
        $blocks = [];
        foreach ($starts as $index => $start) {
            $end = $starts[$index + 1] ?? $length;
            $blocks[$start] = [...$this->summarize($start, $end), $this->successors($end - 1, $length), $this->instructions[$end - 1]];
            $this->liveIn[$start] = [];
        }
        $this->findHandlers($blocks);
        $blocks = array_reverse(array_intersect_key($blocks, $this->handlers), true);
        do {
            $hasChanged = false;
            foreach ($blocks as $start => [$used, $defined, $successors]) {
                $live = [];
                foreach ($successors as $successor) {
                    $live += $this->liveIn[$successor];
                }
                $live = $used + array_diff_key($live, $defined);
                $live += $this->liveInHandlers($start);
                if (count($live) !== count($this->liveIn[$start])) {
                    $this->liveIn[$start] = $live;
                    $hasChanged = true;
                }
            }
        } while ($hasChanged);
    }

    /** @return array{array<int,true>,array<int,true>} registers read before any write, and registers written */
    private function summarize(int $start, int $end): array
    {
        $used = $defined = [];
        $firstConstant = $this->code->registerCount - count($this->code->constants);
        for ($pc = $start; $pc < $end; $pc++) {
            if (isset($this->removed[$pc])) {
                continue;
            }
            $instruction = $this->instructions[$pc];
            foreach ($this->reads[$instruction[0]] as $operand) {
                foreach ((array) $instruction[$operand] as $register) {
                    if ($register < $firstConstant && !isset($defined[$register])) {
                        $used[$register] = true;
                    }
                }
            }
            $written = Operands::written($instruction);
            if ($written !== null) {
                $defined[$written] = true;
            }
        }

        return [$used, $defined];
    }

    /** @return list<int> */
    private function successors(int $pc, int $length): array
    {
        $instruction = $this->instructions[$pc];
        $operand = Operands::JUMP_TARGET[$instruction[0]] ?? null;
        $successors = $operand === null || $instruction[$operand] < 0 ? [] : [$instruction[$operand]];
        if (!isset(Operands::ENDS_FLOW[$instruction[0]])) {
            $successors[] = $pc + 1;
        }

        return array_values(array_filter($successors, static fn(int $successor) => $successor < $length));
    }

    /** @param array<int,array{array,array,list<int>,array}> $blocks */
    private function findHandlers(array $blocks): void
    {
        $this->handlers = [0 => []];
        $pending = [0];
        while ($pending !== []) {
            $start = array_pop($pending);
            [, , $successors, $last] = $blocks[$start];
            $active = $this->handlers[$start];
            if ($last[0] === Op::SET_HANDLER) {
                $active = $last[1] < 0 ? [] : [$last[1] => true];
            }
            foreach ($successors as $successor) {
                $known = $this->handlers[$successor] ?? null;
                $merged = ($known ?? []) + $active;
                if ($known === null || count($merged) !== count($known)) {
                    $this->handlers[$successor] = $merged;
                    $pending[] = $successor;
                }
            }
        }
    }

    /** @return array<int,true> */
    private function liveInHandlers(int $start): array
    {
        $live = [];
        foreach ($this->handlers[$start] as $handler => $_) {
            $live += $this->liveIn[$handler];
        }

        return $live;
    }

    private function removeDeadWrites(): void
    {
        $length = count($this->instructions);
        $live = $always = [];
        $isAtEnd = $isReachable = true;
        for ($pc = $length - 1; $pc >= 0; $pc--) {
            if ($isAtEnd) {
                for ($start = $pc; !isset($this->leaders[$start]); $start--);
                $isReachable = isset($this->handlers[$start]);
                $live = $always = $isReachable ? $this->liveInHandlers($start) : [];
                foreach ($this->successors($pc, $length) as $successor) {
                    $live += $this->liveIn[$successor];
                }
            }
            $isAtEnd = isset($this->leaders[$pc]);
            if (!$isReachable) {
                $this->removed[$pc] = true;
            }
            if (isset($this->removed[$pc])) {
                continue;
            }
            $instruction = $this->instructions[$pc];
            $written = Operands::written($instruction);
            if ($written !== null) {
                if (!isset($live[$written]) && isset(self::PURE[$instruction[0]])) {
                    $this->removed[$pc] = true;
                    continue;
                }
                if ($instruction[0] === Op::MOVE && !$isAtEnd && !isset($live[$instruction[2]]) && $this->writeDirectly($pc, $written)) {
                    $this->removed[$pc] = true;
                    continue;
                }
                if (!isset($always[$written])) {
                    unset($live[$written]);
                }
            }
            foreach ($this->reads[$instruction[0]] as $operand) {
                foreach ((array) $instruction[$operand] as $register) {
                    $live[$register] = true;
                }
            }
        }
    }

    private function writeDirectly(int $pc, int $target): bool
    {
        $source = $this->instructions[$pc][2];
        do {
            if (isset($this->leaders[$pc])) {
                return false;
            }
            $pc--;
        } while (isset($this->removed[$pc]));
        $producer = $this->instructions[$pc];
        if (Operands::written($producer) !== $source || isset(self::WRITES_BEFORE_JUMPING[$producer[0]])) {
            return false;
        }
        $this->instructions[$pc][1] = $target;

        return true;
    }

    private function compact(): void
    {
        $positions = [];
        $count = 0;
        foreach ($this->instructions as $pc => $_) {
            $positions[$pc] = $count;
            $count += isset($this->removed[$pc]) ? 0 : 1;
        }
        $instructions = [];
        $calleeNames = [];
        foreach ($this->instructions as $pc => $instruction) {
            if (isset($this->removed[$pc])) {
                continue;
            }
            $operand = Operands::JUMP_TARGET[$instruction[0]] ?? null;
            if ($operand !== null && $instruction[$operand] >= 0) {
                $instruction[$operand] = $positions[$instruction[$operand]];
            }
            if (isset($this->code->calleeNames[$pc])) {
                $calleeNames[count($instructions)] = $this->code->calleeNames[$pc];
            }
            $instructions[] = $instruction;
        }
        $this->code->instructions = $instructions;
        $this->code->calleeNames = $calleeNames;
    }
}
