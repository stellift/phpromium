<?php

declare(strict_types=1);

namespace Phpromium\Html;

final class Tokenizer
{
    private const TAG = '~\G<(/?)([a-zA-Z][^\s/>]*)((?:[^\s/>=][^\s/>=]*+|=(?:\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s>"\']?[^\s>]*+))|[\s/]++)*+)>~';
    private const ATTRIBUTE = '~([^\s/>][^\s/>=]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]*)))?~';
    private const COMMENT = '~\G<!--(?:-?>|(.*?)(?:--!?>|$))~sD';
    private const DOCTYPE = '~\G<!doctype\s*([^\s>]*)([^>]*)>~i';
    private const BOGUS_COMMENT = '~\G<(?:[!/]|(?=\?))([^>]*)>~';

    private string $source;
    private int $offset = 0;

    public function __construct(string $source, private readonly bool $isComplete = true)
    {
        $this->source = self::normalize($source);
    }

    private static function normalize(string $source): string
    {
        return str_contains($source, "\r") ? str_replace(["\r\n", "\r"], "\n", $source) : $source;
    }

    public function takeRemainder(): string
    {
        $remainder = substr($this->source, $this->offset);
        $this->source = '';
        $this->offset = 0;

        return $remainder;
    }

    public function prepend(string $markup): void
    {
        if ($markup !== '') {
            $this->source = $markup . $this->takeRemainder();
        }
    }

    public function next(): ?Token
    {
        $length = strlen($this->source);
        if ($this->offset >= $length) {
            return null;
        }
        if ($this->source[$this->offset] !== '<') {
            return $this->consumeText(strpos($this->source, '<', $this->offset));
        }
        if (preg_match(self::TAG, $this->source, $match, 0, $this->offset)) {
            return $this->consumeTag($match);
        }

        return $this->consumeDeclaration();
    }

    private function consumeText(int|false $end): Token
    {
        $end = $end === false ? strlen($this->source) : $end;
        $text = substr($this->source, $this->offset, $end - $this->offset);
        $this->offset = $end;

        return new Token(Token::TEXT, Text::decodeEntities($text));
    }

    /** @param list<string> $match */
    private function consumeTag(array $match): ?Token
    {
        $tag = strtolower($match[2]);
        $end = $this->offset + strlen($match[0]);
        if ($match[1] !== '') {
            $this->offset = $end;
            return new Token(Token::END, $tag);
        }
        if (!$this->isComplete && in_array($tag, Elements::RAW, true) && stripos($this->source, "</$tag", $end) === false) {
            return null;
        }
        $this->offset = $end;

        return new Token(Token::START, $tag, self::parseAttributes($match[3]), str_ends_with($match[3], '/'));
    }

    /** @return array<string,string> */
    private static function parseAttributes(string $source): array
    {
        $attributes = [];
        if ($source === '' || trim($source) === '') {
            return $attributes;
        }
        preg_match_all(self::ATTRIBUTE, $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $value = ($match[2] ?? '') . ($match[3] ?? '') . ($match[4] ?? '');
            $attributes[strtolower($match[1])] ??= Text::decodeEntities($value);
        }

        return $attributes;
    }

    private function consumeDeclaration(): ?Token
    {
        if (!$this->isComplete && strpos($this->source, '>', $this->offset) === false) {
            return null;
        }
        [$kind, $match] = match (true) {
            preg_match(self::COMMENT, $this->source, $match, 0, $this->offset) === 1 => [Token::COMMENT, $match],
            preg_match(self::DOCTYPE, $this->source, $match, 0, $this->offset) === 1 => [Token::DOCTYPE, $match],
            preg_match(self::BOGUS_COMMENT, $this->source, $match, 0, $this->offset) === 1 => [Token::COMMENT, $match],
            default => [Token::TEXT, ['<', '<']],
        };
        $this->offset += strlen($match[0]);

        return new Token($kind, $match[1] ?? '', $kind === Token::DOCTYPE ? DoctypeParser::parse($match[1], $match[2]) : []);
    }

    public function consumeRaw(string $tag): string
    {
        $found = preg_match("~</$tag(?=[\\s/>])~i", $this->source, $match, PREG_OFFSET_CAPTURE, $this->offset);
        $end = $found ? $match[0][1] : strlen($this->source);
        $raw = substr($this->source, $this->offset, $end - $this->offset);
        $close = $found ? strpos($this->source, '>', $end) : false;
        $this->offset = $close === false ? strlen($this->source) : $close + 1;

        return $raw;
    }
}
