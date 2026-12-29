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
    ) {}

    /** @return list<string> */
    public function freeNames(): array
    {
        return $this->freeNames === '' ? [] : explode(' ', $this->freeNames);
    }
}
