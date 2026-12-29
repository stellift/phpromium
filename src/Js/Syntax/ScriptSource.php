<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class ScriptSource
{
    public const LAZY_LENGTH = 20_000;

    /** @var ?array<int,PreparsedFunction> */
    private ?array $functions;
    private string $storedFunctions = '';

    public function __construct(public private(set) string $text, ?bool $isLazy = null)
    {
        $this->functions = $isLazy ?? strlen($text) >= self::LAZY_LENGTH ? Preparser::scan($text) ?? [] : [];
    }

    /** @return array<int,PreparsedFunction> */
    public function functions(): array
    {
        return $this->functions ??= unserialize($this->storedFunctions, ['allowed_classes' => [PreparsedFunction::class]]);
    }

    public function take(int $start): PreparsedFunction
    {
        $function = $this->functions()[$start];
        unset($this->functions[$start]);

        return $function;
    }

    public function storedFunctions(): string
    {
        return $this->functions === null ? $this->storedFunctions : serialize($this->functions);
    }

    public function restore(string $text, string $storedFunctions): void
    {
        $this->text = $text;
        $this->storedFunctions = $storedFunctions;
    }

    public function __serialize(): array
    {
        return [];
    }

    public function __unserialize(array $data): void
    {
        $this->functions = null;
    }
}
