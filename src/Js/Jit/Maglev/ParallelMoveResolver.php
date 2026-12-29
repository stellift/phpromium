<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\Ir\Constant;

final class ParallelMoveResolver
{
    /** @var array<string,array{Register|DoubleRegister|StackSlot,Register|DoubleRegister|StackSlot}> */
    private array $moves = [];
    /** @var list<array{Register|DoubleRegister|StackSlot,Constant}> */
    private array $constants = [];

    public function __construct(private readonly MaglevAssembler $masm) {}

    public function recordMove(Register|DoubleRegister|StackSlot|Constant $source, Register|DoubleRegister|StackSlot $target): void
    {
        if ($source instanceof Constant) {
            $this->constants[] = [$target, $source];
        } elseif (self::key($source) !== self::key($target)) {
            $this->moves[self::key($target)] = [$target, $source];
        }
    }

    public function emitMoves(): void
    {
        while ($this->moves !== []) {
            if (!$this->emitUnblockedMoves()) {
                $this->breakCycle();
            }
        }
        foreach ($this->constants as [$target, $source]) {
            $this->masm->move($target, $source);
        }
    }

    private function emitUnblockedMoves(): bool
    {
        $pendingSources = [];
        foreach ($this->moves as [, $source]) {
            $pendingSources[self::key($source)] = true;
        }
        $unblocked = array_diff_key($this->moves, $pendingSources);
        foreach ($unblocked as $key => [$target, $source]) {
            $this->masm->move($target, $source);
            unset($this->moves[$key]);
        }

        return $unblocked !== [];
    }

    private function breakCycle(): void
    {
        $blocked = array_key_first($this->moves);
        $this->masm->move(Register::SCRATCH, $this->moves[$blocked][0]);
        foreach ($this->moves as $key => [, $source]) {
            if (self::key($source) === $blocked) {
                $this->moves[$key][1] = Register::SCRATCH;
            }
        }
    }

    private static function key(Register|DoubleRegister|StackSlot $location): string
    {
        return $location instanceof StackSlot ? "slot$location->offset" : $location->name;
    }
}
