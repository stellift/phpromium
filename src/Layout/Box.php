<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Layout\Columns\ColumnGrid;
use Phpromium\Layout\Inline\InlineItem;
use Phpromium\Layout\Inline\InlineMetrics;
use Phpromium\Layout\Markers\InsideMarker;
use Phpromium\Layout\Table\BorderCollapser;
use Phpromium\Layout\Table\CollapsedBorders;
use Phpromium\Layout\Table\TableGrid;

final class Box
{
    private const QUIRKY_UNIT = '__qem';
    private const QUIRKY_CONTAINERS = ['body' => true, 'td' => true, 'th' => true];
    private const UNITS_PER_PIXEL = 64;
    private const POSITIONED = ['relative' => true, 'absolute' => true, 'fixed' => true, 'sticky' => true];
    private const CONTAINING = ['transform', 'translate', 'scale', 'rotate', 'perspective', 'filter', 'backdrop-filter'];

    public readonly float $fontSize;
    public readonly string $position;
    public readonly bool $isText;
    public readonly bool $isReplaced;
    public readonly bool $isAbsolute;
    public readonly bool $isFloating;
    public readonly bool $isInline;
    public readonly bool $isInlineLevel;
    public readonly bool $isIsolated;
    public readonly bool $usesContainerHeight;
    public readonly bool $isMulticol;
    public readonly bool $hasContainedWidth;
    public readonly bool $hasContainedHeight;
    public readonly bool $isFieldset;
    /** @var ?list<Box> */
    public ?array $children = null;
    public bool $hasInlineChildren = false;
    public ?Box $legend = null;
    /** @var ?array{float,float} */
    public ?array $outerSizes = null;
    /** @var ?array{float,float} */
    public ?array $contentSizes = null;
    public ?CollapsedMargin $marginBefore = null;
    /** @var ?list<InlineItem> */
    public ?array $inlineItems = null;
    public ?InlineMetrics $inlineMetrics = null;
    public readonly LayoutCache $cache;
    public int $generation = 0;
    public ?TableGrid $tableGrid = null;
    public ?CollapsedBorders $collapsedBorders = null;
    private ?BoxEdges $edges = null;
    private float $edgesBase = 0.0;
    private bool $hasRelativePadding = false;

    /**
     * @param array<string,mixed> $style
     * @param list<string> $omitted properties of the node that the box ignores
     */
    public function __construct(
        public readonly Node $node,
        public private(set) array $style,
        public readonly string $display,
        public readonly bool $isItem = false,
        public readonly bool $isAnonymous = false,
        public readonly ?Box $owner = null,
        private readonly array $omitted = [],
    ) {
        $this->cache = new LayoutCache();
        $this->fontSize = $style['font-size'];
        $this->isText = $node->tag === Node::TEXT && !$isAnonymous;
        $this->isReplaced = !$isAnonymous && BoxType::isReplaced($node);
        $this->position = $style['position'] ?? 'static';
        $this->isAbsolute = $this->position === 'absolute' || $this->position === 'fixed';
        $float = $style['float'] ?? 'none';
        $this->isFloating = !$isItem && !$this->isAbsolute && ($float === 'left' || $float === 'right');
        $this->isInline = $display === 'inline' && !$this->isText && !$this->isReplaced;
        $this->isInlineLevel = $this->isText || str_starts_with($display, 'inline');
        $containment = isset($style['contain']) || isset($style['container-type']) ? ($style['contain'] ?? '') . ' ' . ($style['container-type'] ?? '') : '';
        $this->hasContainedWidth = $containment !== '' && preg_match('/\b(?:(?:inline-)?size|strict)\b/', $containment) === 1;
        $this->hasContainedHeight = $this->hasContainedWidth && preg_match('/(?<!inline-)\bsize\b|\bstrict\b/', $containment) === 1;
        $this->isFieldset = $node->tag === 'fieldset' && !$isAnonymous;
        $this->isMulticol = (isset($style['column-count']) || isset($style['column-width'])) && ColumnGrid::isRequestedBy($this);
        $this->isIsolated = !$isAnonymous && ($isItem || $this->isAbsolute || $this->isFloating || $this->isReplaced
            || ($display !== 'block' && $display !== 'list-item') || $node->tag === 'html' || $this->isFieldset || $this->clips() || $this->isContained() || $this->hasContainedWidth || $this->isMulticol || ($style['column-span'] ?? 'none') === 'all');
        $this->usesContainerHeight = $isAnonymous || str_contains(($style['height'] ?? '') . ($style['min-height'] ?? '') . ($style['max-height'] ?? ''), '%');
    }

    public function restyle(): void
    {
        $this->owner?->restyle();
        if (isset($this->node->attributes[InsideMarker::FLAG])) {
            InsideMarker::recolor($this->node);
        }
        $this->style = $this->owner === null
            ? ($this->omitted === [] ? $this->node->style : array_diff_key($this->node->style, array_flip($this->omitted)))
            : BoxTree::anonymousStyle($this->owner->style);
    }

    /** @param ?int $keptGeneration of the boxes that another tree took over */
    public function release(?int $keptGeneration = null): void
    {
        if ($this->generation === $keptGeneration) {
            return;
        }
        if ($this->node->box === $this) {
            $this->node->box = null;
        }
        $children = $this->children ?? [];
        $items = $this->inlineItems ?? [];
        $this->children = $this->inlineItems = null;
        $this->cache->clear();
        $this->legend?->release($keptGeneration);
        $this->legend = null;
        foreach ($children as $child) {
            $child->release($keptGeneration);
        }
        foreach ($items as $item) {
            $item->box === $this || $item->box->release($keptGeneration);
        }
    }

    public function length(string $property, ?float $percentageBase): ?float
    {
        $length = isset($this->style[$property]) ? StyleLength::resolve($this->style[$property], $this->fontSize, $percentageBase) : null;

        return $length === null ? null : (int) ($length * self::UNITS_PER_PIXEL) / self::UNITS_PER_PIXEL;
    }

    public function hasQuirkyMargin(string $side): bool
    {
        return str_ends_with($this->style["margin-$side"] ?? '', self::QUIRKY_UNIT);
    }

    public function dropsQuirkyMargins(): bool
    {
        return !$this->isAnonymous && isset(self::QUIRKY_CONTAINERS[$this->node->tag]);
    }

    public function margin(string $side, float $containerWidth): float
    {
        $value = $this->style["margin-$side"] ?? null;

        return $value === null ? 0.0 : (int) ((StyleLength::resolve($value, $this->fontSize, $containerWidth) ?? 0.0) * self::UNITS_PER_PIXEL) / self::UNITS_PER_PIXEL;
    }

    public function hasAutoMargin(string $side): bool
    {
        return ($this->style["margin-$side"] ?? '') === 'auto';
    }

    public function edges(float $containerWidth): BoxEdges
    {
        if ($this->edges !== null && ($this->edgesBase === $containerWidth || !$this->hasRelativePadding)) {
            return $this->edges;
        }
        $this->edgesBase = $containerWidth;
        $this->hasRelativePadding = false;
        if (($this->display === 'table' || $this->display === 'inline-table') && $this->style['border-collapse'] === 'collapse' && !$this->isAnonymous) {
            return $this->edges = $this->collapsedTableEdges();
        }

        return $this->edges = $this->isAnonymous && $this->collapsedBorders === null ? BoxEdges::none() : new BoxEdges(
            $this->collapsedBorders->top ?? $this->borderWidth('top'),
            $this->collapsedBorders->right ?? $this->borderWidth('right'),
            $this->collapsedBorders->bottom ?? $this->borderWidth('bottom'),
            $this->collapsedBorders->left ?? $this->borderWidth('left'),
            $this->padding('top', $containerWidth),
            $this->padding('right', $containerWidth),
            $this->padding('bottom', $containerWidth),
            $this->padding('left', $containerWidth),
        );
    }

    private function collapsedTableEdges(): BoxEdges
    {
        if ($this->collapsedBorders === null) {
            BorderCollapser::resolve($this);
        }
        $borders = $this->collapsedBorders;

        return new BoxEdges($borders->top, $borders->right, $borders->bottom, $borders->left, 0.0, 0.0, 0.0, 0.0);
    }

    private function padding(string $side, float $containerWidth): float
    {
        $value = $this->style["padding-$side"] ?? null;

        if ($value === null) {
            return 0.0;
        }
        $this->hasRelativePadding = $this->hasRelativePadding || str_contains((string) $value, '%');

        return max(0.0, (int) ((StyleLength::resolve($value, $this->fontSize, $containerWidth) ?? 0.0) * self::UNITS_PER_PIXEL) / self::UNITS_PER_PIXEL);
    }

    private function borderWidth(string $side): float
    {
        return ($this->style["border-$side-style"] ?? 'none') !== 'none' ? BoxMetrics::borderWidth($this->node, $side) : 0.0;
    }

    public function isBorderBox(): bool
    {
        return ($this->style['box-sizing'] ?? '') === 'border-box';
    }

    public function borderBoxLength(string $property, ?float $percentageBase, float $edges): ?float
    {
        $length = $this->length($property, $percentageBase);

        return $length === null ? null : max($edges, $this->isBorderBox() ? $length : $length + $edges);
    }

    public function aspectRatio(): ?float
    {
        if ($this->isReplaced || !preg_match('~([\d.]+)(?:\s*/\s*([\d.]+))?~', $this->style['aspect-ratio'] ?? '', $match)) {
            return null;
        }
        $ratio = (float) $match[1] / ((float) ($match[2] ?? 1) ?: 1);

        return $ratio > 0 ? $ratio : null;
    }

    public function overflow(string $axis): string
    {
        $own = $this->style["overflow-$axis"] ?? 'visible';
        if ($own !== 'visible') {
            return $own;
        }
        $other = $this->style[$axis === 'x' ? 'overflow-y' : 'overflow-x'] ?? 'visible';

        return $other === 'visible' || $other === 'clip' ? 'visible' : 'auto';
    }

    public function isScrollContainer(): bool
    {
        $overflow = $this->overflow('y');

        return $overflow !== 'visible' && $overflow !== 'clip' && !$this->isAnonymous;
    }

    public function clips(): bool
    {
        return isset($this->style['overflow-x']) || isset($this->style['overflow-y'])
            ? $this->overflow('x') !== 'visible' || $this->overflow('y') !== 'visible'
            : false;
    }

    private function isContained(): bool
    {
        return isset($this->style['contain']) && preg_match('/layout|paint|content|strict/', $this->style['contain']) === 1;
    }

    public function isPositioned(): bool
    {
        return isset(self::POSITIONED[$this->position]);
    }

    public function containsFixed(): bool
    {
        if ($this->isAnonymous || $this->isInline) {
            return false;
        }
        foreach (self::CONTAINING as $property) {
            if (isset($this->style[$property]) && $this->style[$property] !== 'none') {
                return true;
            }
        }

        return $this->isContained() || str_contains($this->style['will-change'] ?? '', 'transform');
    }

    public function isVisible(): bool
    {
        return ($this->style['visibility'] ?? 'visible') === 'visible';
    }
}
