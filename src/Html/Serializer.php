<?php

declare(strict_types=1);

namespace Phpromium\Html;

use Phpromium\Dom\Node;

final class Serializer
{
    private const UNESCAPED = ['script', 'style', 'template', 'iframe'];

    public static function inner(Node $node): string
    {
        return implode('', array_map(self::outer(...), $node->children));
    }

    public static function outer(Node $node): string
    {
        if ($node->tag === Node::TEXT) {
            $isRaw = in_array($node->parent?->tag, self::UNESCAPED, true);
            return $isRaw ? $node->text : htmlspecialchars($node->text, ENT_NOQUOTES | ENT_SUBSTITUTE);
        }
        if (!$node->isElement()) {
            return self::inner($node);
        }
        $open = "<{$node->tag}";
        foreach ($node->attributes as $name => $value) {
            $open .= " $name=\"" . htmlspecialchars($value, ENT_COMPAT | ENT_SUBSTITUTE) . '"';
        }

        return in_array($node->tag, Elements::VOID, true) ? "$open>" : "$open>" . self::inner($node) . "</{$node->tag}>";
    }
}
