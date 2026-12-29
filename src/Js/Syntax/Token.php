<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class Token
{
    public const NAME = 'name';
    public const KEYWORD = 'keyword';
    public const PUNCTUATOR = 'punctuator';
    public const NUMBER = 'number';
    public const STRING = 'string';
    public const TEMPLATE = 'template';
    public const REGEXP = 'regexp';
    public const PRIVATE_NAME = 'private';
    public const END = 'end';

    public function __construct(
        public readonly string $type,
        public readonly mixed $value,
        public readonly int $start,
        public readonly int $end,
        public readonly bool $newlineBefore,
        public readonly ?string $raw = null,
        public readonly bool $isTail = false,
        public readonly bool $isHead = false,
    ) {}

    public function is(string $punctuator): bool
    {
        return $this->type === self::PUNCTUATOR && $this->value === $punctuator;
    }

    public function isKeyword(string $keyword): bool
    {
        return $this->type === self::KEYWORD && $this->value === $keyword;
    }

    public function isName(string $name): bool
    {
        return $this->type === self::NAME && $this->value === $name;
    }

    public function isPropertyName(): bool
    {
        return $this->type === self::NAME || $this->type === self::KEYWORD;
    }
}
