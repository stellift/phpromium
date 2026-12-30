<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class RuleIndex
{
    private const ID = '/#((?:[\w-]|\\\\[0-9a-f]{1,6}\s?|\\\\.|[^\x00-\x7f])+)/i';
    private const SELECTOR_BITS = 12;
    private const MAX_SELECTORS = 1 << self::SELECTOR_BITS;

    /** @var list<StyleBlock> */
    private array $blocks = [];
    /** @var array<string,true> */
    public private(set) array $mentionedIds = [];
    /** @var array<string,list<int>> */
    private array $entriesByKey = [];

    public function isEmpty(): bool
    {
        return $this->blocks === [];
    }

    public function add(StyleBlock $block, string $prelude): void
    {
        $position = count($this->blocks) << self::SELECTOR_BITS;
        $this->blocks[] = $block;
        if (str_contains($prelude, '#')) {
            $this->recordIds($prelude);
        }
        $selectors = str_contains($prelude, '\\') ? self::parsedKeys($block) : SelectorKeys::of($prelude);
        foreach ($selectors as $index => $keys) {
            if ($index < self::MAX_SELECTORS) {
                $this->entriesByKey[$this->rarest($keys)][] = $position | $index;
            }
        }
    }

    private function recordIds(string $prelude): void
    {
        preg_match_all(self::ID, $prelude, $matches);
        foreach ($matches[1] as $id) {
            $this->mentionedIds[CssString::unescape($id)] = true;
        }
    }

    /** @return list<list<string>> */
    private static function parsedKeys(StyleBlock $block): array
    {
        $keys = [];
        for ($index = 0; ($selector = $block->selector($index)) !== null; $index++) {
            $keys[] = $selector->indexKeys();
        }

        return $keys;
    }

    /** @param non-empty-list<string> $keys */
    private function rarest(array $keys): string
    {
        $chosen = $keys[0];
        if (!isset($keys[1])) {
            return $chosen;
        }
        $smallest = PHP_INT_MAX;
        foreach ($keys as $key) {
            $size = isset($this->entriesByKey[$key]) ? count($this->entriesByKey[$key]) : 0;
            if ($size < $smallest) {
                $smallest = $size;
                $chosen = $key;
            }
        }

        return $chosen;
    }

    /**
     * @param list<string> $keys
     * @return list<array{int,StyleBlock,Selector}> position in the sheet, block and selector
     */
    public function lookUp(array $keys): array
    {
        $found = [];
        foreach ($keys as $key) {
            foreach ($this->entriesByKey[$key] ?? [] as $entry) {
                $position = $entry >> self::SELECTOR_BITS;
                $block = $this->blocks[$position];
                $selector = $block->selector($entry & self::MAX_SELECTORS - 1);
                if ($selector !== null) {
                    $found[] = [$position, $block, $selector];
                }
            }
        }

        return $found;
    }
}
