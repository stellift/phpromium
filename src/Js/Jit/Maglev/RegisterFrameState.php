<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;

final class RegisterFrameState
{
    /** @var array<int,ValueNode> */
    public array $values = [];
    /** @var array<int,true> */
    public array $blocked = [];

    /** @param class-string<Register|DoubleRegister> $registerClass */
    public function __construct(private readonly string $registerClass) {}

    public function register(int $code): Register|DoubleRegister
    {
        return $this->registerClass::from($code);
    }

    public function set(Register|DoubleRegister $register, ValueNode $node): void
    {
        $this->values[$register->value] = $node;
    }

    public function get(Register|DoubleRegister $register): ?ValueNode
    {
        return $this->values[$register->value] ?? null;
    }

    public function free(Register|DoubleRegister $register): void
    {
        unset($this->values[$register->value]);
    }

    public function freeRegistersUsedBy(ValueNode $node): void
    {
        foreach (array_keys($this->values, $node, true) as $code) {
            unset($this->values[$code]);
        }
    }

    public function block(Register|DoubleRegister $register): void
    {
        $this->blocked[$register->value] = true;
    }

    public function registerOf(ValueNode $node): Register|DoubleRegister|null
    {
        $code = array_search($node, $this->values, true);

        return $code === false ? null : $this->register($code);
    }

    /** @return list<Register|DoubleRegister> */
    public function unblockedFree(): array
    {
        return array_values(array_filter(
            $this->registerClass::ALLOCATABLE,
            fn(Register|DoubleRegister $register) => !isset($this->values[$register->value]) && !isset($this->blocked[$register->value]),
        ));
    }

    public function farthestNextUse(): Register|DoubleRegister
    {
        $candidates = array_diff_key($this->values, $this->blocked);
        if ($candidates === []) {
            throw new MaglevBailout('registers exhausted');
        }
        $nextUses = array_map(static fn(ValueNode $node) => $node->nextUse, $candidates);

        return $this->register(array_search(max($nextUses), $nextUses, true));
    }
}
