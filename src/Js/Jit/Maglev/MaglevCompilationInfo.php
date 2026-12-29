<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Closure;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Engine;
use Phpromium\Js\Jit\Codegen\JSDispatchTable;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\ScriptFunction;

final class MaglevCompilationInfo
{
    public readonly CodeObject $code;
    public readonly BytecodeAnalysis $analysis;
    /** @var list<Dependency> */
    public array $dependencies = [];
    public readonly JsObject $global;
    public bool $isScopeSpecialized = false;

    /**
     * @param array<int,int> $observedTypes
     * @param Closure(ScriptFunction): bool $isCallable
     */
    public function __construct(
        public readonly ScriptFunction $function,
        public readonly ?int $osrOffset,
        public readonly array $observedTypes,
        public readonly bool $isSpecialized,
        public readonly Engine $engine,
        private readonly JSDispatchTable $dispatchTable,
        private readonly Closure $isCallable,
    ) {
        $this->code = $function->code;
        $this->global = $engine->realm->global;
        $this->analysis = new BytecodeAnalysis($this->code, !$isSpecialized);
    }

    public function forInlinedFunction(ScriptFunction $function): self
    {
        return new self($function, null, [], $this->isSpecialized, $this->engine, $this->dispatchTable, $this->isCallable);
    }

    public function absorb(self $inlined): void
    {
        array_push($this->dependencies, ...$inlined->dependencies);
    }

    /** @return list<int> */
    public function entryRegisters(): array
    {
        return $this->osrOffset === null
            ? ($this->code->literal->parameterCount > 0 ? range(0, $this->code->literal->parameterCount - 1) : [])
            : array_values(array_filter(array_keys($this->analysis->liveIn($this->osrOffset)), fn(int $register) => $register < $this->code->registerCount - count($this->code->constants) || $register === $this->analysis->scopeRegister));
    }

    public function loadGlobal(string $name): mixed
    {
        if (!array_key_exists($name, $this->global->properties)) {
            throw new MaglevBailout("global $name is not defined");
        }
        $value = $this->global->properties[$name];
        $this->dependencies[] = new GlobalDependency($this->global, $name, $value);

        return $value;
    }

    public function loadScoped(int $level, int $slot): mixed
    {
        $scope = $this->function->scope;
        for (; $level > 0; $level--) {
            $scope = $scope->parent;
        }
        $this->isScopeSpecialized = true;
        $this->dependencies[] = new ScopeDependency($scope, $slot, $scope->slots[$slot]);

        return $scope->slots[$slot];
    }

    public function dispatchHandleFor(ScriptFunction $callee): int
    {
        if (!($this->isCallable)($callee)) {
            throw new MaglevBailout("{$callee->code->displayName()} has no native version");
        }
        return $this->dispatchTable->handleOf($callee);
    }
}
