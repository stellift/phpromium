<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

interface SimpleSelector
{
    public function matches(Node $node): bool;
}
