<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class ScriptSource
{
    private const LAZY_LENGTH = 20_000;

    /** @var array<int,PreparsedFunction> */
    public array $functions;

    public function __construct(public readonly string $text, ?bool $isLazy = null)
    {
        $this->functions = $isLazy ?? strlen($text) >= self::LAZY_LENGTH ? Preparser::scan($text) ?? [] : [];
    }
}
