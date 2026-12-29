<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Closure;
use Phpromium\Dom\Node;
use WeakMap;

final class Containers
{
    /** @var WeakMap<Node,array{float,float}> */
    private WeakMap $sizes;
    /** @var WeakMap<Node,array<string,array{ContainerQuery,bool}>> */
    private WeakMap $answers;
    /** @var array<string,array{float,float}> */
    private array $expectedSizes = [];

    public function __construct()
    {
        $this->sizes = new WeakMap();
        $this->answers = new WeakMap();
    }

    public function forgetAnswers(): void
    {
        if (count($this->answers) > 0) {
            $this->answers = new WeakMap();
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
        $style = $node->style;
        if (!isset($style['container-type']) && !isset($style['container'])) {
            return false;
        }
        $shorthand = explode('/', $style['container'] ?? '');
        $type = trim($style['container-type'] ?? $shorthand[1] ?? 'normal');
        if ($type !== 'size' && ($type !== 'inline-size' || $query->needsHeight)) {
            return false;
        }

        return $query->name === '' || in_array($query->name, preg_split('/\s+/', trim($style['container-name'] ?? $shorthand[0])), true);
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

        return $isChanged;
    }
}
