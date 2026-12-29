<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class SelectorParser
{
    private const COMBINATOR = '/\G\s*([>+~])\s*|\G\s+/';
    private const NAME = '(?:[\w-]|\\\\[0-9a-fA-F]{1,6}\s?|\\\\.|[^\x00-\x7f])+';
    private const SIMPLE_SELECTOR = '/\G(?:'
        . '(?<tag>(?:(?:\*|[\w-]*)\|)?(?:\*|(?!-?\d)' . self::NAME . '))'
        . '|#(?<id>' . self::NAME . ')'
        . '|\.(?<class>(?!-?\d)' . self::NAME . ')'
        . '|\[\s*(?:[\w*-]*\|)?(?<attribute>' . self::NAME . ')\s*(?:(?<operator>[~|^$*]?=)\s*(?<expected>"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|(?:[^\]\s\\\\]|\\\\[0-9a-fA-F]{1,6}\s?|\\\\.)+)\s*(?<flag>[iIsS])?\s*)?\]'
        . '|(?<colons>::?)(?<pseudo>[\w-]+)(?<argument>\((?:[^()"\']++|"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|(?&argument))*+\))?'
        . ')/s';
    private const LEGACY_PSEUDO_ELEMENTS = ['before', 'after', 'first-letter', 'first-line'];
    private const PSEUDO_ELEMENTS = [
        'before', 'after', 'first-letter', 'first-line', 'placeholder', 'selection', 'marker', 'backdrop', 'file-selector-button',
        'cue', 'view-transition', 'view-transition-group', 'view-transition-image-pair', 'view-transition-new',
        'view-transition-old', 'details-content', 'highlight', 'target-text', 'spelling-error', 'grammar-error',
    ];
    private const LOGICAL = ['not' => 'not', 'is' => 'is', 'where' => 'where', 'matches' => 'is', '-webkit-any' => 'is'];

    private readonly int $length;
    private int $offset = 0;
    private string $pseudoElement = '';
    /** @var list<CompoundSelector> */
    private array $compounds = [];

    private function __construct(private readonly string $source)
    {
        $this->length = strlen($source);
    }

    public static function parse(string $source): ?Selector
    {
        return (new self(trim($source)))->parseSelector(false);
    }

    private static function parseRelative(string $source, SubjectReference $subject): ?Selector
    {
        $parser = new self(trim($source));
        $anchor = new CompoundSelector('');
        $anchor->conditions[] = $subject;
        $parser->compounds[] = $anchor;

        return $parser->parseSelector(true);
    }

    private function parseSelector(bool $isRelative): ?Selector
    {
        while ($this->offset < $this->length) {
            $combinator = $this->consumeCombinator();
            if ($combinator === '' && $isRelative) {
                $combinator = ' ';
            }
            $isMisplaced = ($this->compounds === []) !== ($combinator === '');
            $isRelative = false;
            if ($isMisplaced || $this->pseudoElement !== '' || !$this->parseCompound($combinator)) {
                return null;
            }
        }

        return $this->compounds === [] ? null : new Selector(array_reverse($this->compounds), $this->pseudoElement);
    }

    private function consumeCombinator(): string
    {
        if (!preg_match(self::COMBINATOR, $this->source, $match, 0, $this->offset)) {
            return '';
        }
        $this->offset += strlen($match[0]);

        return $match[1] ?? ' ';
    }

    private function parseCompound(string $leftCombinator): bool
    {
        $start = $this->offset;
        $this->compounds[] = new CompoundSelector($leftCombinator);
        while (preg_match(self::SIMPLE_SELECTOR, $this->source, $match, PREG_UNMATCHED_AS_NULL, $this->offset)) {
            $isMisplacedTag = $match['tag'] !== null && $this->offset !== $start;
            if ($isMisplacedTag || !$this->addSimpleSelector($match)) {
                return false;
            }
            $this->offset += strlen($match[0]);
        }

        return $this->offset !== $start;
    }

    /** @param array<?string> $match */
    private function addSimpleSelector(array $match): bool
    {
        $compound = array_last($this->compounds);
        if ($match['tag'] !== null) {
            $name = strtolower(CssString::unescape(preg_replace('/^[^|]*\|/', '', $match['tag'])));
            $compound->tag = $name === '*' ? '' : $name;
        } elseif ($match['id'] !== null) {
            $id = CssString::unescape($match['id']);
            $isConflicting = $compound->id !== '' && $compound->id !== $id;
            $compound->id = $isConflicting ? "\0" : $id;
        } elseif ($match['class'] !== null) {
            $compound->classes[] = CssString::unescape($match['class']);
        } elseif ($match['attribute'] !== null) {
            $compound->conditions[] = self::createAttribute($match);
        } else {
            return $this->addPseudo($match);
        }

        return $this->pseudoElement === '';
    }

    /** @param array<?string> $match */
    private static function createAttribute(array $match): AttributeSelector
    {
        return new AttributeSelector(
            strtolower(CssString::unescape($match['attribute'])),
            $match['operator'],
            CssString::unquote($match['expected'] ?? ''),
            strtolower($match['flag'] ?? ''),
        );
    }

    /** @param array<?string> $match */
    private function addPseudo(array $match): bool
    {
        $name = strtolower($match['pseudo']);
        $argument = $match['argument'] === null ? null : trim(substr($match['argument'], 1, -1));
        if ($match['colons'] === '::' || in_array($name, self::LEGACY_PSEUDO_ELEMENTS, true)) {
            return match ($name) {
                'slotted' => $this->addSlotted($argument),
                'part' => $this->addPart($argument),
                default => $this->setPseudoElement($name),
            };
        }
        if ($this->pseudoElement !== '') {
            $this->pseudoElement .= ":$name";
            return PseudoClass::create($name, '') !== null;
        }
        if ($name === 'host' || $name === 'host-context') {
            return $this->addHost($name, $argument);
        }
        $condition = $this->createPseudoClass($name, $argument);
        if ($condition === null) {
            return false;
        }
        $compound = array_last($this->compounds);
        if ($condition instanceof RelationalPseudoClass) {
            $compound->conditions[] = $condition;
        } else {
            array_unshift($compound->conditions, $condition);
        }

        return true;
    }

    private function setPseudoElement(string $name): bool
    {
        if ($this->pseudoElement !== '' || (!in_array($name, self::PSEUDO_ELEMENTS, true) && !str_starts_with($name, '-webkit-'))) {
            return false;
        }
        $this->pseudoElement = $name;

        return true;
    }

    private function addSlotted(?string $argument): bool
    {
        $selectors = Selector::parseList($argument ?? '');
        if ($selectors === null || $selectors === []) {
            return false;
        }
        $compound = new CompoundSelector(Selector::SLOT_COMBINATOR);
        $compound->conditions[] = new LogicalPseudoClass('is', $selectors);
        $this->compounds[] = $compound;

        return true;
    }

    private function addPart(?string $argument): bool
    {
        $names = preg_split('/\s+/', $argument ?? '', -1, PREG_SPLIT_NO_EMPTY);
        if ($names === [] || $this->pseudoElement !== '') {
            return false;
        }
        $compound = new CompoundSelector(Selector::PART_COMBINATOR);
        $compound->conditions[] = new PartCondition(array_map(CssString::unescape(...), $names));
        $this->compounds[] = $compound;

        return true;
    }

    private function addHost(string $name, ?string $argument): bool
    {
        $compound = array_last($this->compounds);
        $compound->isHost = true;
        if ($argument === null) {
            return $name === 'host';
        }
        $selectors = Selector::parseList($argument);
        if ($selectors === null || $selectors === []) {
            return false;
        }
        $compound->conditions[] = $name === 'host' ? new LogicalPseudoClass('is', $selectors) : new ShadowContext($selectors);

        return true;
    }

    private function createPseudoClass(string $name, ?string $argument): ?SimpleSelector
    {
        if (isset(self::LOGICAL[$name])) {
            return $argument === null ? null : self::createLogical(self::LOGICAL[$name], $argument);
        }
        if ($name === 'has') {
            return self::createRelational($argument ?? '');
        }
        if (PositionalPseudoClass::isPositional($name)) {
            return PositionalPseudoClass::create($name, $argument ?? '');
        }

        return PseudoClass::create($name, $argument ?? '');
    }

    private static function createLogical(string $name, string $argument): ?LogicalPseudoClass
    {
        $parsed = array_map(self::parse(...), Splitter::split($argument, ','));
        $selectors = array_values(array_filter($parsed));
        $isInvalid = $name === 'not' && ($selectors === [] || count($selectors) !== count($parsed));

        return $isInvalid ? null : new LogicalPseudoClass($name, $selectors);
    }

    private static function createRelational(string $argument): ?RelationalPseudoClass
    {
        $subject = new SubjectReference();
        $selectors = [];
        foreach (Splitter::split($argument, ',') as $source) {
            $selector = self::parseRelative($source, $subject);
            if ($selector === null) {
                return null;
            }
            $selectors[] = $selector;
        }

        return $selectors === [] ? null : new RelationalPseudoClass($subject, $selectors);
    }
}
