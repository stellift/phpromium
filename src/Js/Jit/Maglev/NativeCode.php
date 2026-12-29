<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Frame;
use Phpromium\Js\Jit\Deoptimizer\DeoptInfo;
use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptFunction;

final class NativeCode
{
    /** @var list<int> */
    public readonly array $entryRegisters;
    /** @var list<Dependency> */
    public readonly array $dependencies;
    public readonly int $argumentCount;
    private readonly ?Scope $scope;
    private readonly int $scopeRegister;

    /**
     * @param array<int,DeoptInfo> $deoptInfos
     * @param array<int,ScriptFunction> $callees
     * @param list<mixed> $heapConstants
     */
    public function __construct(
        MaglevCompilationInfo $info,
        public readonly int $address,
        public readonly int $size,
        public readonly array $deoptInfos,
        public readonly array $callees,
        public readonly array $heapConstants,
    ) {
        $this->entryRegisters = $info->entryRegisters();
        $this->argumentCount = count($this->entryRegisters) + 2;
        $this->dependencies = $info->dependencies;
        $this->scopeRegister = $info->analysis->scopeRegister;
        $this->scope = $info->isScopeSpecialized ? $info->function->scope : null;
    }

    public function isIndependent(): bool
    {
        return $this->scope === null && $this->dependencies === [] && $this->callees === [];
    }

    /** @return list<mixed> */
    public function entryValues(Frame $frame): array
    {
        $registers = $frame->registers + [$this->scopeRegister => $frame->scope];

        return array_map(static fn(int $register) => $registers[$register], $this->entryRegisters);
    }

    public function isValidFor(ScriptFunction $function): bool
    {
        return ($this->scope === null || $this->scope === $function->scope)
            && array_all($this->dependencies, static fn(Dependency $dependency) => $dependency->holds());
    }
}
