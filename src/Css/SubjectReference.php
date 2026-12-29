<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class SubjectReference implements SimpleSelector
{
    public ?Node $node = null;

    public function matches(Node $node): bool
    {
        return $node === $this->node;
    }

    public function specificity(): int
    {
        return 0;
    }

    public function isDecidedByPath(bool $knowsAttributes): bool
    {
        return false;
    }

    public function isDecidedByLineage(): bool
    {
        return false;
    }
}
