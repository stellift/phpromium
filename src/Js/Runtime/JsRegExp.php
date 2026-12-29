<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsRegExp extends JsObject
{
    /** @var array<int|string,array{?string,int}> */
    public static array $lastGroups = [];

    private RegExpPattern $pattern;
    public private(set) string $original;
    public private(set) string $switches;

    public function __construct(?JsObject $prototype, string $source, string $flags)
    {
        parent::__construct($prototype);
        $this->compile($source, $flags);
        $this->properties = ['lastIndex' => 0];
        $this->flags = ['lastIndex' => self::HIDDEN | self::LOCKED];
    }

    public function compile(string $source, string $flags): void
    {
        $this->original = $source === '' ? '(?:)' : $source;
        $this->switches = $flags;
        $this->pattern = RegExpPattern::of($this->original, $flags);
    }

    public function className(): string
    {
        return 'RegExp';
    }

    public function hasFlag(string $flag): bool
    {
        return str_contains($this->switches, $flag);
    }

    public function source(): string
    {
        return '/' . preg_replace('~(?:\\\\.|\[(?:\\\\.|[^\]\\\\])*\])(*SKIP)(*FAIL)|/~s', '\/', $this->original) . "/{$this->switches}";
    }

    public function isValid(): bool
    {
        return $this->pattern->isValid();
    }

    /** @return ?array<int|string,array{?string,int}> */
    public function match(string $text, int $offset): ?array
    {
        $groups = $this->pattern->match($text, $offset);
        if ($groups !== null) {
            self::$lastGroups = $groups;
        }

        return $groups;
    }
}
