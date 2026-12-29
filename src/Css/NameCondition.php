<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

interface NameCondition extends SimpleSelector
{
    /** @return bool false when the tag, id, classes and attribute names of the node already rule out a match */
    public function mayMatch(Node $node): bool;
}
