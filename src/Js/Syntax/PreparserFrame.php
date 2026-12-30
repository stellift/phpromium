<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class PreparserFrame
{
    public const NO_DECLARATION = -1;

    /** @var array<string,true> */
    public array $names = [];
    /** @var array<string,true> */
    public array $declared = [];
    public int $bodyDepth = 0;
    public int $declarationDepth = self::NO_DECLARATION;
    public bool $expectsDeclarator = false;
    public int $arity = 0;
    public bool $isSplittable = true;

    public function __construct(
        public readonly ?PreparserFrame $outer,
        public readonly int $start,
        public readonly bool $isArrow,
        public readonly bool $isSkippable,
    ) {}

    public function declare(string $name): void
    {
        $this->declared[$name] = true;
    }
}
