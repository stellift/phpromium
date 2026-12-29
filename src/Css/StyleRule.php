<?php

declare(strict_types=1);

namespace Phpromium\Css;

final readonly class StyleRule
{
    public int $specificity;

    /** @param array<string,Declaration> $declarations */
    public function __construct(public Selector $selector, public array $declarations)
    {
        $this->specificity = $selector->specificity();
    }
}
