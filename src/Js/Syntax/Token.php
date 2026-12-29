<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class Token
{
    public const NAME = 'name';
    public const KEYWORD = 'keyword';
    public const PUNCTUATOR = 'punctuator';
    public const NUMBER = 'number';
    public const BIGINT = 'bigint';
    public const STRING = 'string';
    public const TEMPLATE = 'template';
    public const REGEXP = 'regexp';
    public const PRIVATE_NAME = 'private';
    public const FUNCTION = 'function';
    public const END = 'end';

    public function __construct(
        public readonly string $type,
        public readonly mixed $value,
        public readonly int $start,
        public readonly int $end,
        public readonly bool $newlineBefore,
    ) {}

    public function is(string $punctuator): bool
    {
        return $this->value === $punctuator && $this->type === self::PUNCTUATOR;
    }

    public function isKeyword(string $keyword): bool
    {
        return $this->value === $keyword && $this->type === self::KEYWORD;
    }

    public function isName(string $name): bool
    {
        return $this->value === $name && $this->type === self::NAME;
    }

    public function isPropertyName(): bool
    {
        return $this->type === self::NAME || $this->type === self::KEYWORD;
    }

    public function startsParameters(): bool
    {
        return $this->type === self::FUNCTION || $this->is('(');
    }

    public function isPreparsedArrow(): bool
    {
        return $this->type === self::FUNCTION && $this->value->isArrow;
    }

    public function isTemplateHead(): bool
    {
        return $this->type === self::TEMPLATE && $this->value->isHead;
    }
}
