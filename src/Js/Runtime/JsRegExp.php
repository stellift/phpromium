<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsRegExp extends JsObject
{
    private readonly string $pattern;
    private readonly string $modifiers;
    private readonly bool $needsUnicode;

    public function __construct(?JsObject $prototype, public readonly string $original, public readonly string $switches)
    {
        parent::__construct($prototype);
        $this->pattern = self::translate($original);
        $this->modifiers = 'D' . implode('', array_intersect(['i', 'm', 's'], str_split($switches)));
        $this->needsUnicode = str_contains($switches, 'u') || str_contains($this->pattern, '\x{') || !Strings::isAscii($original);
        $this->define('lastIndex', 0, self::HIDDEN | self::LOCKED);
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
        return "/{$this->original}/{$this->switches}";
    }

    public function isValid(): bool
    {
        return @preg_match($this->compile(true), '') !== false;
    }

    /** @return ?array<int|string,array{?string,int}> */
    public function match(string $text, int $offset): ?array
    {
        if ($offset > strlen($text)) {
            return null;
        }
        $pattern = $this->compile($this->needsUnicode || !Strings::isAscii($text));
        $found = @preg_match($pattern, $text, $groups, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL, $offset);

        return $found === 1 ? $groups : null;
    }

    private function compile(bool $isUnicode): string
    {
        return "~{$this->pattern}~{$this->modifiers}" . ($isUnicode ? 'u' : '') . ($this->hasFlag('y') ? 'A' : '');
    }

    private static function translate(string $pattern): string
    {
        $pattern = self::joinSurrogates($pattern);
        $isInClass = false;
        $tokens = '~\\\\u\{([\da-fA-F]+)\}|\\\\u([\da-fA-F]{4})|\\\\.|\[\^\]|\[\]|[\[\]\~]|[^\\\\\[\]\~]+~s';

        return preg_replace_callback($tokens, static function (array $match) use (&$isInClass): string {
            $code = ($match[1] ?? '') . ($match[2] ?? '');
            if ($code !== '') {
                return "\\x{{$code}}";
            }

            return $isInClass ? self::translateInClass($match[0], $isInClass) : self::translateOutsideClass($match[0], $isInClass);
        }, $pattern);
    }

    private static function translateInClass(string $token, bool &$isInClass): string
    {
        $isInClass = $token !== ']' && $token !== '[]';

        return match ($token) {
            '[', '~' => "\\$token",
            '[]' => '\[]',
            '[^]' => '\[^]',
            default => $token,
        };
    }

    private static function translateOutsideClass(string $token, bool &$isInClass): string
    {
        $isInClass = $token === '[';

        return match ($token) {
            '[^]' => '[\s\S]',
            '[]' => '(?!)',
            '~', ']' => "\\$token",
            '\/' => '/',
            default => $token,
        };
    }

    private static function joinSurrogates(string $pattern): string
    {
        $pattern = preg_replace_callback(
            '/\xED([\xA0-\xBF])([\x80-\xBF])/',
            static fn(array $match) => sprintf('\u%04X', 0xD000 | (ord($match[1]) & 0x3F) << 6 | ord($match[2]) & 0x3F),
            $pattern,
        );
        $pattern = preg_replace_callback(
            '/\\\\u(d[89ab][\da-f]{2})\\\\u(d[c-f][\da-f]{2})/i',
            static fn(array $match) => sprintf('\u{%X}', 0x10000 + ((hexdec($match[1]) & 0x3FF) << 10) + (hexdec($match[2]) & 0x3FF)),
            $pattern,
        );
        $pattern = preg_replace('/\[\\\\ud800-\\\\udbff\]\[\\\\udc00-\\\\udfff\]/i', '[\u{10000}-\u{10FFFF}]', $pattern);

        return preg_replace('/\\\\ud[89a-f][\da-f]{2}/i', '\uFFFD', $pattern);
    }
}
