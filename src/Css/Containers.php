<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Closure;
use Phpromium\Dom\Node;
use WeakMap;

final class Containers
{
    private const TOLERANCE = 0.01;

    /** @var WeakMap<Node,array{float,float}> */
    private WeakMap $sizes;
    /** @var WeakMap<Node,array<string,array{ContainerQuery,bool}>> */
    private WeakMap $answers;
    /** @var WeakMap<Node,array{float,float}> */
    private WeakMap $unitSizes;
    /** @var array<string,array{float,float}> */
    private array $expectedSizes = [];

    public function __construct()
    {
        $this->sizes = new WeakMap();
        $this->answers = new WeakMap();
        $this->unitSizes = new WeakMap();
    }

    public function forgetAnswers(): void
    {
        if (count($this->answers) > 0) {
            $this->answers = new WeakMap();
        }
        if (count($this->unitSizes) > 0) {
            $this->unitSizes = new WeakMap();
        }
    }

    /** @param list<ContainerQuery> $queries */
    public function satisfy(?Node $innermost, array $queries): bool
    {
        return array_all($queries, fn(ContainerQuery $query) => $this->answer($innermost, $query));
    }

    private function answer(?Node $innermost, ContainerQuery $query): bool
    {
        $container = $innermost;
        while ($container !== null && !self::isContainer($container, $query)) {
            $container = $container->renderedParent();
        }
        if ($container === null) {
            return false;
        }
        $known = $this->answers[$container] ?? [];
        if (!isset($known[$query->condition])) {
            $size = $this->sizes[$container] ?? $this->expectedSizes[$query->condition] ?? null;
            $known[$query->condition] = [$query, $size !== null && $query->matches(...$size)];
            $this->answers[$container] = $known;
        }

        return $known[$query->condition][1];
    }

    private static function isContainer(Node $node, ContainerQuery $query): bool
    {
        $type = self::containerType($node);
        if ($type !== 'size' && ($type !== 'inline-size' || $query->needsHeight)) {
            return false;
        }

        return $query->name === '' || in_array($query->name, preg_split('/\s+/', trim($node->style['container-name'] ?? '')), true);
    }

    /** @return array{float,float} */
    public function unitSize(?Node $innermost): array
    {
        return [$this->unitExtent($innermost, 0), $this->unitExtent($innermost, 1)];
    }

    private function unitExtent(?Node $innermost, int $axis): float
    {
        $viewport = [(float) Viewport::$width, (float) Viewport::$height];
        for ($container = $innermost; $container !== null; $container = $container->renderedParent()) {
            $type = self::containerType($container);
            if ($type === 'size' || ($type === 'inline-size' && $axis === 0)) {
                $this->unitSizes[$container] ??= $this->sizes[$container] ?? $viewport;

                return $this->unitSizes[$container][$axis];
            }
        }

        return $viewport[$axis];
    }

    private static function containerType(Node $node): string
    {
        return $node->style['container-type'] ?? 'normal';
    }

    /** @param Closure(Node): ?array{float,float} $measure */
    public function remeasure(Closure $measure): bool
    {
        $isChanged = false;
        foreach ($this->answers as $container => $answers) {
            $size = $measure($container);
            if ($size === null) {
                continue;
            }
            $this->sizes[$container] = $size;
            foreach ($answers as $condition => [$query, $isMatching]) {
                $this->expectedSizes[$condition] = $size;
                $isChanged = $isChanged || $query->matches(...$size) !== $isMatching;
            }
        }

        foreach ($this->unitSizes as $container => $used) {
            $size = $measure($container);
            if ($size !== null) {
                $this->sizes[$container] = $size;
                $isChanged = $isChanged || abs($size[0] - $used[0]) > self::TOLERANCE || (self::containerType($container) === 'size' && abs($size[1] - $used[1]) > self::TOLERANCE);
            }
        }

        return $isChanged;
    }
}
