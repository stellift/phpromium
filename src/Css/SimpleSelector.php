<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

interface SimpleSelector
{
    public function matches(Node $node): bool;

    public function specificity(): int;

    /** @param bool $knowsAttributes whether the names of the attributes of the node are part of what is known */
    public function isDecidedByPath(bool $knowsAttributes): bool;

    /** @return bool whether nothing but the attributes, position and interaction state of the node and of its ancestors matters */
    public function isDecidedByLineage(): bool;
}
