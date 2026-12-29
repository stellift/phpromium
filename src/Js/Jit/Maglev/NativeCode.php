<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Deoptimizer\DeoptInfo;
use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptFunction;

final class NativeCode
{
    /** @var list<int> */
    public readonly array $entryRegisters;
    /** @var list<Dependency> */
    public readonly array $dependencies;
    private readonly ?Scope $scope;

    /**
     * @param array<int,DeoptInfo> $deoptInfos
     * @param array<int,ScriptFunction> $callees
     */
    public function __construct(
        MaglevCompilationInfo $info,
        public readonly int $address,
        public readonly int $size,
        public readonly array $deoptInfos,
        public readonly array $callees,
    ) {
        $this->entryRegisters = $info->entryRegisters();
        $this->dependencies = $info->dependencies;
        $this->scope = $info->isScopeSpecialized ? $info->function->scope : null;
    }

    public function isValidFor(ScriptFunction $function): bool
    {
        return ($this->scope === null || $this->scope === $function->scope)
            && array_all($this->dependencies, static fn(Dependency $dependency) => $dependency->holds());
    }
}
