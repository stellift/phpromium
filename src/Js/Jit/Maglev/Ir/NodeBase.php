<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Deoptimizer\EagerDeoptInfo;
use Phpromium\Js\Jit\Maglev\Input;
use Phpromium\Js\Jit\Maglev\InputPolicy;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

abstract class NodeBase
{
    public const ?DeoptimizeReason DEOPTIMIZE_REASON = null;

    private static int $nextKey = 0;

    public readonly int $key;
    public int $id = 0;
    /** @var list<Input> */
    public array $inputs = [];
    /** @var list<Register> */
    public array $temporaries = [];
    public ?EagerDeoptInfo $eagerDeoptInfo = null;

    public function __construct(ValueNode ...$inputs)
    {
        $this->key = self::$nextKey++;
        foreach ($inputs as $input) {
            $this->inputs[] = new Input($input);
        }
    }

    abstract public function setValueLocationConstraints(): void;

    abstract public function generateCode(MaglevAssembler $masm): void;

    public function isRequiredWhenUnused(): bool
    {
        return static::DEOPTIMIZE_REASON !== null;
    }

    public function input(int $index = 0): ValueNode
    {
        return $this->inputs[$index]->node;
    }

    protected function useRegister(int $index): void
    {
        $this->inputs[$index]->policy = InputPolicy::MustHaveRegister;
    }

    protected function useRegisterOrInt32Constant(int $index): void
    {
        if (!$this->input($index) instanceof Int32Constant) {
            $this->useRegister($index);
        }
    }

    protected function useFixed(int $index, Register $register): void
    {
        $this->inputs[$index]->policy = InputPolicy::FixedRegister;
        $this->inputs[$index]->fixedRegister = $register;
    }

    protected function useAndClobberFixed(int $index, Register $register): void
    {
        $this->useFixed($index, $register);
        $this->inputs[$index]->isClobbered = true;
    }

    protected function register(int $index = 0): Register
    {
        return $this->inputs[$index]->location;
    }

    protected function doubleRegister(int $index = 0): DoubleRegister
    {
        return $this->inputs[$index]->location;
    }

    protected function registerOrImmediate(int $index): Register|int
    {
        $location = $this->inputs[$index]->location;

        return $location instanceof Constant ? $location->value : $location;
    }
}
