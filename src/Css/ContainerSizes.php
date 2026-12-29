<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Closure;
use Phpromium\Dom\Node;
use WeakMap;

final class ContainerSizes
{
    /** @var ?WeakMap<Node,array{float,float}> */
    private static ?WeakMap $sizes = null;
    /** @var array<int,array{Node,array<int,array{ContainerCondition,bool}>}> */
    private static array $answers = [];

    /** @return array{float,float} */
    public static function of(Node $container): array
    {
        return self::$sizes[$container] ?? [Viewport::$width, Viewport::$height];
    }

    public static function remember(Node $container, ContainerCondition $condition, bool $isMet): void
    {
        $id = spl_object_id($container);
        self::$answers[$id] ??= [$container, []];
        self::$answers[$id][1][spl_object_id($condition)] ??= [$condition, $isMet];
    }

    public static function forgetAnswers(): void
    {
        self::$answers = [];
    }

    /** @param Closure(Node): ?array{float,float} $measure */
    public static function update(Closure $measure): bool
    {
        self::$sizes ??= new WeakMap();
        $hasChanged = false;
        foreach (self::$answers as [$container, $answers]) {
            $size = $measure($container);
            if ($size === null) {
                continue;
            }
            self::$sizes[$container] = $size;
            $hasChanged = $hasChanged || array_any($answers, static fn(array $answer) => $answer[0]->isMetBy($size) !== $answer[1]);
        }

        return $hasChanged;
    }
}
