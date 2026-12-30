<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class PreparsedFunction
{
    public const UNKNOWN_ARITY = -1;

    public function __construct(
        public readonly int $end,
        public readonly bool $isArrow,
        public readonly int $arity,
        private readonly string $freeNames,
        private readonly ?string $variableNames = null,
    ) {}

    public function __serialize(): array
    {
        return [$this->end, $this->isArrow, $this->arity, $this->freeNames, $this->variableNames];
    }

    public function __unserialize(array $data): void
    {
        [$this->end, $this->isArrow, $this->arity, $this->freeNames, $this->variableNames] = $data;
    }

    /** @return list<string> */
    public function freeNames(): array
    {
        return $this->freeNames === '' ? [] : explode(' ', $this->freeNames);
    }

    /** @return bool whether these are statements split from the function around them */
    public function isSegment(): bool
    {
        return $this->variableNames !== null;
    }

    /** @return list<string> variables that a segment declares in the function around it */
    public function variableNames(): array
    {
        return ($this->variableNames ?? '') === '' ? [] : explode(' ', $this->variableNames);
    }
}
