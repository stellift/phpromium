<?php

declare(strict_types=1);

namespace Phpromium\Dom;

final class DocumentMode
{
    public static function isQuirky(Node $root): bool
    {
        return $root->tag === 'html' && $root->parent !== null
            && !array_any($root->parent->children, static fn(Node $node) => $node->tag === Node::DOCTYPE);
    }
}
