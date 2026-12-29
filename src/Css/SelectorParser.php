<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class SelectorParser
{
    private const COMBINATOR = '/\G\s*([>+~])\s*|\G\s+/';
    private const SIMPLE_SELECTOR = '/\G(?:'
        . '(?<tag>\*|[a-zA-Z][\w-]*)'
        . '|#(?<id>(?:[\w-]|\\\\.|[^\x00-\x7f])+)'
        . '|\.(?<class>(?:[\w-]|\\\\.|[^\x00-\x7f])+)'
        . '|\[\s*(?<attribute>[\w-]+)\s*(?:(?<operator>[~|^$*]?=)\s*(?<expected>"[^"]*"|\'[^\']*\'|[^\]\s]+)[^\]]*)?\]'
        . '|(?<colons>::?)(?<pseudo>[\w-]+)(?<argument>\((?:[^()]|\([^()]*\))*\))?'
        . ')/';
    private const PSEUDO_ELEMENTS = ['before', 'after', 'first-letter', 'first-line'];

    private readonly int $length;
    private int $offset = 0;

    private function __construct(private readonly string $source)
    {
        $this->length = strlen($source);
    }

    public static function parse(string $source): ?Selector
    {
        return (new self(trim($source)))->parseSelector();
    }

    private function parseSelector(): ?Selector
    {
        $compounds = [];
        while ($this->offset < $this->length) {
            $combinator = $this->consumeCombinator();
            if ($this->offset === $this->length) {
                break;
            }
            $compound = $this->parseCompound($combinator);
            if ($compound === null) {
                return null;
            }
            $compounds[] = $compound;
        }

        return $compounds === [] ? null : new Selector(array_reverse($compounds));
    }

    private function consumeCombinator(): string
    {
        $combinator = '';
        while (preg_match(self::COMBINATOR, $this->source, $match, 0, $this->offset)) {
            $combinator = $match[1] ?? ' ';
            $this->offset += strlen($match[0]);
        }

        return $combinator;
    }

    private function parseCompound(string $leftCombinator): ?CompoundSelector
    {
        $start = $this->offset;
        $compound = new CompoundSelector($leftCombinator);
        while (preg_match(self::SIMPLE_SELECTOR, $this->source, $match, PREG_UNMATCHED_AS_NULL, $this->offset)) {
            $isMisplacedTag = $match['tag'] !== null && $this->offset !== $start;
            if ($isMisplacedTag || !self::addSimpleSelector($compound, $match)) {
                return null;
            }
            $this->offset += strlen($match[0]);
        }

        return $this->offset === $start ? null : $compound;
    }

    /** @param array<?string> $match */
    private static function addSimpleSelector(CompoundSelector $compound, array $match): bool
    {
        if ($match['tag'] !== null) {
            $compound->tag = $match['tag'] === '*' ? '' : strtolower($match['tag']);
        } elseif ($match['id'] !== null) {
            $compound->id = stripslashes($match['id']);
        } elseif ($match['class'] !== null) {
            $compound->classes[] = stripslashes($match['class']);
        } else {
            $condition = $match['attribute'] !== null ? self::createAttribute($match) : self::createPseudoClass($match);
            if ($condition === null) {
                return false;
            }
            $compound->conditions[] = $condition;
        }

        return true;
    }

    /** @param array<?string> $match */
    private static function createAttribute(array $match): AttributeSelector
    {
        return new AttributeSelector(strtolower($match['attribute']), $match['operator'], trim($match['expected'] ?? '', '"\''));
    }

    /** @param array<?string> $match */
    private static function createPseudoClass(array $match): ?SimpleSelector
    {
        $name = $match['pseudo'];
        if ($match['colons'] === '::' || in_array($name, self::PSEUDO_ELEMENTS, true)) {
            return null;
        }
        $argument = substr($match['argument'] ?? '', 1, -1);
        if (!in_array($name, LogicalPseudoClass::NAMES, true)) {
            return new PseudoClass($name, $argument);
        }
        $selectors = array_values(array_filter(array_map(self::parse(...), Splitter::split($argument, ','))));

        return $selectors === [] ? null : new LogicalPseudoClass($name === 'not', $selectors);
    }
}
