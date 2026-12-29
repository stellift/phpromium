<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Dom\Node;

final class Attributes
{
    public static function get(Node $node, string $name): ?string
    {
        return $node->attribute($name) ?? $node->attribute(strtolower($name));
    }
}
