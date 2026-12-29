<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class Variable
{
    public bool $captured = false;
    public int $register = -1;
    public int $slot = -1;
    public bool $isExported = false;
    /** @var ?array{string,?string} variable of the module namespace and imported name, or null for the namespace itself */
    public ?array $import = null;

    public function __construct(
        public readonly string $name,
        public string $kind,
        public readonly StaticScope $scope,
        public readonly int $position,
    ) {}

    public function __serialize(): array
    {
        return [$this->name, $this->kind, $this->scope, $this->position, $this->captured, $this->register, $this->slot, $this->isExported, $this->import];
    }

    public function __unserialize(array $data): void
    {
        [$this->name, $this->kind, $this->scope, $this->position, $this->captured, $this->register, $this->slot, $this->isExported, $this->import] = $data;
    }

    public function hasDeadZone(): bool
    {
        return $this->kind === 'let' || $this->kind === 'const' || $this->kind === 'class';
    }

    public function isImplicit(): bool
    {
        return $this->kind === 'implicit';
    }
}
