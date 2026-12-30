<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

use Closure;

final class StaticScope
{
    public const THIS = 'this';
    public const ARGUMENTS = 'arguments';
    public const NEW_TARGET = 'new.target';
    public const HOME_OBJECT = '%home';
    public const WITH_OBJECT = '%with';
    private const IMPLICIT = [self::THIS => true, self::ARGUMENTS => true, self::NEW_TARGET => true, self::HOME_OBJECT => true];

    private static ?StaticScope $outside = null;

    /** @var array<string,Variable> */
    public array $variables = [];
    /** @var array<string,bool> whether each unresolved name comes from an inner function */
    public array $references = [];
    public int $heapSize = 0;
    public readonly bool $isInsideWith;

    public function __construct(
        public readonly ?StaticScope $parent,
        public readonly FunctionLiteral $function,
        public readonly bool $isFunctionScope = false,
        public readonly bool $isWith = false,
    ) {
        $this->isInsideWith = $isWith || ($parent !== null && $parent->isInsideWith);
    }

    public function __serialize(): array
    {
        return [$this->variables, $this->references, $this->heapSize, $this->isInsideWith, $this->parent === self::$outside ? null : $this->parent, $this->function, $this->isFunctionScope, $this->isWith];
    }

    public function __unserialize(array $data): void
    {
        [$this->variables, $this->references, $this->heapSize, $this->isInsideWith, $parent, $this->function, $this->isFunctionScope, $this->isWith] = $data;
        $this->parent = $parent ?? self::$outside;
    }

    /**
     * @template T
     * @param Closure(): T $move
     * @return T
     */
    public static function moveWithin(?StaticScope $outside, Closure $move): mixed
    {
        self::$outside = $outside;
        try {
            return $move();
        } finally {
            self::$outside = null;
        }
    }

    public function declare(string $name, string $kind, int $position): Variable
    {
        $existing = $this->variables[$name] ?? null;
        if ($existing === null || $existing->isImplicit()) {
            return $this->variables[$name] = new Variable($name, $kind, $this, $position);
        }
        if ($kind === 'function' && $existing->kind !== 'param') {
            $existing->kind = $kind;
        }

        return $existing;
    }

    public function functionScope(): StaticScope
    {
        $scope = $this;
        while (!$scope->isFunctionScope || $scope->function->isSegment) {
            $scope = $scope->parent;
        }

        return $scope;
    }

    public function find(string $name): ?Variable
    {
        for ($scope = $this; $scope !== null; $scope = $scope->parent) {
            if ($variable = $scope->variables[$name] ?? $scope->declareImplicit($name)) {
                return $variable;
            }
        }

        return null;
    }

    public function refer(string $name, bool $isInnerFunction = false): void
    {
        $this->references[$name] = $isInnerFunction || ($this->references[$name] ?? false);
    }

    public function resolveReferences(bool $isOutermost): void
    {
        foreach ($this->references as $name => $isInnerFunction) {
            $variable = $this->variables[$name] ?? $this->declareImplicit($name);
            if ($variable !== null) {
                $variable->captured = $variable->captured || $isInnerFunction;
            } elseif (!$isOutermost) {
                $this->parent?->refer($name, $isInnerFunction || $this->isFunctionScope);
            }
        }
        $this->references = [];
    }

    public function isScript(): bool
    {
        return $this->isFunctionScope && $this->function->kind === FunctionLiteral::SCRIPT;
    }

    public function isGlobal(Variable $variable): bool
    {
        return $this->isScript() && !$variable->isImplicit() && $variable->kind !== 'param';
    }

    /** @return list<Variable> */
    public function capturedVariables(): array
    {
        $captured = [];
        foreach ($this->variables as $variable) {
            if ($variable->captured && $variable->import === null && !$this->isGlobal($variable)) {
                $captured[] = $variable;
            }
        }

        return $captured;
    }

    public function keepCaptured(): void
    {
        foreach ($this->variables as $name => $variable) {
            if (!$variable->captured) {
                unset($this->variables[$name]);
            }
        }
    }

    private function declareImplicit(string $name): ?Variable
    {
        if (!isset(self::IMPLICIT[$name]) || !$this->isFunctionScope || $this->function->isArrow()) {
            return null;
        }
        if ($name === self::ARGUMENTS && $this->parent === null) {
            return null;
        }

        return $this->declare($name, 'implicit', 0);
    }
}
