<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class CustomProperties
{
    private const REFERENCE = '/(?<![\w-])var\(/i';
    private const MAX_LENGTH = 100000;

    /** @var array<string,?string> */
    private array $resolved = [];
    /** @var array<string,true> */
    private array $inProgress = [];

    /**
     * @param array<string,string> $declared
     * @param array<string,RegisteredProperty> $registered
     */
    public function __construct(private readonly ?CustomProperties $parent, private readonly array $declared, private readonly array $registered) {}

    public static function isCustom(string $property): bool
    {
        return str_starts_with($property, '--');
    }

    public function get(string $name): ?string
    {
        if (array_key_exists($name, $this->resolved)) {
            return $this->resolved[$name];
        }
        if (isset($this->inProgress[$name])) {
            return null;
        }
        $this->inProgress[$name] = true;
        $value = $this->resolve($name);
        unset($this->inProgress[$name]);

        return $this->resolved[$name] = $value;
    }

    private function resolve(string $name): ?string
    {
        $declared = $this->declared[$name] ?? null;
        $registered = $this->registered[$name] ?? null;
        $isInherited = $registered === null || $registered->isInherited;
        $keyword = $declared === null ? 'unset' : strtolower($declared);
        if ($keyword === 'initial' || ($keyword === 'unset' && !$isInherited)) {
            return $registered?->initialValue;
        }
        if (in_array($keyword, ['inherit', 'unset', 'revert', 'revert-layer'], true)) {
            return $this->parent === null ? $registered?->initialValue : $this->parent->get($name);
        }

        return $this->substitute($declared) ?? $registered?->initialValue;
    }

    public function substitute(string $value): ?string
    {
        $offset = 0;
        while (preg_match(self::REFERENCE, $value, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $match[0][1];
            $argumentsStart = $start + strlen($match[0][0]);
            $end = self::findClosingParenthesis($value, $argumentsStart);
            $arguments = explode(',', substr($value, $argumentsStart, $end - $argumentsStart), 2);
            $replacement = $this->get(CssString::unescape(trim($arguments[0])))
                ?? (isset($arguments[1]) ? $this->substitute(trim($arguments[1])) : null);
            if ($replacement === null || strlen($value) + strlen($replacement) > self::MAX_LENGTH) {
                return null;
            }
            $value = substr($value, 0, $start) . $replacement . substr($value, $end + 1);
            $offset = $start + strlen($replacement);
        }

        return $value;
    }

    private static function findClosingParenthesis(string $value, int $offset): int
    {
        $length = strlen($value);
        $depth = 1;
        while (($offset += strcspn($value, '()', $offset)) < $length) {
            $depth += $value[$offset] === '(' ? 1 : -1;
            if ($depth === 0) {
                break;
            }
            $offset++;
        }

        return $offset;
    }
}
