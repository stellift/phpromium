<?php

declare(strict_types=1);

namespace Phpromium\Html;

use Phpromium\Dom\Node;

final class Serializer
{
    private const UNESCAPED = ['script', 'style', 'iframe', 'xmp', 'noembed', 'noframes', 'plaintext', 'noscript'];

    public static function inner(Node $node): string
    {
        $markup = '';
        foreach (($node->content ?? $node)->children as $child) {
            $markup .= self::outer($child);
        }

        return $markup;
    }

    public static function outer(Node $node): string
    {
        return match ($node->tag) {
            Node::TEXT => $node->parent !== null && in_array($node->parent->tag, self::UNESCAPED, true) ? $node->text : self::escape($node->text, false),
            Node::COMMENT => "<!--{$node->text}-->",
            Node::DOCTYPE => "<!DOCTYPE {$node->attribute('name')}>",
            Node::DOCUMENT, Node::FRAGMENT, Node::SHADOW_ROOT => self::inner($node),
            default => self::element($node),
        };
    }

    private static function element(Node $node): string
    {
        $open = "<{$node->tag}";
        foreach ($node->attributes as $name => $value) {
            $open .= " $name=\"" . self::escape($value, true) . '"';
        }
        $isVoid = $node->isHtml() && in_array($node->tag, Elements::VOID, true);

        return $isVoid ? "$open>" : "$open>" . self::inner($node) . "</{$node->tag}>";
    }

    private static function escape(string $text, bool $isAttribute): string
    {
        return $isAttribute
            ? strtr($text, ['&' => '&amp;', "\u{A0}" => '&nbsp;', '"' => '&quot;', '<' => '&lt;', '>' => '&gt;'])
            : strtr($text, ['&' => '&amp;', "\u{A0}" => '&nbsp;', '<' => '&lt;', '>' => '&gt;']);
    }
}
