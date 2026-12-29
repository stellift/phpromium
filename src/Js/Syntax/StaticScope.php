<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class StaticScope
{
    public const THIS = 'this';
    public const ARGUMENTS = 'arguments';
    public const NEW_TARGET = 'new.target';
    public const HOME_OBJECT = '%home';
    private const IMPLICIT = [self::THIS => true, self::ARGUMENTS => true, self::NEW_TARGET => true, self::HOME_OBJECT => true];

    /** @var array<string,Variable> */
    public array $variables = [];

    public function __construct(
        public readonly ?StaticScope $parent,
        public readonly FunctionLiteral $function,
        public readonly bool $isFunctionScope = false,
    ) {}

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
        while (!$scope->isFunctionScope) {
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

    public function isScript(): bool
    {
        return $this->isFunctionScope && $this->function->kind === FunctionLiteral::SCRIPT;
    }

    public function isGlobal(Variable $variable): bool
    {
        return $this->isScript() && !$variable->isImplicit();
    }

    /** @return list<Variable> */
    public function capturedVariables(): array
    {
        return array_values(array_filter($this->variables, fn(Variable $variable) => $variable->captured && !$this->isGlobal($variable)));
    }

    private function declareImplicit(string $name): ?Variable
    {
        if (!isset(self::IMPLICIT[$name]) || !$this->isFunctionScope || $this->function->isArrow()) {
            return null;
        }
        if ($name === self::ARGUMENTS && $this->isScript()) {
            return null;
        }

        return $this->declare($name, 'implicit', 0);
    }
}
