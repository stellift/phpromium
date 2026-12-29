<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Css\InheritedProperties;
use Phpromium\Dom\Node;
use Phpromium\Layout\Markers\InsideMarker;
use Phpromium\Layout\Markers\ListMarker;

final class BoxTree
{
    private const WHITESPACE = " \t\r\n\f";
    private const LEGACY_FLEX = ['-webkit-box' => true, '-webkit-inline-box' => true];
    private const DISPLAY_ALIASES = ['-webkit-flex' => 'flex', '-webkit-inline-flex' => 'inline-flex', 'flow-root' => 'flow-root', 'flow' => 'block'];
    private const KNOWN_DISPLAYS = [
        'inline', 'block', 'inline-block', 'list-item', 'flow-root', 'flex', 'inline-flex', 'grid', 'inline-grid',
        'table', 'inline-table', 'table-row', 'table-row-group', 'table-header-group', 'table-footer-group', 'table-cell', 'table-caption',
    ];
    private const COLUMN_TAGS = ['col' => true, 'colgroup' => true];
    private const VIEWPORT_PROPERTIES = ['overflow-x', 'overflow-y'];
    private const ROOT_IGNORES = [...self::VIEWPORT_PROPERTIES, 'position', 'float'];
    private const SPLIT_INLINE_IGNORES = [
        'width', 'height', 'min-width', 'max-width', 'min-height', 'max-height', 'margin-top', 'margin-bottom', 'margin-left', 'margin-right',
        'padding-top', 'padding-bottom', 'padding-left', 'padding-right', 'border-top-style', 'border-bottom-style', 'border-left-style',
        'border-right-style', 'overflow-x', 'overflow-y',
    ];

    /** @var array<int,bool> */
    private array $splitInlines = [];

    public function __construct(private readonly ?BoxMemory $memory = null) {}

    public static function root(Node $node): Box
    {
        return new Box($node, self::omit($node->style, self::ROOT_IGNORES), self::blockLevel(self::display($node->style)), omitted: self::ROOT_IGNORES);
    }

    /** @return list<Box> */
    public function children(Box $box): array
    {
        return $box->children ??= $this->build($box);
    }

    public function legend(Box $box): ?Box
    {
        $this->children($box);

        return $box->legend;
    }

    /** @return list<Box> */
    private function build(Box $box): array
    {
        $nodes = [];
        self::flatten($box->node, $nodes);
        if ($box->isFieldset) {
            $nodes = self::takeLegend($box, $nodes);
        }
        if ($box->display === 'list-item' && ListMarker::isInside($box)) {
            array_unshift($nodes, $marker = InsideMarker::create($box));
            $marker->tag === Node::TEXT && $this->memory?->noteNumberedText();
        }

        return match ($box->display) {
            'flex', 'inline-flex', 'grid', 'inline-grid' => $this->createItems($box, $nodes),
            'inline' => array_map($this->createInline(...), $nodes),
            'table', 'inline-table', 'table-row', 'table-row-group', 'table-header-group', 'table-footer-group' => $this->createTableParts($box, $nodes),
            default => $this->createFlow($box, $nodes),
        };
    }

    /**
     * @param list<Node> $nodes
     * @return list<Node>
     */
    private static function takeLegend(Box $fieldset, array $nodes): array
    {
        $position = array_find_key($nodes, static fn(Node $node) => $node->tag === 'legend' && !BoxType::isOutOfFlow($node));
        if ($position !== null) {
            $legend = $nodes[$position];
            $fieldset->legend = new Box($legend, $legend->style, self::blockLevel(self::display($legend->style)), isItem: true);
            unset($nodes[$position]);
        }

        return array_values($nodes);
    }

    /** @param list<Node> $nodes */
    private static function flatten(Node $parent, array &$nodes): void
    {
        $hidesText = $parent->tag === 'details' && !isset($parent->attributes['open']);
        foreach ([$parent->before, ...$parent->renderedChildren(), $parent->after] as $node) {
            $display = $node?->style['display'] ?? 'none';
            if ($display === 'none' || ($hidesText && $node->tag === Node::TEXT)) {
                continue;
            }
            if ($display === 'contents' && $node->tag !== Node::TEXT) {
                self::flatten($node, $nodes);
            } else {
                $nodes[] = $node;
            }
        }
    }

    /** @param array<string,mixed> $style */
    private static function display(array $style): string
    {
        $display = $style['display'] ?? 'inline';
        if (isset(self::LEGACY_FLEX[$display])) {
            $isClamped = ($style['-webkit-line-clamp'] ?? 'none') !== 'none';
            $inner = $isClamped ? 'block' : 'flex';

            return $display === '-webkit-box' ? ($isClamped ? 'flow-root' : 'flex') : "inline-$inner";
        }
        $display = self::DISPLAY_ALIASES[$display] ?? $display;

        return in_array($display, self::KNOWN_DISPLAYS, true) ? $display : 'block';
    }

    public static function blockLevel(string $display): string
    {
        return match ($display) {
            'inline', 'inline-block', 'table-cell', 'table-row', 'table-row-group', 'table-header-group', 'table-footer-group', 'table-caption' => 'block',
            'inline-flex' => 'flex',
            'inline-grid' => 'grid',
            'inline-table' => 'table',
            default => $display,
        };
    }

    private function create(Node $node, string $display, bool $isItem = false): Box
    {
        if ($this->memory === null) {
            return new Box($node, $node->style, $display, $isItem);
        }

        return $this->memory->find($node, $display, $isItem) ?? $this->memory->remember(new Box($node, $node->style, $display, $isItem));
    }

    private function createInline(Node $node): Box
    {
        $isOutOfFlow = BoxType::isOutOfFlow($node);
        $display = $node->tag === Node::TEXT ? 'inline' : self::display($node->style);
        if (str_starts_with($display, 'table-')) {
            $display = 'inline-block';
        }

        return $this->create($node, $isOutOfFlow ? self::blockLevel($display) : $display);
    }

    /**
     * @param list<Node> $nodes
     * @return list<Box>
     */
    private function createItems(Box $container, array $nodes): array
    {
        $items = $text = [];
        foreach ($nodes as $node) {
            if ($node->tag === Node::TEXT) {
                $text[] = $node;
                continue;
            }
            $this->flushTextItem($container, $text, $items);
            $items[] = $this->create($node, self::blockLevel(self::display($node->style)), isItem: true);
        }
        $this->flushTextItem($container, $text, $items);
        usort($items, static fn(Box $first, Box $second) => (int) ($first->style['order'] ?? 0) <=> (int) ($second->style['order'] ?? 0));

        return $items;
    }

    /**
     * @param list<Node> $text
     * @param list<Box> $items
     */
    private function flushTextItem(Box $container, array &$text, array &$items): void
    {
        if (array_any($text, static fn(Node $node) => !self::isBlank($node))) {
            $items[] = $item = new Box($container->node, self::anonymousStyle($container->style), 'block', isItem: true, isAnonymous: true, owner: $container);
            $item->children = array_map($this->createInline(...), $text);
            $item->hasInlineChildren = true;
        }
        $text = [];
    }

    /**
     * @param array<string,mixed> $style
     * @return array<string,mixed>
     */
    public static function anonymousStyle(array $style): array
    {
        return InheritedProperties::select($style) + ['display' => 'block'];
    }

    private static function isBlank(Node $node): bool
    {
        return $node->tag === Node::TEXT && strspn($node->text, self::WHITESPACE) === strlen($node->text);
    }

    private static function isCollapsibleBlank(Node $node): bool
    {
        return self::isBlank($node) && !str_starts_with($node->style['white-space'], 'pre');
    }

    /**
     * @param list<Node> $nodes
     * @return list<Box>
     */
    private function createTableParts(Box $container, array $nodes): array
    {
        $parts = $run = [];
        foreach ($nodes as $node) {
            $isPart = $node->tag !== Node::TEXT
                && (str_starts_with($node->style['display'], 'table-') || isset(self::COLUMN_TAGS[$node->tag]) || BoxType::isOutOfFlow($node));
            if ($isPart) {
                $this->flushCell($container, $run, $parts);
                $parts[] = new Box($node, $node->style, self::display($node->style), isItem: true);
            } elseif ($run !== [] || !self::isBlank($node)) {
                $run[] = $node;
            }
        }
        $this->flushCell($container, $run, $parts);

        return $parts;
    }

    /**
     * @param list<Node> $run
     * @param list<Box> $parts
     */
    private function flushCell(Box $container, array &$run, array &$parts): void
    {
        if ($run !== []) {
            $parts[] = $cell = new Box($container->node, self::anonymousStyle($container->style), 'table-cell', isItem: true, isAnonymous: true, owner: $container);
            $cell->children = $this->createFlow($cell, $run);
        }
        $run = [];
    }

    /**
     * @param list<Node> $nodes
     * @return list<Box>
     */
    private function createFlow(Box $container, array $nodes): array
    {
        if (!array_any($nodes, $this->bringsBlock(...))) {
            $container->hasInlineChildren = true;

            return array_map($this->createInline(...), $nodes);
        }
        $boxes = $run = [];
        foreach ($nodes as $node) {
            if ($this->bringsBlock($node)) {
                $this->flushRun($container, $run, $boxes);
                $boxes[] = $this->createBlock($node);
            } elseif ($run === [] && BoxType::isOutOfFlow($node)) {
                $boxes[] = $this->createInline($node);
            } elseif ($run !== [] || !self::isCollapsibleBlank($node)) {
                $run[] = $node;
            }
        }
        $this->flushRun($container, $run, $boxes);

        return $boxes;
    }

    private function bringsBlock(Node $node): bool
    {
        if ($node->tag === Node::TEXT || BoxType::isOutOfFlow($node)) {
            return false;
        }
        $display = self::display($node->style);
        if (!str_starts_with($display, 'inline')) {
            return true;
        }

        return $display === 'inline' && !BoxType::isReplaced($node) && $this->isSplit($node);
    }

    private function isSplit(Node $inline): bool
    {
        $id = spl_object_id($inline);
        if (!isset($this->splitInlines[$id])) {
            $nodes = [];
            self::flatten($inline, $nodes);
            $this->splitInlines[$id] = array_any($nodes, $this->bringsBlock(...));
        }

        return $this->splitInlines[$id];
    }

    private function createBlock(Node $node): Box
    {
        $display = self::display($node->style);
        if ($display !== 'inline') {
            return self::propagatesOverflow($node)
                ? new Box($node, self::omit($node->style, self::VIEWPORT_PROPERTIES), $display, omitted: self::VIEWPORT_PROPERTIES)
                : $this->create($node, $display);
        }

        return new Box($node, self::omit($node->style, self::SPLIT_INLINE_IGNORES), 'block', isAnonymous: true, omitted: self::SPLIT_INLINE_IGNORES);
    }

    /**
     * @param array<string,mixed> $style
     * @param list<string> $properties
     * @return array<string,mixed>
     */
    private static function omit(array $style, array $properties): array
    {
        return array_diff_key($style, array_flip($properties));
    }

    private static function propagatesOverflow(Node $node): bool
    {
        if ($node->tag !== 'body' || $node->parent?->tag !== 'html') {
            return false;
        }
        $root = $node->parent->style;

        return ($root['overflow-x'] ?? 'visible') === 'visible' && ($root['overflow-y'] ?? 'visible') === 'visible';
    }

    /**
     * @param list<Node> $run
     * @param list<Box> $boxes
     */
    private function flushRun(Box $container, array &$run, array &$boxes): void
    {
        if ($run !== []) {
            $boxes[] = $box = new Box($container->node, self::anonymousStyle($container->style), 'block', isAnonymous: true, owner: $container);
            $box->children = array_map($this->createInline(...), $run);
            $box->hasInlineChildren = true;
        }
        $run = [];
    }
}
