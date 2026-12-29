<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Builtin;
use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

class CallBuiltin extends CallNode
{
    private const PARAMETERS = [Register::RDI, Register::RSI, Register::RDX];

    public function __construct(
        private readonly Builtin $builtin,
        private readonly ?string $slowMethod,
        private readonly int $resultType,
        LazyDeoptInfo $lazyDeoptInfo,
        ValueNode ...$inputs,
    ) {
        parent::__construct($lazyDeoptInfo, ...$inputs);
    }

    public function type(): int
    {
        return $this->resultType;
    }

    public function setValueLocationConstraints(): void
    {
        parent::setValueLocationConstraints();
        foreach (array_slice(self::PARAMETERS, 0, count($this->inputs)) as $index => $register) {
            $this->useFixed($index, $register);
        }
    }

    public function isRooted(): bool
    {
        return $this->builtin->returnsHandle();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $this->prepare($masm);
        $masm->callBuiltin($this->builtin);
        if ($this->slowMethod !== null) {
            $this->generateSlowPath($masm);
        }
    }

    protected function prepare(MaglevAssembler $masm): void {}

    protected function prepareSlowPath(MaglevAssembler $masm, Label $done): void {}

    protected function generateSlowPath(MaglevAssembler $masm): void
    {
        [$isSlow, $done] = [new Label(), new Label()];
        $masm->j(Condition::Below, $isSlow);
        $masm->bind($done);
        $masm->defer(function () use ($masm, $isSlow, $done): void {
            $masm->bind($isSlow);
            $masm->rootValues([...$this->inputs, ...$this->lazyDeoptInfo->inputs], $this->rooted);
            $this->prepareSlowPath($masm, $done);
            foreach (array_reverse($this->inputs) as $input) {
                $masm->push($input->location);
            }
            $masm->callRuntime($this->slowMethod, count($this->inputs), $this->lazyDeoptInfo);
            $masm->jmp($done);
        });
    }
}
