<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

use Phpromium\Js\Runtime\Strings;

final class Lexer
{
    private const KEYWORDS = [
        'break' => 1, 'case' => 1, 'catch' => 1, 'class' => 1, 'const' => 1, 'continue' => 1, 'debugger' => 1, 'default' => 1,
        'delete' => 1, 'do' => 1, 'else' => 1, 'export' => 1, 'extends' => 1, 'false' => 1, 'finally' => 1, 'for' => 1,
        'function' => 1, 'if' => 1, 'import' => 1, 'in' => 1, 'instanceof' => 1, 'new' => 1, 'null' => 1, 'return' => 1,
        'super' => 1, 'switch' => 1, 'this' => 1, 'throw' => 1, 'true' => 1, 'try' => 1, 'typeof' => 1, 'var' => 1,
        'void' => 1, 'while' => 1, 'with' => 1,
    ];
    private const VALUE_KEYWORDS = ['this', 'super', 'null', 'true', 'false'];
    private const CONTROL_KEYWORDS = ['if', 'while', 'for', 'with'];
    private const BLOCK_KEYWORDS = ['else', 'do', 'try', 'finally'];

    private const TRIVIA = '((?:[ \t\r\n\v\f]++|\xC2\xA0|\xEF\xBB\xBF|\xE2\x80[\xA8\xA9]|//[^\r\n]*+|/\*[^*]*+(?:\*(?!/)[^*]*+)*+\*/|<!--[^\r\n]*+)*+)';
    private const NAME = '(\#?+)((?!\d)(?:[\w$\x80-\xff]|\\\\u(?:[\da-fA-F]{4}|\{[\da-fA-F]+\}))++)';
    private const NUMBER = '((?:0[xX][\da-fA-F_]++|0[bB][01_]++|0[oO][0-7_]++|(?:\d[\d_]*+(?:\.[\d_]*+)?|\.\d[\d_]*+)(?:[eE][+-]?\d++)?)n?)';
    private const PUNCTUATOR = '(>>>=|\.\.\.|===|!==|\*\*=|<<=|>>=|>>>|&&=|\|\|=|\?\?=|=>|==|!=|<=|>=|&&|\|\||\?\?|\?\.(?!\d)|\+\+|--|\+=|-=|\*=|/=|%=|&=|\|=|\^=|<<|>>|\*\*|[{}()\[\];,<>+\-*/%&|^!\~?:=.])';
    private const TOKEN = '~' . self::TRIVIA . '(?:' . self::NAME . '|' . self::NUMBER . '|' . self::PUNCTUATOR . ')?+~A';
    private const STRING = '~"((?:[^"\\\\\n]++|\\\\.)*+)"|\'((?:[^\'\\\\\n]++|\\\\.)*+)\'~As';
    private const TEMPLATE_CHUNK = '~((?:[^`\\\\$]++|\\\\.|\$(?!\{))*+)(`|\$\{)~As';
    private const REGEXP = '~/((?:[^/\\\\\[\n]++|\\\\.|\[(?:[^\]\\\\\n]++|\\\\.)*+\])++)/([a-z]*+)~A';
    private const INVALID_ESCAPE = '~(?<!\\\\)(?:\\\\\\\\)*+\\\\(?:u(?![\da-fA-F]{4}|\{[\da-fA-F]+\})|x(?![\da-fA-F]{2})|[1-9]|0\d)~';

    private const SIMPLE_ESCAPES = ['n' => "\n", 't' => "\t", 'r' => "\r", 'b' => "\x08", 'f' => "\f", 'v' => "\v", "\n" => '', "\r\n" => ''];

    /** @var list<Token> */
    private array $tokens = [];
    /** @var array<int,int> */
    private array $matching = [];
    /** @var list<array{string,int,bool}> */
    private array $open = [];
    private bool $closedStatement = false;
    private readonly string $source;

    private function __construct(private readonly ScriptSource $script, private int $offset, private readonly int $end)
    {
        $this->source = $script->text;
    }

    /** @return array{list<Token>, array<int,int>} */
    public static function tokenize(ScriptSource $source, int $start = 0, ?int $end = null): array
    {
        $lexer = new self($source, $start, $end ?? strlen($source->text));
        $lexer->run($start);

        return [$lexer->tokens, $lexer->matching];
    }

    public static function unescape(string $text): string
    {
        if (!str_contains($text, '\\')) {
            return $text;
        }
        $pattern = '~\\\\(?:u([dD][89abAB][\da-fA-F]{2})\\\\u([dD][c-fC-F][\da-fA-F]{2})|u([\da-fA-F]{4})|u\{([\da-fA-F]+)\}|x([\da-fA-F]{2})|([0-3][0-7]{0,2}|[4-7][0-7]?)|(\r\n|\xE2\x80[\xA8\xA9]|.))~s';

        return preg_replace_callback($pattern, static function (array $match): string {
            if ($match[1] !== '') {
                return Strings::fromCodePoint(0x10000 + ((hexdec($match[1]) & 0x3FF) << 10) + (hexdec($match[2]) & 0x3FF));
            }
            $hexadecimal = ($match[3] ?? '') . ($match[4] ?? '') . ($match[5] ?? '');
            if ($hexadecimal !== '') {
                return Strings::fromCodePoint((int) hexdec($hexadecimal));
            }
            if (($match[6] ?? '') !== '') {
                return Strings::fromCodePoint((int) octdec($match[6]));
            }

            return self::SIMPLE_ESCAPES[$match[7]] ?? $match[7];
        }, $text);
    }

    private function run(int $start): void
    {
        if ($start === 0 && str_starts_with($this->source, '#!')) {
            $this->offset = strcspn($this->source, "\n");
        }
        $functions = $this->script->functions();
        while (true) {
            preg_match(self::TOKEN, $this->source, $match, 0, $this->offset);
            $trivia = $match[1];
            $this->offset += strlen($trivia);
            $newline = $trivia !== '' && strpbrk($trivia, "\r\n") !== false;
            if ($this->offset >= $this->end) {
                $this->push(Token::END, null, 0, $newline);
                return;
            }
            if (isset($functions[$this->offset]) && $this->offset !== $start) {
                $this->pushFunction($functions[$this->offset], $newline);
            } else {
                $this->scanToken($match, $newline);
            }
        }
    }

    private function pushFunction(PreparsedFunction $function, bool $newline): void
    {
        $this->push(Token::FUNCTION, $function, $function->end - $this->offset, $newline);
    }

    /** @param list<string> $match */
    private function scanToken(array $match, bool $newline): void
    {
        if (isset($match[5])) {
            $this->scanPunctuator($match[5], $newline);
        } elseif (isset($match[4])) {
            $this->scanNumber($match[4], $newline);
        } elseif (isset($match[3])) {
            $name = $match[3];
            $type = $match[2] !== '' ? Token::PRIVATE_NAME : (isset(self::KEYWORDS[$name]) ? Token::KEYWORD : Token::NAME);
            $this->push($type, str_contains($name, '\\') ? self::unescape($name) : $name, strlen($match[2]) + strlen($name), $newline);
        } else {
            $this->scanQuoted($this->source[$this->offset], $newline);
        }
    }

    private function scanQuoted(string $character, bool $newline): void
    {
        if ($character === '"' || $character === "'") {
            $this->scanString($newline);
        } elseif ($character === '`') {
            $this->offset++;
            $this->scanTemplate($newline, true);
        } else {
            throw SyntaxError::at("Unexpected character '$character'", $this->source, $this->offset);
        }
    }

    private function scanNumber(string $text, bool $newline): void
    {
        if ($text[-1] === 'n') {
            $this->push(Token::BIGINT, strtolower(str_replace('_', '', substr($text, 0, -1))), strlen($text), $newline);
        } else {
            $this->push(Token::NUMBER, self::parseNumber($text), strlen($text), $newline);
        }
    }

    private function scanString(bool $newline): void
    {
        if (preg_match(self::STRING, $this->source, $match, 0, $this->offset) !== 1) {
            throw SyntaxError::at('Unterminated string', $this->source, $this->offset);
        }
        $this->push(Token::STRING, self::unescape($match[2] ?? $match[1]), strlen($match[0]), $newline);
    }

    private function scanTemplate(bool $newline, bool $isHead): void
    {
        if (preg_match(self::TEMPLATE_CHUNK, $this->source, $match, 0, $this->offset) !== 1) {
            throw SyntaxError::at('Unterminated template', $this->source, $this->offset);
        }
        $isTail = $match[2] === '`';
        $raw = str_replace("\r\n", "\n", $match[1]);
        $cooked = preg_match(self::INVALID_ESCAPE, $raw) === 1 ? null : self::unescape($raw);
        $this->push(Token::TEMPLATE, new TemplateChunk($cooked, $raw, $isTail, $isHead), strlen($match[0]), $newline);
        if (!$isTail) {
            $this->open[] = ['`', -1, false];
        }
    }

    private function scanPunctuator(string $text, bool $newline): void
    {
        if ($text[0] === '/' && $this->regexpAllowed() && preg_match(self::REGEXP, $this->source, $match, 0, $this->offset) === 1) {
            $this->push(Token::REGEXP, [$match[1], $match[2]], strlen($match[0]), $newline);
            return;
        }
        if ($text === '}' && $this->open !== [] && end($this->open)[0] === '`') {
            array_pop($this->open);
            $this->offset++;
            $this->scanTemplate($newline, false);
            return;
        }
        $previous = end($this->tokens) ?: null;
        $index = count($this->tokens);
        if ($text === '(' || $text === '[' || $text === '{') {
            $this->open[] = [$text, $index, $text === '{' ? self::opensBlock($previous) : self::opensControlHead($previous)];
        } elseif ($text === ')' || $text === ']' || $text === '}') {
            [, $opening, $this->closedStatement] = array_pop($this->open) ?? throw SyntaxError::at("Unexpected '$text'", $this->source, $this->offset);
            $this->matching[$opening] = $index;
        }
        $this->push(Token::PUNCTUATOR, $text, strlen($text), $newline);
    }

    private static function opensControlHead(?Token $previous): bool
    {
        return $previous?->type === Token::KEYWORD && in_array($previous->value, self::CONTROL_KEYWORDS, true);
    }

    private static function opensBlock(?Token $previous): bool
    {
        if ($previous === null || $previous->type === Token::NAME) {
            return true;
        }
        if ($previous->type === Token::KEYWORD) {
            return in_array($previous->value, self::BLOCK_KEYWORDS, true);
        }

        return $previous->type === Token::PUNCTUATOR && in_array($previous->value, [')', ';', '{', '}', '=>'], true);
    }

    private function regexpAllowed(): bool
    {
        $previous = end($this->tokens);
        if (!$previous) {
            return true;
        }

        return match ($previous->type) {
            Token::KEYWORD => !in_array($previous->value, self::VALUE_KEYWORDS, true),
            Token::TEMPLATE => !$previous->value->isTail,
            Token::FUNCTION => true,
            Token::PUNCTUATOR => match ($previous->value) {
                ')', '}' => $this->closedStatement,
                ']', '++', '--' => false,
                default => true,
            },
            default => false,
        };
    }

    private static function parseNumber(string $text): int|float
    {
        $text = strtolower(str_replace('_', '', $text));
        if (strlen($text) > 1 && $text[0] === '0' && strspn($text, '01234567') === strlen($text)) {
            return octdec($text);
        }
        $value = match (substr($text, 0, 2)) {
            '0x' => hexdec(substr($text, 2)),
            '0b' => bindec(substr($text, 2)),
            '0o' => octdec(substr($text, 2)),
            default => strpbrk($text, '.e') === false && strlen($text) < 16 ? (int) $text : (float) $text,
        };

        return is_float($value) && $value === floor($value) && abs($value) < 2 ** 53 ? (int) $value : $value;
    }

    private function push(string $type, mixed $value, int $length, bool $newline): void
    {
        $this->tokens[] = new Token($type, $value, $this->offset, $this->offset + $length, $newline);
        $this->offset += $length;
    }
}
