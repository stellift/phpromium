<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class SchemeDependent
{
    public function __construct(public Node $node, public StyleRecord $parent, public RuleSet $rules, public AncestorPath $path, public int $depth, public ?Lineage $parentLineage) {}
}
