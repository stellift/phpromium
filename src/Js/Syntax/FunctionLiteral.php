<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class FunctionLiteral
{
    public const SCRIPT = 'script';
    public const NORMAL = 'normal';
    public const ARROW = 'arrow';
    public const METHOD = 'method';
    public const CONSTRUCTOR = 'constructor';
    public const DERIVED_CONSTRUCTOR = 'derivedConstructor';

    public StaticScope $scope;
    /** @var list<array> */
    public array $parameters = [];
    /** @var list<array> */
    public array $body = [];
    public bool $isStrict = false;
    public ?Variable $selfReference = null;
    public string $sourceText = '';

    public function __construct(
        public string $name,
        public readonly string $kind,
        public readonly bool $isAsync = false,
        public readonly bool $isGenerator = false,
    ) {}

    public function isArrow(): bool
    {
        return $this->kind === self::ARROW;
    }

    public function isClassConstructor(): bool
    {
        return $this->kind === self::CONSTRUCTOR || $this->kind === self::DERIVED_CONSTRUCTOR;
    }

    public function isConstructor(): bool
    {
        return $this->isClassConstructor() || ($this->kind === self::NORMAL && !$this->isAsync && !$this->isGenerator);
    }

    public function arity(): int
    {
        foreach ($this->parameters as $index => $parameter) {
            if ($parameter['type'] === 'AssignmentPattern' || $parameter['type'] === 'RestElement') {
                return $index;
            }
        }

        return count($this->parameters);
    }
}
