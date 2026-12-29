<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class RegExpPattern
{
    private const MAX_CACHED = 2000;
    private const TOKENS = '~\\\\u\{([\da-fA-F]+)\}|\\\\u([\da-fA-F]{4})|\\\\x[\da-fA-F]{2}|\\\\[wWdDsS]-|\\\\c[A-Za-z]|\\\\.|\[\^\]|\[\]|\{,|[\[\]\~]|[^\\\\\[\]\~{]+|\{~s';
    private const SPACES = '\s\x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';
    private const LITERAL_ESCAPE = '~^\\\\[aeghijlmoqyzACEFGHIJKLMNOQRTUVXYZux]$~';

    /** @var array<string,RegExpPattern> */
    private static array $cache = [];

    private readonly string $joined;
    private readonly string $modifiers;
    private readonly bool $hasUnicodeFlag;
    private readonly bool $needsUnicode;
    /** @var array<int,string> */
    private array $compiled = [];
    private int $sharedGroups = 0;

    private function __construct(string $source, string $flags)
    {
        $this->joined = self::joinSurrogates($source);
        $this->hasUnicodeFlag = strpbrk($flags, 'uv') !== false;
        $this->modifiers = 'D' . implode('', array_intersect(['i', 'm', 's'], str_split($flags))) . (str_contains($flags, 'y') ? 'A' : '');
        $this->needsUnicode = $this->hasUnicodeFlag || preg_match('/\\\\u|[\x80-\xff]/', $this->joined) === 1;
    }

    public static function of(string $source, string $flags): self
    {
        if (count(self::$cache) > self::MAX_CACHED) {
            self::$cache = [];
        }

        return self::$cache["$flags/$source"] ??= new self($source, $flags);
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
        if ($found === false && preg_last_error() === PREG_BAD_UTF8_ERROR) {
            $found = preg_match($pattern, Strings::toWellFormed($text), $groups, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL, $offset);
        }

        if ($found !== 1) {
            return null;
        }

        return $this->sharedGroups === 0 ? $groups : array_slice($groups, 0, -2 * $this->sharedGroups, true);
    }

    private function compile(bool $isUnicode): string
    {
        if (!isset($this->compiled[(int) $isUnicode])) {
            $pattern = $this->translate($isUnicode);
            if (preg_match('/\)\{\d*,?\d{3}/', $pattern) === 1) {
                [$pattern, $this->sharedGroups] = SharedRepetitions::apply($pattern);
            }
            $this->compiled[(int) $isUnicode] = "~(*ANYCRLF)$pattern~{$this->modifiers}" . ($isUnicode ? 'u' : '');
        }

        return $this->compiled[(int) $isUnicode];
    }

    private function translate(bool $isUnicode): string
    {
        $isInClass = false;

        return preg_replace_callback(self::TOKENS, function (array $match) use ($isUnicode, &$isInClass): string {
            $code = ($match[1] ?? '') . ($match[2] ?? '');
            if ($code !== '') {
                return "\\x{{$code}}";
            }

            return $isInClass ? $this->translateInClass($match[0], $isUnicode, $isInClass) : $this->translateOutsideClass($match[0], $isUnicode, $isInClass);
        }, $this->joined);
    }

    private function translateInClass(string $token, bool $isUnicode, bool &$isInClass): string
    {
        $isInClass = $token !== ']' && $token !== '[]';
        if (strlen($token) === 3 && $token[0] === '\\' && $token[2] === '-') {
            return $this->translateInClass(substr($token, 0, 2), $isUnicode, $isInClass) . '\-';
        }

        return match ($token) {
            '[', '~' => "\\$token",
            '[]' => '\[]',
            '[^]' => '\[^]',
            '\s' => $isUnicode ? self::SPACES : $token,
            default => $this->translateEscape($token),
        };
    }

    private function translateOutsideClass(string $token, bool $isUnicode, bool &$isInClass): string
    {
        $isInClass = $token === '[';
        if (strlen($token) === 3 && $token[0] === '\\' && $token[2] === '-') {
            return $this->translateOutsideClass(substr($token, 0, 2), $isUnicode, $isInClass) . '-';
        }

        return match ($token) {
            '[^]' => '[\s\S]',
            '[]' => '(?!)',
            '~', ']' => "\\$token",
            '{,' => '\{,',
            '\s' => $isUnicode ? '[' . self::SPACES . ']' : $token,
            '\S' => $isUnicode ? '[^' . self::SPACES . ']' : $token,
            default => $this->translateEscape($token),
        };
    }

    private function translateEscape(string $token): string
    {
        return match (true) {
            $token === '\/' => '/',
            $token === '\v' => '\x0B',
            $token === '\0' => '\x00',
            $token === '\p', $token === '\P' => $this->hasUnicodeFlag ? $token : $token[1],
            preg_match(self::LITERAL_ESCAPE, $token) === 1 => $token[1],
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
